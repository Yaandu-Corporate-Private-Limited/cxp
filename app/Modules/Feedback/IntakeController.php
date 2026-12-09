<?php

namespace App\Modules\Feedback;

use App\Modules\Access\StaffAccess;
use App\Modules\Cases\CaseActivity;
use App\Modules\Cases\TicketController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class IntakeController
{
    public function form(FeedbackQuestions $questions, FeedbackAttachment $attachments, ?string $key = null): JsonResponse
    {
        $channel = $key === null ? null : $this->channel($key);
        $branding = DB::table('organisation_settings')->where('id', 1)->first(['name', 'display_name']);

        return response()->json([
            'branches' => DB::table('branches')->where('active', true)
                ->when($channel, fn ($query) => $query->where('id', $channel->branch_id))->orderBy('name')->get(['id', 'name']),
            'channel' => $channel === null ? null : ['name' => $channel->name, 'kind' => $channel->kind],
            'organisation' => $branding->display_name ?: $branding->name,
            'consent_version' => config('feedback.consent_version'),
            'attachments_enabled' => $attachments->acceptsUploads(),
            'email_verification' => (bool) config('feedback.intake_otp_enabled'),
            ...$questions->form(),
        ]);
    }

    public function requestEmailCode(Request $request, IntakeEmailVerification $verification): JsonResponse
    {
        abort_unless(config('feedback.intake_otp_enabled'), 404);
        $values = $request->validate(['contact_email' => ['required', 'email:rfc', 'max:254']]);

        return response()->json(['challenge' => $verification->issue($values['contact_email'])], 202)
            ->header('Cache-Control', 'no-store');
    }

    public function submit(Request $request, FeedbackIntake $intake, FeedbackQuestions $questions, IntakeEmailVerification $verification, FeedbackAttachment $attachments, ?string $key = null): JsonResponse
    {
        $channel = $key === null ? null : $this->channel($key);
        $values = $this->validateFeedback($request, true);
        $branch = $channel === null ? (int) $values['branch_id'] : (int) $channel->branch_id;
        $answers = $questions->answers($request->only(['questions_version', 'answers']), $values['language']);
        $department = $channel?->department_id;
        $source = $channel === null
            ? new FirstPartyFeedbackSource('direct', (string) $branch)
            : new FirstPartyFeedbackSource($channel->kind, (string) $channel->id, $channel->retention_days);

        $input = [
            ...$this->payload($values, $branch, $department),
            'channel_id' => $channel?->id,
            ...($answers === [] ? [] : ['question_answers' => $answers]),
            'consent_version' => config('feedback.consent_version'),
        ];
        if (isset($values['attachment'])) {
            $input['attachment'] = $attachments->prepare($values['attachment']);
        }
        if (! config('feedback.intake_otp_enabled') || $input['contact_email'] === null) {
            return $this->persist($intake, $request, $source, $input);
        }

        $credentials = $request->validate([
            'email_challenge' => ['required', 'string', 'regex:/^[a-f0-9]{48}$/D'],
            'email_code' => ['required', 'string', 'regex:/^[0-9]{6}$/D'],
        ]);
        $idempotencyKey = $this->submissionKey($request);
        $input['contact_email'] = strtolower($input['contact_email']);
        $input['contact_verified'] = true;
        $result = $verification->submit(
            $credentials['email_challenge'], $input['contact_email'], $credentials['email_code'], $source->scope(), $idempotencyKey,
            fn () => $intake->store($source, $input, $idempotencyKey),
        );

        return $this->receipt($result);
    }

    public function staff(Request $request, FeedbackIntake $intake, StaffAccess $access): JsonResponse
    {
        $values = $this->validateFeedback($request, false);
        $branch = (int) $values['branch_id'];
        $department = isset($values['department_id']) ? (int) $values['department_id'] : null;
        abort_unless($access->allows($request->user(), 'feedback.intake', $branch, $department), 403);
        $this->validateDepartment($branch, $department);

        $followUp = $values['create_case'] ?? false;
        $departments = array_map('intval', $values['follow_up_department_ids'] ?? []);
        sort($departments);
        if ($followUp) {
            abort_unless($access->allows($request->user(), 'case.manage', $branch), 403);
            foreach ($departments as $target) {
                $this->validateDepartment($branch, $target);
            }
        }

        $actor = $request->user()->id;
        $key = $this->submissionKey($request);
        $source = new FirstPartyFeedbackSource($values['source'], (string) $actor);
        $payload = [...$this->payload($values, $branch, $department), 'submitted_by' => $actor];
        if (isset($values['contact_mobile'])) {
            $payload['contact_mobile'] = preg_replace('/[ ()-]/', '', $values['contact_mobile']);
        }
        if (! $followUp) {
            return $this->receipt($intake->store($source, $payload, $key));
        }

        $result = DB::transaction(function () use ($intake, $source, $payload, $key, $departments, $branch, $actor): array {
            $result = $intake->store($source, [...$payload, 'case_departments' => $departments], $key);
            if (! $result['created']) {
                return $result;
            }

            $feedback = DB::table('feedback')->where('reference', $result['reference'])->value('id');
            $priority = FeedbackIntake::initialPriority($payload['rating']);
            $case = DB::table('cases')->insertGetId([
                'reference' => (string) Str::ulid(), 'branch_id' => $branch, 'feedback_id' => $feedback,
                'owner_id' => $actor, 'title' => 'Staff-recorded feedback follow-up', 'priority' => $priority,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            app(CaseActivity::class)->record($case, null, $actor, 'case_created');
            foreach ($departments as $target) {
                app(TicketController::class)->createForCase($case, $branch, $actor, [
                    'department_id' => $target, 'title' => 'Review staff-recorded feedback',
                    'priority' => $priority, 'mandatory' => true, 'assignment' => 'automatic',
                ]);
            }

            return $result;
        }, attempts: 3);

        return $this->receipt($result);
    }

    public function widget(string $key)
    {
        $channel = $this->channel($key);
        abort_unless($channel->kind === 'widget', 404);

        return response()->view('staff')->header('Content-Security-Policy', 'frame-ancestors '.$channel->website_origin);
    }

    private function channel(string $key): object
    {
        return DB::table('feedback_channels as channel')
            ->join('branches as branch', 'branch.id', '=', 'channel.branch_id')
            ->leftJoin('departments as department', 'department.id', '=', 'channel.department_id')
            ->where('channel.public_key', $key)->where('channel.active', true)->where('branch.active', true)
            ->where(fn ($query) => $query->whereNull('channel.department_id')->orWhere('department.active', true))
            ->firstOrFail(['channel.*']);
    }

    private function validateFeedback(Request $request, bool $public): array
    {
        $rules = [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('active', true)],
            'message' => ['required', 'string', 'min:5', 'max:4000'],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'language' => ['required', Rule::in(['en', 'ta'])],
        ];

        return $request->validate($public ? [
            ...$rules,
            'consent' => ['required', 'accepted'],
            'consent_version' => ['required', Rule::in([config('feedback.consent_version')])],
            'contact_email' => ['nullable', 'email:rfc', 'max:254'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,png,jpg,jpeg', 'max:512'],
        ] : [
            ...$rules,
            'source' => ['required', Rule::in(['manual', 'telephone'])],
            'department_id' => ['nullable', 'integer'],
            'contact_mobile' => ['nullable', 'string', 'max:32', 'regex:/^\+?[0-9 ()-]+$/D', function ($attribute, $value, $fail): void {
                if (is_string($value) && ! preg_match('/^\+?[0-9]{7,15}$/D', preg_replace('/[ ()-]/', '', $value))) {
                    $fail('Enter a mobile number with 7 to 15 digits, including the country code when needed.');
                }
            }],
            'create_case' => ['sometimes', 'boolean'],
            'follow_up_department_ids' => ['exclude_unless:create_case,true', 'array', 'list', 'max:10'],
            'follow_up_department_ids.*' => ['required', 'integer', 'distinct'],
        ]);
    }

    private function validateDepartment(int $branch, ?int $department): void
    {
        Validator::validate(['department_id' => $department], [
            'department_id' => ['nullable', Rule::exists('departments', 'id')->where('branch_id', $branch)->where('active', true)],
        ]);
    }

    private function payload(array $values, int $branch, ?int $department): array
    {
        return [
            'branch_id' => $branch,
            'department_id' => $department,
            'message' => $values['message'],
            'language' => $values['language'],
            'rating' => isset($values['rating']) ? (int) $values['rating'] : null,
            'contact_email' => $values['contact_email'] ?? null,
        ];
    }

    private function persist(FeedbackIntake $intake, Request $request, FeedbackSource $source, array $values): JsonResponse
    {
        return $this->receipt($intake->store($source, $values, $this->submissionKey($request)));
    }

    private function submissionKey(Request $request): string
    {
        return Validator::validate(['idempotency_key' => $request->header('Idempotency-Key')], [
            'idempotency_key' => ['required', 'string', 'uuid'],
        ])['idempotency_key'];
    }

    private function receipt(array $result): JsonResponse
    {
        return response()->json(array_filter(['reference' => $result['reference'], 'tracking_code' => $result['tracking_code']]),
            $result['created'] ? 201 : 200)->header('Cache-Control', 'no-store');
    }
}
