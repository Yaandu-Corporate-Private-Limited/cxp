<?php

namespace App\Modules\Resolution;

use App\Modules\Access\StaffAccess;
use App\Modules\Customer\CustomerAccess;
use App\Modules\Customer\CustomerValidation;
use App\Modules\Intelligence\LocalWriting;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CaseResponseController
{
    public function __construct(private StaffAccess $access, private CaseResponses $responses) {}

    public function show(Request $request, string $reference): JsonResponse
    {
        $case = $this->scope($request, $reference)->firstOrFail();
        $permissions = $this->permissions($request, $case);
        $rows = DB::table('case_responses')->where('case_id', $case->id)->orderByDesc('id')->limit(50)
            ->get(['id', 'audience', 'version', 'state', 'body', 'authored_by', 'published_at']);
        $events = DB::table('case_response_events')->whereIn('response_id', $rows->pluck('id'))
            ->orderBy('id')->get(['response_id', 'action', 'reason', 'actor_id', 'created_at'])->groupBy('response_id');

        return response()->json([
            ...$permissions,
            'local_writing_enabled' => (bool) config('feedback_ai.local_writing_enabled'),
            'versions' => $rows->map(fn (object $row): array => [
                'id' => $row->id, 'audience' => $row->audience, 'version' => $row->version, 'state' => $row->state,
                'body' => Crypt::decryptString($row->body), 'published_at' => $row->published_at,
                'own_draft' => (int) $row->authored_by === $request->user()->id,
                'history' => $events->get($row->id, collect())->map(fn (object $event): array => [
                    'action' => $event->action, 'actor_id' => $event->actor_id, 'created_at' => $event->created_at,
                    'reason' => $event->reason === null ? null : Crypt::decryptString($event->reason),
                ]),
            ]),
        ]);
    }

    public function suggest(Request $request, ResponseDraftSuggestion $suggestions, LocalWriting $writing, string $reference): JsonResponse
    {
        $case = $this->scope($request, $reference)->firstOrFail();
        abort_unless($this->permissions($request, $case)['can_draft'], 403);
        $values = $request->validate([
            'audience' => ['required', Rule::in(['public', 'private'])],
            'locale' => ['required', Rule::in(['en', 'ta'])],
            'mode' => ['sometimes', Rule::in(['model'])],
        ]);
        $starter = $suggestions->text($request, $case, $values['audience'], $values['locale']);
        if (($values['mode'] ?? null) === 'model') {
            abort_unless($writing->available(), 404);
            $body = $writing->transform('draft', $values['locale'], $starter['body']);
            if ($values['audience'] === 'public') {
                $this->responses->assertNoSensitiveContent($body);
            }
            $starter = ['body' => $body, 'basis' => 'local_model'];
        }

        return response()->json($starter)
            ->header('Cache-Control', 'no-store');
    }

    public function draft(Request $request, string $reference): JsonResponse
    {
        $values = $request->validate([
            'audience' => ['required', Rule::in(['public', 'private'])],
            'body' => ['required', 'string', 'max:4000'],
            'base_version' => ['required', 'integer', 'min:0'],
        ]);
        DB::transaction(function () use ($request, $reference, $values): void {
            $case = $this->scope($request, $reference)->lockForUpdate()->firstOrFail();
            abort_unless($this->permissions($request, $case)['can_draft'], 403);
            $latest = $this->responses->latest($case->id, $values['audience']);
            abort_unless((int) ($latest->version ?? 0) === (int) $values['base_version'], 409, 'Load the latest response version before drafting.');
            abort_if($latest !== null && in_array($latest->state, ['in_review', 'approved'], true), 409,
                'Return this version for rework before replacing it.');
            if ($latest?->state === 'draft') {
                DB::table('case_responses')->where('id', $latest->id)->update(['state' => 'superseded']);
                $this->responses->record($latest->id, $request->user()->id, 'superseded');
            }
            $id = DB::table('case_responses')->insertGetId([
                'case_id' => $case->id, 'audience' => $values['audience'], 'version' => (int) ($latest->version ?? 0) + 1,
                'body' => Crypt::encryptString($values['body']), 'state' => 'draft',
                'authored_by' => $request->user()->id, 'created_at' => now(),
            ]);
            $this->responses->record($id, $request->user()->id, 'draft');
        });

        return response()->json(['message' => 'Response draft saved.'], 201);
    }

    public function transition(Request $request, string $reference, int $response): JsonResponse
    {
        $values = $request->validate([
            'action' => ['required', Rule::in(['submit', 'approve', 'return', 'publish'])],
            'reason' => ['nullable', 'required_if:action,return', 'string', 'max:1000'],
            'privacy_confirmed' => ['sometimes', 'accepted'],
        ]);
        DB::transaction(function () use ($request, $reference, $response, $values): void {
            $case = $this->scope($request, $reference)->lockForUpdate()->firstOrFail();
            $row = DB::table('case_responses')->where('case_id', $case->id)->find($response);
            abort_if($row === null, 404);
            abort_unless($this->responses->latest($case->id, $row->audience)?->id === $row->id, 409, 'Only the latest response version can advance.');
            $permissions = $this->permissions($request, $case);
            $actor = $request->user()->id;
            $action = $values['action'];
            [$expected, $next, $permission] = match ($action) {
                'submit' => [['draft'], 'in_review', 'can_draft'],
                'approve' => [['in_review'], 'approved', 'can_review'],
                'return' => [['in_review', 'approved'], 'rework', 'can_review'],
                'publish' => [['approved'], $row->audience === 'private' ? 'published' : 'release_ready', 'can_publish'],
            };
            abort_unless($permissions[$permission], 403);
            abort_if($permission === 'can_review' && (int) $row->authored_by === $actor, 403, 'An independent staff member must review this response.');
            abort_unless(in_array($row->state, $expected, true), 409, 'The response cannot take this action in its current state.');
            if ($row->audience === 'public' && $action === 'approve') {
                abort_unless(isset($values['privacy_confirmed']), 422, 'Confirm the public text was reviewed for personal and clinical information.');
            }
            if ($row->audience === 'public' && in_array($action, ['submit', 'approve', 'publish'], true)) {
                $this->responses->assertNoSensitiveContent(Crypt::decryptString($row->body));
            }
            if ($action === 'publish') {
                $this->responses->assertReady($case->id);
            }
            DB::table('case_responses')->where('id', $row->id)->update([
                'state' => $next, 'published_at' => $next === 'published' ? now() : null,
            ]);
            $this->responses->record($row->id, $actor, $action, $values['reason'] ?? null);
            if ($next === 'published' && app(CustomerAccess::class)->trackableCases()->where('cases.id', $case->id)->exists()) {
                app(CustomerValidation::class)->start($case->id, $row->id);
            }
        });

        return response()->json(['message' => 'Response status updated.']);
    }

    public function preview(Request $request, string $reference): JsonResponse
    {
        $case = $this->scope($request, $reference)->firstOrFail();

        return response()->json($this->responses->customerProjection($case->id));
    }

    private function scope(Request $request, string $reference): Builder
    {
        return $this->access->scope($request->user(), DB::table('cases'), 'cases.branch_id', departmentColumn: null, permission: 'case.view')
            ->where('cases.reference', $reference);
    }

    private function permissions(Request $request, object $case): array
    {
        return [
            'can_draft' => $this->access->allows($request->user(), 'case.manage', $case->branch_id),
            'can_review' => $this->access->allows($request->user(), 'response.review', $case->branch_id),
            'can_publish' => $this->access->allows($request->user(), 'response.publish', $case->branch_id),
        ];
    }
}
