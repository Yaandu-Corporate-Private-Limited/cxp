<?php

namespace App\Modules\Intelligence;

use App\Modules\Access\StaffAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReviewController
{
    public function __construct(
        private StaffAccess $access,
        private FeedbackAnalysis $analysis,
        private PrivateClassifier $classifier,
        private LanguageRules $rules,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $values = $request->validate([
            'state' => ['nullable', Rule::in(['pending', 'processing', 'ready', 'reviewed', 'failed'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $page = $this->query($request)
            ->when(isset($values['state']), fn (Builder $rows) => $rows->where('analysis.state', $values['state']))
            ->orderByRaw("case when analysis.state = 'reviewed' then 1 else 0 end")
            ->orderByDesc('analysis.critical_hint')->orderByDesc('analysis.requires_review')->orderByDesc('analysis.id')
            ->simplePaginate(25, [
                'feedback.reference', 'feedback.branch_id', 'analysis.state', 'analysis.critical_hint',
                'analysis.requires_review', 'analysis.provider', 'analysis.updated_at',
            ]);

        return response()->json([
            'data' => collect($page->items())->map(fn (object $row): array => [
                ...(array) $row,
                'critical_hint' => (bool) $row->critical_hint,
                'requires_review' => (bool) $row->requires_review,
                'updated_at' => Carbon::parse($row->updated_at, 'UTC')->toISOString(),
            ]),
            'has_more' => $page->hasMorePages(),
        ]);
    }

    public function show(Request $request, string $reference): JsonResponse
    {
        $row = $this->record($request, $reference);
        $targets = $this->visibleTargets($request, (int) $row->branch_id);
        $recommendation = $this->projection($row->recommendation, $targets);

        $review = $this->projection($row->review, $targets);
        $classification = $review ?? $recommendation;

        return response()->json([
            'data' => [
                'reference' => $row->reference,
                'suggested_priority' => ! isset($classification['sentiment'], $classification['priority']) ? null : FeedbackAnalysis::recommendedPriority(
                    $classification['sentiment'], $classification['priority'], $row->rating === null ? null : (int) $row->rating,
                ),
                'state' => $row->state,
                'message' => Crypt::decryptString($row->message),
                'case_reference' => $this->access->allows($request->user(), 'case.view', (int) $row->branch_id)
                    ? DB::table('cases')->where('feedback_id', $row->feedback_id)->value('reference') : null,
                'can_review' => $this->canReview($request, $row),
                'can_retry' => config('feedback_ai.enabled') && $this->canReview($request, $row) && $this->canReclassify($row, $recommendation),
                'revision' => (int) $row->revision,
                'recommendation' => $recommendation,
                'review' => $review,
                'history' => DB::table('feedback_analysis_reviews')->where('analysis_id', $row->id)
                    ->orderByDesc('revision')->limit(20)->get(['revision', 'decision', 'created_at', 'review'])
                    ->map(fn (object $event): array => [
                        'revision' => (int) $event->revision, 'decision' => $event->decision,
                        'created_at' => Carbon::parse($event->created_at, 'UTC')->toISOString(),
                        'review' => $this->projection($event->review, $targets),
                    ]),
                'targets' => $targets,
                'topics' => $this->rules->topics(),
            ],
        ]);
    }

    public function review(Request $request, string $reference): JsonResponse
    {
        $values = $request->validate([
            'revision' => ['required', 'integer', 'min:0', 'max:32766'],
            'decision' => ['required', Rule::in(['accepted', 'corrected', 'dismissed'])],
            'reason' => ['nullable', 'required_if:decision,corrected,dismissed', 'string', 'max:1000'],
            'sentiment' => ['required', Rule::in(config('feedback_ai.sentiments'))],
            'priority' => ['required', Rule::in(config('feedback_ai.priorities'))],
            ...$this->classifier->aspectRules(),
        ]);

        DB::transaction(function () use ($request, $reference, $values): void {
            $row = $this->record($request, $reference, lock: true);
            abort_unless($this->canReview($request, $row), 403);
            abort_unless(in_array($row->state, ['ready', 'reviewed'], true) && (int) $row->revision === (int) $values['revision'], 409, 'This analysis changed. Reload it before saving.');
            $targets = $this->visibleTargets($request, (int) $row->branch_id);

            // The risk signal always stays attached to the original recommendation.
            if ($row->critical_hint && $values['priority'] !== 'urgent') {
                throw ValidationException::withMessages(['priority' => 'Safety-flagged feedback must retain urgent priority.']);
            }

            foreach ($values['aspects'] as &$aspect) {
                foreach (['department_id', 'category_id'] as $field) {
                    $aspect[$field] = $aspect[$field] === null ? null : (int) $aspect[$field];
                }
                if (! $this->rules->allowedTarget($aspect, $targets)) {
                    throw ValidationException::withMessages(['aspects' => 'Select a routing target within your access scope.']);
                }
            }
            unset($aspect);

            $current = $this->projection($row->review ?? $row->recommendation, $targets);
            if ($values['decision'] === 'accepted' && array_intersect_key($values, array_flip(['sentiment', 'priority', 'aspects']))
                != array_intersect_key($current, array_flip(['sentiment', 'priority', 'aspects']))) {
                throw ValidationException::withMessages(['decision' => 'Choose Corrected and add a reason when you change a recommendation.']);
            }

            $revision = (int) $row->revision + 1;
            unset($values['revision']);
            $payload = Crypt::encryptString(json_encode($values, JSON_THROW_ON_ERROR));
            DB::table('feedback_analyses')->where('id', $row->id)->update([
                'state' => 'reviewed', 'review' => $payload, 'revision' => $revision, 'updated_at' => now(),
            ]);
            app(ReviewedAspects::class)->sync($row->id, $values);
            DB::table('feedback_analysis_reviews')->insert([
                'analysis_id' => $row->id, 'reviewer_id' => $request->user()->id, 'review' => $payload,
                'decision' => $values['decision'], 'revision' => $revision, 'created_at' => now(),
            ]);
        });

        return response()->json(['message' => 'Review saved.']);
    }

    public function retry(Request $request, string $reference): JsonResponse
    {
        abort_unless(config('feedback_ai.enabled'), 409, 'Feedback analysis is disabled.');
        DB::transaction(function () use ($request, $reference): void {
            $row = $this->record($request, $reference, lock: true);
            abort_unless($this->canReview($request, $row), 403);
            $recommendation = $this->projection($row->recommendation, []);
            abort_unless($this->canReclassify($row, $recommendation), 409);
            DB::table('feedback_analyses')->where('id', $row->id)->update([
                'state' => 'pending', 'lease' => null, 'attempts' => 0,
                'claimed_at' => null, 'updated_at' => now(),
            ]);
        });

        return response()->json(['message' => 'Classification queued.'], 202);
    }

    private function canReclassify(object $row, ?array $recommendation): bool
    {
        return $row->state === 'failed' || ($row->state === 'ready' && (int) $row->revision === 0
            && $recommendation !== null
            && ($recommendation['rule_version'] ?? $recommendation['provider_version'] ?? null) !== $this->rules->version());
    }

    private function query(Request $request): Builder
    {
        return $this->access->scope($request->user(), DB::table('feedback_analyses as analysis')
            ->join('feedback', 'feedback.id', '=', 'analysis.feedback_id'), 'feedback.branch_id', 'feedback.department_id', 'feedback.view')
            ->where('feedback.expires_at', '>', now())->whereIn('feedback.source', config('feedback_ai.sources'));
    }

    private function record(Request $request, string $reference, bool $lock = false): object
    {
        return $this->query($request)->where('feedback.reference', $reference)
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())
            ->firstOrFail(['analysis.*', 'feedback.reference', 'feedback.branch_id', 'feedback.department_id', 'feedback.message', 'feedback.rating']);
    }

    private function canReview(Request $request, object $row): bool
    {
        return $this->access->allows($request->user(), 'feedback.triage', (int) $row->branch_id,
            $row->department_id === null ? null : (int) $row->department_id);
    }

    private function visibleTargets(Request $request, int $branch): array
    {
        $ids = $this->access->scope($request->user(), DB::table('departments'), 'branch_id', 'id', 'feedback.view')
            ->where('branch_id', $branch)->pluck('id')->map(fn ($id): int => (int) $id)->all();

        return array_values(array_filter($this->analysis->targets($branch), fn (array $target): bool => in_array($target['department_id'], $ids, true)));
    }

    private function projection(?string $encrypted, array $targets): ?array
    {
        if ($encrypted === null) {
            return null;
        }

        $payload = json_decode(Crypt::decryptString($encrypted), true, flags: JSON_THROW_ON_ERROR);
        foreach ($payload['aspects'] as &$aspect) {
            if (! $this->rules->allowedTarget($aspect, $targets)) {
                $aspect['department_id'] = null;
                $aspect['category_id'] = null;
            }
        }

        return $payload;
    }
}
