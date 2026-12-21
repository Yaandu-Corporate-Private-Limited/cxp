<?php

namespace App\Modules\Improvement;

use App\Modules\Access\StaffAccess;
use App\Modules\Cases\TicketController;
use App\Modules\Feedback\InboxController;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ImprovementController
{
    public function __construct(private StaffAccess $access, private TicketController $tickets, private RecurrenceMeasurement $measurement) {}

    public function index(Request $request): JsonResponse
    {
        $values = $request->validate([
            'state' => ['nullable', Rule::in(['open', 'monitoring', 'reviewed'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);
        $user = $request->user();
        $directory = $this->access->scope($user, DB::table('departments'), 'branch_id', 'id', 'capa.view');
        abort_unless((clone $directory)->exists() || $this->access->allows($user, 'capa.view'), 403);
        $plans = $this->scope($request)->when(isset($values['state']), fn (Builder $query) => $query->where('plan.state', $values['state']))
            ->orderByDesc('plan.id')->simplePaginate(25, ['plan.reference', 'plan.title', 'plan.state', 'plan.effective_date', 'plan.window_days']);

        return $this->json([
            'data' => collect($plans->items())->map(fn (object $plan): array => [...(array) $plan, 'title' => Crypt::decryptString($plan->title)]),
            'has_more' => $plans->hasMorePages(),
            'categories' => $this->access->scope($user, DB::table('service_categories as category'), 'category.branch_id', 'category.department_id', 'capa.manage')
                ->join('departments as department', 'department.id', '=', 'category.department_id')->where('department.active', true)
                ->join('branches as branch', 'branch.id', '=', 'category.branch_id')->where('branch.active', true)
                ->orderBy('branch.name')->orderBy('department.name')->orderBy('category.category')
                ->get(['category.id', 'category.category', 'category.service', 'department.name as department', 'branch.name as branch']),
        ]);
    }

    public function create(Request $request): JsonResponse
    {
        $values = $request->validate([
            'title' => ['required', 'string', 'max:140'],
            'root_cause' => ['required', 'string', 'max:4000'],
            'whys' => ['sometimes', 'array', 'list', 'max:5'],
            'whys.*' => ['nullable', 'string', 'max:800'],
            'category_id' => ['required', 'integer'],
            'window_days' => ['required', 'integer', 'between:7,90'],
            'ticket_references' => ['required', 'list', 'min:1', 'max:25'],
            'ticket_references.*' => ['required', 'ulid', 'distinct:ignore_case'],
        ]);
        $category = $this->access->scope($request->user(), DB::table('service_categories as category'), 'category.branch_id', 'category.department_id', 'capa.manage')
            ->join('departments as department', 'department.id', '=', 'category.department_id')->where('department.active', true)
            ->join('branches as branch', 'branch.id', '=', 'category.branch_id')->where('branch.active', true)
            ->where('category.id', $values['category_id'])->firstOrFail(['category.id', 'category.branch_id', 'category.department_id']);
        $reference = (string) Str::ulid();
        DB::transaction(function () use ($request, $values, $category, $reference): void {
            $ids = $this->linkedTickets($request, $category, $values['ticket_references']);
            $id = DB::table('improvement_plans')->insertGetId([
                'reference' => $reference, 'branch_id' => $category->branch_id, 'department_id' => $category->department_id,
                'category_id' => $category->id, 'created_by' => $request->user()->id, 'created_at' => now(),
                'title' => Crypt::encryptString($values['title']), 'root_cause' => Crypt::encryptString($values['root_cause']),
                ...isset($values['whys']) ? ['why_answers' => Crypt::encryptString(json_encode($values['whys'], JSON_THROW_ON_ERROR))] : [],
                'window_days' => $values['window_days'],
            ]);
            $this->recordLinks($id, $ids);
        });

        return $this->json(['reference' => $reference], 201);
    }

    public function show(Request $request, string $reference): JsonResponse
    {
        $plan = $this->scope($request)->where('plan.reference', $reference)->firstOrFail();
        $cohort = DB::table('service_categories as category')->join('branches as branch', 'branch.id', '=', 'category.branch_id')
            ->join('departments as department', 'department.id', '=', 'category.department_id')->where('category.id', $plan->category_id)
            ->firstOrFail(['branch.name as branch', 'department.name as department', 'category.category']);
        $review = DB::table('improvement_reviews')->where('improvement_plan_id', $plan->id)->first();
        $actions = DB::table('improvement_actions')->where('improvement_plan_id', $plan->id)->orderBy('id')->get();
        $actor = $request->user();

        return $this->json(['data' => [
            'reference' => $plan->reference, 'title' => Crypt::decryptString($plan->title),
            'whys' => empty($plan->why_answers) ? [] : json_decode(Crypt::decryptString($plan->why_answers), true, flags: JSON_THROW_ON_ERROR),
            'excerpts' => app(InboxController::class)->records($request)
                ->whereIn('feedback.id', $this->tickets->scope($request)
                    ->join('improvement_tickets as link', 'link.ticket_id', '=', 'ticket.id')
                    ->join('cases', 'cases.id', '=', 'ticket.case_id')
                    ->where('link.improvement_plan_id', $plan->id)->select('cases.feedback_id'))
                ->orderByDesc('feedback.id')->limit(5)->pluck('feedback.message')
                ->map(fn ($message) => Str::limit(Crypt::decryptString($message), 140)),
            'root_cause' => Crypt::decryptString($plan->root_cause), 'state' => $plan->state,
            'effective_date' => $plan->effective_date, 'window_days' => $plan->window_days, 'cohort' => $cohort,
            'review_available_at' => $plan->effective_date === null ? null : Carbon::parse($plan->effective_date, 'UTC')->addDays($plan->window_days)->toDateString(),
            'can_manage' => $this->access->allows($actor, 'capa.manage', $plan->branch_id, $plan->department_id),
            'can_review' => $this->canReview($request, $plan),
            'actions' => $actions->map(fn (object $action): array => [
                'id' => $action->id, 'kind' => $action->kind, 'description' => Crypt::decryptString($action->description),
                'completion_note' => $action->completion_note === null ? null : Crypt::decryptString($action->completion_note),
                'completed_at' => $action->completed_at,
            ]),
            'tickets' => $this->tickets->scope($request)->join('improvement_tickets as link', 'link.ticket_id', '=', 'ticket.id')
                ->where('link.improvement_plan_id', $plan->id)->orderBy('ticket.id')->pluck('ticket.reference'),
            'review' => $review === null ? null : [
                'measurement' => json_decode($review->measurement, true, flags: JSON_THROW_ON_ERROR),
                'note' => Crypt::decryptString($review->note),
            ],
        ]]);
    }

    public function revise(Request $request, string $reference): JsonResponse
    {
        $values = $request->validate([
            'title' => ['required', 'string', 'max:140'], 'root_cause' => ['required', 'string', 'max:4000'],
            'whys' => ['sometimes', 'array', 'list', 'max:5'],
            'whys.*' => ['nullable', 'string', 'max:800'],
            'window_days' => ['required', 'integer', 'between:7,90'],
        ]);
        DB::transaction(function () use ($request, $reference, $values): void {
            $plan = $this->managed($request, $reference);
            DB::table('improvement_plans')->where('id', $plan->id)->update([
                'title' => Crypt::encryptString($values['title']), 'root_cause' => Crypt::encryptString($values['root_cause']),
                ...isset($values['whys']) ? ['why_answers' => Crypt::encryptString(json_encode($values['whys'], JSON_THROW_ON_ERROR))] : [],
                'window_days' => $values['window_days'],
            ]);
        });

        return $this->json(['message' => 'Improvement plan updated.']);
    }

    public function link(Request $request, string $reference): JsonResponse
    {
        $values = $request->validate(['ticket_reference' => ['required', 'ulid']]);
        DB::transaction(function () use ($request, $reference, $values): void {
            $plan = $this->managed($request, $reference);
            $ids = $this->linkedTickets($request, (object) ['id' => $plan->category_id, 'branch_id' => $plan->branch_id, 'department_id' => $plan->department_id], [$values['ticket_reference']]);
            $this->recordLinks($plan->id, $ids);
        });

        return $this->json(['message' => 'Ticket linked.']);
    }

    public function action(Request $request, string $reference): JsonResponse
    {
        $values = $request->validate([
            'kind' => ['required', Rule::in(['corrective', 'preventive'])], 'description' => ['required', 'string', 'max:2000'],
        ]);
        DB::transaction(function () use ($request, $reference, $values): void {
            $plan = $this->managed($request, $reference);
            DB::table('improvement_actions')->insert([
                'improvement_plan_id' => $plan->id, 'kind' => $values['kind'], 'created_by' => $request->user()->id, 'description' => Crypt::encryptString($values['description']),
            ]);
        });

        return $this->json(['message' => 'Action added.'], 201);
    }

    public function complete(Request $request, string $reference, int $action): JsonResponse
    {
        $values = $request->validate(['note' => ['required', 'string', 'max:2000']]);
        DB::transaction(function () use ($request, $reference, $action, $values): void {
            $plan = $this->managed($request, $reference);
            $changed = DB::table('improvement_actions')->where('improvement_plan_id', $plan->id)->where('id', $action)->whereNull('completed_at')->update([
                'completion_note' => Crypt::encryptString($values['note']), 'completed_by' => $request->user()->id, 'completed_at' => now(),
            ]);
            abort_unless($changed === 1, 409, 'This action is unavailable or already complete.');
        });

        return $this->json(['message' => 'Action completed.']);
    }

    public function monitor(Request $request, string $reference): JsonResponse
    {
        DB::transaction(function () use ($request, $reference): void {
            $plan = $this->managed($request, $reference);
            $actions = DB::table('improvement_actions')->where('improvement_plan_id', $plan->id);
            abort_unless((clone $actions)->distinct()->count('kind') === 2 && ! (clone $actions)->whereNull('completed_at')->exists(),
                409, 'Complete at least one corrective and one preventive action before monitoring.');
            DB::table('improvement_plans')->where('id', $plan->id)->update([
                'state' => 'monitoring', 'effective_date' => now('UTC')->addDay()->toDateString(), 'started_by' => $request->user()->id,
            ]);
        });

        return $this->json(['message' => 'Monitoring started.']);
    }

    public function review(Request $request, string $reference): JsonResponse
    {
        $values = $request->validate(['note' => ['required', 'string', 'max:2000']]);
        DB::transaction(function () use ($request, $reference, $values): void {
            $plan = $this->scope($request)->where('plan.reference', $reference)->lockForUpdate()->firstOrFail();
            abort_unless($this->canReview($request, $plan), 403, 'An independent reviewer must review effectiveness.');
            abort_unless($plan->state === 'monitoring', 409, 'This plan is not awaiting review.');
            $result = $this->measurement->measure($plan);
            DB::table('improvement_reviews')->insert([
                'improvement_plan_id' => $plan->id, 'reviewed_by' => $request->user()->id, 'note' => Crypt::encryptString($values['note']),
                'measurement' => json_encode($result, JSON_THROW_ON_ERROR), 'reviewed_at' => now(),
            ]);
            DB::table('improvement_plans')->where('id', $plan->id)->update(['state' => 'reviewed']);
        });

        return $this->json(['message' => 'Effectiveness review recorded.']);
    }

    public function scope(Request $request): Builder
    {
        return $this->access->scope($request->user(), DB::table('improvement_plans as plan'), 'plan.branch_id', 'plan.department_id', 'capa.view');
    }

    private function managed(Request $request, string $reference): object
    {
        $plan = $this->scope($request)->where('plan.reference', $reference)->lockForUpdate()->firstOrFail();
        abort_unless($this->access->allows($request->user(), 'capa.manage', $plan->branch_id, $plan->department_id), 403);
        abort_unless($plan->state === 'open', 409, 'The plan is locked once monitoring starts.');

        return $plan;
    }

    private function canReview(Request $request, object $plan): bool
    {
        $actor = $request->user();

        return ! in_array($actor->id, [(int) $plan->created_by, (int) $plan->started_by], true)
            && $this->access->allows($actor, 'capa.review', $plan->branch_id, $plan->department_id)
            && ! DB::table('improvement_actions')->where('improvement_plan_id', $plan->id)->where(fn (Builder $query) => $query->where('completed_by', $actor->id)->orWhere('created_by', $actor->id))->exists();
    }

    private function linkedTickets(Request $request, object $category, array $references): array
    {
        $ids = $this->tickets->scope($request)->where('ticket.branch_id', $category->branch_id)
            ->where('ticket.department_id', $category->department_id)->where('ticket.category_id', $category->id)
            ->whereIn('ticket.reference', array_map('strtoupper', $references))->orderBy('ticket.id')->lockForUpdate()->pluck('ticket.id')->all();
        if (count($ids) !== count($references)) {
            throw ValidationException::withMessages(['ticket_references' => 'Use accessible ticket references from the selected service category.']);
        }

        return $ids;
    }

    private function recordLinks(int $plan, array $ids): void
    {
        DB::table('improvement_tickets')->insertOrIgnore(array_map(
            fn (int $id): array => ['improvement_plan_id' => $plan, 'ticket_id' => $id], $ids
        ));
    }

    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'no-store');
    }
}
