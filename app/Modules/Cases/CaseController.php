<?php

namespace App\Modules\Cases;

use App\Modules\Access\StaffAccess;
use App\Modules\Recognition\RecognitionController;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CaseController
{
    public function __construct(
        private StaffAccess $access,
        private CaseActivity $activity,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'min:3', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:30'],
            'status' => ['nullable', Rule::in(['open', 'closed'])],
            'branch_id' => ['nullable', 'integer'],
            'page' => ['nullable', 'integer', 'min:1'],
            'response_review' => ['sometimes', 'boolean'],
            'mine' => ['sometimes', 'boolean'],
        ]);
        $cases = $this->scope($request);
        if (isset($filters['q'])) {
            CaseworkSearch::apply($cases, 'cases', $filters['q'], 'CASE');
        }
        if ($filters['response_review'] ?? false) {
            $this->access->scope($request->user(), $cases, 'cases.branch_id', departmentColumn: null, permission: 'response.review')
                ->whereExists(fn (Builder $query) => $query->from('case_responses')
                    ->whereColumn('case_responses.case_id', 'cases.id')->where('state', 'in_review')
                    ->where('authored_by', '<>', $request->user()->id));
        }
        $page = $cases
            ->when($filters['mine'] ?? false, fn (Builder $query) => $query->where('cases.owner_id', $request->user()->id))
            ->when(isset($filters['status']), fn (Builder $query) => $query->where('cases.status', $filters['status']))
            ->when(isset($filters['branch_id']), fn (Builder $query) => $query->where('cases.branch_id', $filters['branch_id']))
            ->join('users as owner', 'owner.id', '=', 'cases.owner_id')
            ->orderByDesc('cases.id')->simplePaginate($filters['per_page'] ?? 25, [
                'cases.reference', 'cases.branch_id', 'cases.title', 'cases.status', 'cases.priority', 'owner.name as owner',
            ]);

        return response()->json([
            'data' => $page->items(), 'has_more' => $page->hasMorePages(),
            'create_branches' => $this->access->scope($request->user(), DB::table('branches'), 'id', departmentColumn: null, permission: 'case.manage')->where('active', true)->pluck('id'),
        ]);
    }

    public function show(Request $request, string $reference, RoutedFeedback $routing, RecognitionController $recognition, TicketController $ticketQueries): JsonResponse
    {
        $case = $this->scope($request)->where('cases.reference', $reference)
            ->join('users as owner', 'owner.id', '=', 'cases.owner_id')
            ->leftJoin('feedback', 'feedback.id', '=', 'cases.feedback_id')
            ->firstOrFail(['cases.*', 'owner.name as owner', 'feedback.reference as feedback_reference', 'feedback.expires_at as feedback_expires_at']);
        $manager = $this->canManage($request, (int) $case->branch_id);
        $tickets = $ticketQueries->scope($request)
            ->where('ticket.case_id', $case->id)->join('departments', 'departments.id', '=', 'ticket.department_id')
            ->orderBy('ticket.id')->get(['ticket.reference', 'ticket.title', 'ticket.status', 'ticket.priority', 'ticket.mandatory', 'ticket.routing_decision', 'departments.name as department'])
            ->map(fn (object $row): array => [...(array) $row, 'mandatory' => (bool) $row->mandatory]);
        $sourceVisible = $case->feedback_reference !== null && Carbon::parse($case->feedback_expires_at, 'UTC')->isFuture()
            && $this->feedback($request, $case->feedback_reference)->exists();

        return response()->json(['data' => [
            'reference' => $case->reference, 'title' => $case->title, 'branch_id' => $case->branch_id,
            'owner' => $case->owner, 'owner_id' => $case->owner_id, 'status' => $case->status, 'priority' => $case->priority,
            'routing_decision' => $case->routing_decision ?? (app(FeedbackCaseRouting::class)->isAutomatic($case) ? 'routed' : null),
            'feedback_context' => $sourceVisible ? $routing->context($request, $case->feedback_id) : null,
            'feedback_reference' => $sourceVisible ? $case->feedback_reference : null,
            'classification_state' => $sourceVisible ? DB::table('feedback_analyses')->where('feedback_id', $case->feedback_id)->value('state') : null,
            'tickets' => $tickets, 'can_manage' => $manager,
            'recognition' => $recognition->scoped($request)->where('suggestion.case_id', $case->id)
                ->get(['suggestion.topic', 'suggestion.department_id']),
            'activity' => array_values(array_filter($this->activity->timeline($case->id, null),
                fn (array $event): bool => ! isset($event['detail']['ticket_reference'])
                    || $tickets->contains('reference', $event['detail']['ticket_reference'] ?? null))),
        ]]);
    }

    public function routingDecision(Request $request, string $reference, RoutedFeedback $routing): JsonResponse
    {
        $decision = $request->validate(['decision' => ['required', Rule::in(['accepted', 'rejected'])]])['decision'];
        DB::transaction(function () use ($request, $reference, $routing, $decision): void {
            $case = $this->scope($request)->where('cases.reference', $reference)->lockForUpdate()->firstOrFail('cases.*');
            abort_unless($this->canManage($request, $case->branch_id), 403);
            abort_unless($case->status === 'open' && app(FeedbackCaseRouting::class)->isAutomatic($case), 409);
            $routing->decide($case, $request->user()->id, $decision, false);
        });

        return response()->json(['decision' => $decision]);
    }

    public function options(Request $request, int $branch): JsonResponse
    {
        abort_unless($this->canManage($request, $branch), 403);
        DB::table('branches')->where('id', $branch)->where('active', true)->firstOrFail();

        return response()->json(['owners' => $this->access->eligibleUsers('case.manage', $branch)]);
    }

    public function suggestions(Request $request, string $reference): JsonResponse
    {
        $row = $this->feedback($request, $reference)->firstOrFail(['id', 'branch_id', 'priority']);
        abort_unless($this->canManage($request, (int) $row->branch_id), 403);
        $review = $this->review($row->id);
        $suggestions = [];
        foreach ($review['aspects'] ?? [] as $index => $aspect) {
            if (in_array($aspect['sentiment'], ['negative', 'mixed'], true)
                && $aspect['department_id'] !== null
                && DB::table('departments')->where('branch_id', $row->branch_id)->where('id', $aspect['department_id'])->where('active', true)->exists()) {
                $suggestions[] = [...$aspect, 'source_aspect_index' => $review['id'] === null ? null : $index];
            }
        }

        return response()->json([
            'branch_id' => $row->branch_id,
            'priority' => $row->priority,
            'case_reference' => DB::table('cases')->where('feedback_id', $row->id)->value('reference'),
            'tickets' => $suggestions,
            'source_review_id' => $review['id'] ?? null,
            'recognition_count' => count(array_filter($review['aspects'] ?? [], fn (array $aspect): bool => $aspect['sentiment'] === 'positive')),
        ]);
    }

    public function store(Request $request, TicketController $tickets): JsonResponse
    {
        $values = $request->validate([
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('active', true)],
            'title' => ['required', 'string', 'max:140'],
            'priority' => ['required', Rule::in(config('casework.priorities'))],
            'owner_id' => ['nullable', 'integer'],
            'feedback_reference' => ['nullable', 'ulid'],
            'include_recognition' => ['sometimes', 'boolean'],
            'tickets' => ['present', 'array', 'list', 'max:10'],
            'source_review_id' => ['nullable', 'integer', 'min:1'],
            'tickets.*.source_aspect_index' => ['nullable', 'integer', 'min:0', 'max:7', 'distinct'],
            ...$tickets->creationRules('tickets.*.'),
        ]);
        $branch = (int) $values['branch_id'];
        abort_unless($this->canManage($request, $branch), 403);
        $owner = (int) ($values['owner_id'] ?? $request->user()->id);
        $this->validateOwner($owner, $branch);

        $reference = DB::transaction(function () use ($request, $values, $branch, $owner, $tickets): string {
            $feedbackId = null;
            if (isset($values['feedback_reference'])) {
                $source = $this->feedback($request, $values['feedback_reference'])->where('branch_id', $branch)->lockForUpdate()->firstOrFail(['id']);
                abort_if(DB::table('cases')->where('feedback_id', $source->id)->exists(), 409, 'This feedback already has a case.');
                $feedbackId = (int) $source->id;
            }

            $review = $feedbackId === null ? null : $this->review($feedbackId, lock: true);
            if (isset($values['source_review_id'])) {
                abort_unless((int) $values['source_review_id'] === ($review['id'] ?? null), 409,
                    'The feedback review changed. Reload the suggestions before saving.');
            }

            $reference = (string) Str::ulid();
            $id = DB::table('cases')->insertGetId([
                'reference' => $reference, 'branch_id' => $branch, 'title' => $values['title'],
                'priority' => $values['priority'], 'owner_id' => $owner, 'feedback_id' => $feedbackId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $actor = $request->user()->id;
            $this->activity->record($id, null, $actor, 'case_created');
            $ticketValues = $values['tickets'];
            usort($ticketValues, fn (array $a, array $b): int => (int) $a['department_id'] <=> (int) $b['department_id']);
            foreach ($ticketValues as $ticket) {
                if (isset($ticket['source_aspect_index'])) {
                    $aspect = $review['aspects'][$ticket['source_aspect_index']] ?? null;
                    if (! isset($values['source_review_id'], $review['id']) || $aspect === null
                        || ! in_array($aspect['sentiment'], ['negative', 'mixed'], true)) {
                        throw ValidationException::withMessages(['tickets' => 'Choose a ticket suggestion from the current feedback review.']);
                    }
                    $ticket['source_review_id'] = $review['id'];
                }
                $tickets->createForCase($id, $branch, $actor, $ticket);
            }
            if ($feedbackId !== null && ($values['include_recognition'] ?? false)) {
                foreach ($review['aspects'] ?? [] as $index => $aspect) {
                    if ($aspect['sentiment'] !== 'positive') {
                        continue;
                    }
                    $department = $aspect['department_id'] !== null && DB::table('departments')
                        ->where('id', $aspect['department_id'])->where('branch_id', $branch)->where('active', true)->exists()
                        ? $aspect['department_id'] : null;
                    DB::table('case_recognition_recommendations')->insert([
                        'case_id' => $id, 'department_id' => $department, 'topic' => $aspect['topic'], 'created_at' => now(),
                        'source_review_id' => $review['id'], 'source_aspect_index' => $review['id'] === null ? null : $index,
                    ]);
                }
            }

            return $reference;
        }, attempts: 3);

        return response()->json(['reference' => $reference], 201);
    }

    public function update(Request $request, string $reference): JsonResponse
    {
        $values = $request->validate([
            'status' => ['required', Rule::in(['open', 'closed'])],
            'owner_id' => ['required', 'integer'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $reference, $values): void {
            $case = $this->scope($request)->where('cases.reference', $reference)->lockForUpdate()->firstOrFail();
            abort_unless($this->canManage($request, (int) $case->branch_id), 403);
            $owner = (int) $values['owner_id'];
            $this->validateOwner($owner, (int) $case->branch_id);
            $statusChanges = $case->status !== $values['status'];
            if (! $statusChanges && (int) $case->owner_id === $owner) {
                return;
            }
            if (! filled($values['reason'] ?? null)) {
                throw ValidationException::withMessages(['reason' => 'Record a reason for changing case ownership or status.']);
            }
            if ($statusChanges && $values['status'] === 'closed') {
                abort_if(DB::table('tickets')->where('case_id', $case->id)
                    ->where('mandatory', true)->where('status', '<>', 'resolved')->exists(), 409, 'Resolve all mandatory tickets before closing this case.');
                abort_if(DB::table('case_responses')->where('case_id', $case->id)
                    ->whereIn('state', ['in_review', 'approved'])->exists(), 409, 'Finish or return pending response reviews before closing this case.');
            }

            DB::table('cases')->where('id', $case->id)->update([
                'status' => $values['status'], 'owner_id' => $owner,
                'closed_at' => $values['status'] === 'closed' ? ($case->closed_at ?? now()) : null, 'updated_at' => now(),
            ]);
            $this->activity->record($case->id, null, $request->user()->id,
                $statusChanges ? 'case_'.$values['status'] : 'case_owner_changed', [
                    'reason' => $values['reason'], 'previous_owner_id' => $case->owner_id, 'owner_id' => $owner,
                ]);
        });

        return response()->json(['message' => 'Case updated.']);
    }

    public function scope(Request $request): Builder
    {
        return $this->access->scope($request->user(), DB::table('cases'), 'cases.branch_id', departmentColumn: null, permission: 'case.view');
    }

    private function feedback(Request $request, string $reference): Builder
    {
        return $this->access->scope($request->user(), DB::table('feedback'), 'branch_id', 'department_id', 'feedback.view')
            ->where('reference', $reference)->where('expires_at', '>', now())
            ->whereIn('source', config('feedback_ai.sources'));
    }

    private function canManage(Request $request, int $branch): bool
    {
        return $this->access->allows($request->user(), 'case.manage', $branch);
    }

    private function validateOwner(int $owner, int $branch): void
    {
        if (! $this->access->eligibleUsers('case.manage', $branch)->contains(fn (object $user): bool => (int) $user->id === $owner)) {
            throw ValidationException::withMessages(['owner_id' => 'Choose an active case owner authorised for this branch.']);
        }
    }

    private function review(int $feedback, bool $lock = false): ?array
    {
        $query = DB::table('feedback_analyses')->where('feedback_id', $feedback)->where('state', 'reviewed');
        $analysis = ($lock ? $query->lockForUpdate() : $query)->first(['id', 'revision', 'review']);
        if ($analysis === null || $analysis->review === null) {
            return null;
        }
        $result = json_decode(Crypt::decryptString($analysis->review), true, flags: JSON_THROW_ON_ERROR);
        if (! in_array($result['decision'], ['accepted', 'corrected'], true)) {
            return null;
        }

        $review = DB::table('feedback_analysis_reviews')->where('analysis_id', $analysis->id)
            ->where('revision', $analysis->revision)->value('id');

        return [...$result, 'id' => $review === null ? null : (int) $review];
    }
}
