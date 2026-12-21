<?php

namespace App\Modules\Customer;

use App\Modules\Access\StaffAccess;
use App\Modules\Feedback\FeedbackAttachment;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;
use App\Modules\Resolution\CaseResponses;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CustomerCaseController
{
    public function __construct(private CustomerAccess $access, private CustomerValidation $validation) {}

    public function show(Request $request, CaseResponses $responses): JsonResponse
    {
        $case = $this->authenticated($request);
        $latest = $this->validation->latest($case->id);

        $conversation = $responses->customerProjection($case->id);
        $progress = match (true) {
            $latest?->state === 'pending' => 'awaiting_confirmation',
            $case->status === 'closed' && $latest?->state === 'unverified_closed' => 'closed_unconfirmed',
            $case->status === 'closed' => 'closed',
            in_array($latest?->state, ['partly_resolved', 'rejected'], true) => 'reopened',
            $conversation['messages'] !== [] => 'update_available',
            DB::table('tickets')->where('case_id', $case->id)->where('status', '<>', 'open')->exists() => 'in_progress',
            default => 'under_review',
        };

        return $this->json([
            'accepts_evidence' => Schema::hasTable('validation_evidence') && app(FeedbackAttachment::class)->acceptsUploads(true),
            'reference' => $case->reference, 'status' => $case->status, 'progress' => $progress,
            ...$conversation,
            'replies' => $this->messages($case->id),
            'validation' => $latest === null ? null : [
                'id' => $latest->id, 'state' => $latest->state, 'follow_ups' => $latest->follow_ups,
                'survey_version' => $latest->survey_version, 'rating' => $latest->rating,
            ],
        ]);
    }

    public function reply(Request $request): JsonResponse
    {
        $case = $this->authenticated($request);
        $values = $request->validate(['message' => ['required', 'string', 'max:4000'], 'request_key' => ['required', 'uuid']]);
        $created = DB::transaction(function () use ($case, $values): bool {
            DB::table('cases')->where('id', $case->id)->lockForUpdate()->firstOrFail();
            $existing = DB::table('customer_messages')->where('case_id', $case->id)->where('request_key', $values['request_key'])->first();
            if ($existing !== null) {
                abort_unless(Crypt::decryptString($existing->body) === $values['message'], 409, 'This request already recorded a different message.');

                return false;
            }
            DB::table('customer_messages')->insert([
                'case_id' => $case->id, 'request_key' => $values['request_key'],
                'body' => Crypt::encryptString($values['message']), 'created_at' => now(),
            ]);

            return true;
        });

        return $this->json(['message' => 'Reply recorded.'], $created ? 201 : 200);
    }

    public function decide(Request $request): JsonResponse
    {
        $customer = $this->authenticated($request);
        $values = $request->validate([
            'validation' => ['required', 'integer'],
            'attachment' => ['nullable', 'prohibited_if:decision,confirmed', 'file', 'mimes:pdf,png,jpg,jpeg', 'max:512'],
            'decision' => ['required', Rule::in(['confirmed', 'partly_resolved', 'rejected'])],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'reason' => ['nullable', 'required_if:decision,partly_resolved,rejected', 'string', 'max:2000'],
        ]);
        DB::transaction(function () use ($customer, $values): void {
            $case = DB::table('cases')->where('id', $customer->id)->lockForUpdate()->firstOrFail();
            $this->validation->decide($case, $values['validation'], $values['decision'], $values['rating'] ?? null, $values['reason'] ?? null);
            if (isset($values['attachment'])) {
                abort_unless($case->feedback_id && Schema::hasTable('validation_evidence'), 409);
                $files = app(FeedbackAttachment::class);
                $file = $files->prepare($values['attachment'], true);
                $files->scan($file);
                DB::table('validation_evidence')->insert([
                    'feedback_id' => $case->feedback_id, 'validation_id' => $values['validation'],
                    'contents' => Crypt::encryptString($file['contents']),
                    'extension' => $values['attachment']->extension(), 'created_at' => now(),
                ]);
            }
        });

        return $this->json(['message' => 'Resolution decision recorded.']);
    }

    public function close(Request $request, string $reference, StaffAccess $access): JsonResponse
    {
        $values = $request->validate(['validation' => ['required', 'integer'], 'reason' => ['required', 'string', 'max:1000']]);
        DB::transaction(function () use ($request, $reference, $access, $values): void {
            $case = $access->scope($request->user(), DB::table('cases'), 'branch_id', null, 'case.view')
                ->where('reference', $reference)->lockForUpdate()->firstOrFail();
            abort_unless($access->allows($request->user(), 'case.manage', $case->branch_id), 403);
            $this->validation->closeWithoutConfirmation($case, $values['validation'], $request->user()->id, $values['reason']);
        });

        return $this->json(['message' => 'Closed without customer confirmation.']);
    }

    public function evidence(Request $request, string $reference, int $validation, StaffAccess $access): Response
    {
        $case = $access->scope($request->user(), DB::table('cases'), 'branch_id', null, 'case.view')
            ->where('reference', $reference)->firstOrFail();
        abort_unless($access->allows($request->user(), 'case.manage', $case->branch_id), 403);
        $row = DB::table('validation_evidence as e')->join('customer_validations as v', 'v.id', '=', 'e.validation_id')
            ->where('v.case_id', $case->id)->where('e.validation_id', $validation)->firstOrFail();
        DB::table('audit_events')->insert([
            'actor_id' => $request->user()->id, 'action' => 'validation.evidence.downloaded', 'resource_id' => $reference,
            'changed_fields' => '[]', 'occurred_at' => now(),
        ]);

        return response(base64_decode(Crypt::decryptString($row->contents), true), 200, [
            'Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'attachment; filename="evidence.'.$row->extension.'"', 'Cache-Control' => 'private, no-store',
        ]);
    }

    public function staff(Request $request, string $reference, StaffAccess $access): JsonResponse
    {
        $case = $access->scope($request->user(), DB::table('cases'), 'branch_id', departmentColumn: null, permission: 'case.view')
            ->where('reference', $reference)->firstOrFail(['id', 'owner_id', 'branch_id']);
        $latest = $this->validation->latest($case->id);

        return $this->json([
            'replies' => $this->messages($case->id),
            'validation' => $latest === null ? null : [
                'id' => $latest->id,
                'evidence' => $access->allows($request->user(), 'case.manage', $case->branch_id)
                    && Schema::hasTable('validation_evidence') && DB::table('validation_evidence')->where('validation_id', $latest->id)->exists(),
                'can_close' => $access->allows($request->user(), 'case.manage', $case->branch_id) && $this->validation->mayClose($latest),
                'attempts' => DB::table('customer_follow_ups')->where('customer_validation_id', $latest->id)
                    ->orderBy('sequence')->get(['sequence', 'created_at']),
                'limit' => $latest->follow_up_limit, 'next' => $latest->next_action_at,
                'state' => $latest->state, 'follow_ups' => $latest->follow_ups, 'rating' => $latest->rating,
                'reassignment_pending' => in_array($latest->state, ['partly_resolved', 'rejected'], true) && $latest->reassigned_to === null
                    && (int) $latest->previous_owner_id === (int) $case->owner_id,
                'reason' => $latest->reason === null ? null : Crypt::decryptString($latest->reason),
            ],
        ]);
    }

    private function authenticated(Request $request): object
    {
        $case = $this->access->session($request);
        abort_if($case === null, 401, 'Verify your case access.');

        return $case;
    }

    private function messages(int $case): array
    {
        return DB::table('customer_messages')->where('case_id', $case)->orderByDesc('id')->limit(50)
            ->get(['id', 'body', 'created_at'])->map(fn (object $row): array => [
                'id' => $row->id, 'message' => Crypt::decryptString($row->body),
                'created_at' => Carbon::parse($row->created_at, 'UTC')->toISOString(),
            ])->all();
    }

    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'no-store');
    }
}
