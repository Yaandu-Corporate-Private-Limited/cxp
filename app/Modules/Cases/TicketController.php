<?php

namespace App\Modules\Cases;

use App\Modules\Access\StaffAccess;
use App\Modules\Workflow\TicketWorkflow;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TicketController
{
    public function __construct(
        private StaffAccess $access,
        private TicketAssignment $assignment,
        private CaseActivity $activity,
        private TicketWorkflow $workflow,
    ) {}

    private function runningTimers(): Builder
    {
        return DB::table('ticket_sla_timers as timer')
            ->join('ticket_workflows as wf', function ($join): void {
                $join->on('wf.ticket_id', '=', 'timer.ticket_id')->on('wf.cycle', '=', 'timer.cycle');
            })->where('timer.state', 'running');
    }

    public function deadlineSummary(Request $request): JsonResponse
    {
        $input = $request->validate([
            'references' => ['required', 'array', 'max:50'],
            'references.*' => ['required', 'ulid'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = $this->scope($request)->whereIn('ticket.reference', $input['references'])
            ->where('ticket.status', '<>', 'resolved');
        if (isset($input['branch_id'])) {
            $query->where('ticket.branch_id', $input['branch_id']);
        }
        $tickets = $query->leftJoin('users as assignee', 'assignee.id', '=', 'ticket.assignee_id')
            ->get(['ticket.id', 'ticket.reference', 'ticket.title', 'ticket.branch_id', 'ticket.department_id', 'ticket.status', 'assignee.name as assignee'])
            ->keyBy('id');
        $rows = $tickets->isEmpty() ? collect() : $this->runningTimers()
            ->whereIn('timer.ticket_id', $tickets->keys())->where('timer.due_at', '<=', now())
            ->groupBy('timer.ticket_id')
            ->selectRaw('timer.ticket_id, MAX(timer.escalation_level) as peak, COUNT(*) as milestones')->get();
        $result = [];
        $permissions = [];
        foreach ($rows as $row) {
            $ticket = $tickets[$row->ticket_id];
            $result[] = [
                'reference' => $ticket->reference, 'title' => $ticket->title, 'status' => $ticket->status,
                'assignee' => $ticket->assignee, 'level' => (int) $row->peak, 'milestones' => (int) $row->milestones,
                'can_assign' => $permissions[$ticket->department_id] ??= $this->access->allows(
                    $request->user(), 'ticket.assign', $ticket->branch_id, $ticket->department_id
                ),
            ];
        }

        return response()->json(['data' => $result, 'has_more' => false]);
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'min:3', 'max:120'],
            'unassigned' => ['sometimes', 'boolean'],
            'overdue' => ['sometimes', 'boolean'],
            'escalations' => ['sometimes', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:30'],
            'branch_id' => ['nullable', 'integer'], 'department_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(config('casework.ticket_statuses'))],
            'active' => ['sometimes', 'boolean'], 'mine' => ['nullable', 'boolean'], 'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = $this->scope($request);
        if (isset($filters['q'])) {
            CaseworkSearch::apply($query, 'ticket', $filters['q'], 'TKT');
        }
        foreach (['branch_id', 'department_id', 'status'] as $field) {
            if (isset($filters[$field])) {
                $query->where('ticket.'.$field, $filters[$field]);
            }
        }
        if ($filters['mine'] ?? false) {
            $query->where('ticket.assignee_id', $request->user()->id);
        }
        if ($filters['active'] ?? false) {
            $query->where('ticket.status', '<>', 'resolved');
        }
        if ($filters['unassigned'] ?? false) {
            $query->whereNull('ticket.assignee_id');
        }
        $running = $this->runningTimers();
        if (($filters['escalations'] ?? false) || ($filters['overdue'] ?? false)) {
            $cutoff = ($filters['overdue'] ?? false) ? now() : now()->addHour();
            $query->where('ticket.status', '<>', 'resolved')
                ->whereExists((clone $running)->selectRaw('1')->whereColumn('timer.ticket_id', 'ticket.id')
                    ->where('timer.due_at', '<=', $cutoff));
        }
        $page = $query->join('departments', 'departments.id', '=', 'ticket.department_id')
            ->leftJoin('users as assignee', 'assignee.id', '=', 'ticket.assignee_id')->orderByDesc('ticket.id')
            ->simplePaginate($filters['per_page'] ?? 30, ['ticket.id', 'ticket.reference', 'ticket.title', 'ticket.status', 'ticket.priority', 'ticket.assignee_id',
                'ticket.branch_id', 'ticket.department_id', 'departments.name as department', 'assignee.name as assignee']);

        $ids = $page->getCollection()->where('status', '!=', 'resolved')->pluck('id');
        $deadlines = $ids->isEmpty() ? collect() : $running->whereIn('timer.ticket_id', $ids)
            ->groupBy('timer.ticket_id')->selectRaw('timer.ticket_id, MIN(timer.due_at) as deadline')
            ->pluck('deadline', 'ticket_id');
        $permissions = [];
        foreach ($page as $item) {
            $due = $deadlines->get($item->id);
            $item->deadline = $due ? Carbon::parse($due, 'UTC')->toISOString() : null;
            unset($item->id);
            $item->can_assign = $permissions[$item->department_id] ??= $this->access->allows(
                $request->user(), 'ticket.assign', $item->branch_id, $item->department_id
            );
        }

        return response()->json(['data' => $page->items(), 'has_more' => $page->hasMorePages()]);
    }

    public function show(Request $request, string $reference, RoutedFeedback $routing): JsonResponse
    {
        $row = $this->scope($request)->where('ticket.reference', $reference)
            ->join('cases', 'cases.id', '=', 'ticket.case_id')
            ->join('departments', 'departments.id', '=', 'ticket.department_id')
            ->leftJoin('users as assignee', 'assignee.id', '=', 'ticket.assignee_id')
            ->leftJoin('service_categories as category', 'category.id', '=', 'ticket.category_id')
            ->firstOrFail(['ticket.*', 'cases.reference as case_reference', 'cases.feedback_id', 'cases.status as parent_status', 'category.category as category', 'departments.name as department', 'assignee.name as assignee']);
        $branch = (int) $row->branch_id;
        $department = (int) $row->department_id;
        $visibleDependencies = $this->scope($request)->join('ticket_dependencies as edge', 'edge.depends_on_id', '=', 'ticket.id')
            ->where('edge.ticket_id', $row->id)->get(['ticket.reference', 'ticket.title', 'ticket.status']);
        $policy = $this->workflow->policy($row);
        $transitions = $this->availableTransitions($request, $row, $policy);
        $visible = array_intersect_key((array) $row, array_flip([
            'reference', 'case_reference', 'branch_id', 'department_id', 'department', 'category_id',
            'assignee_id', 'assignee', 'title', 'status', 'priority', 'category', 'routing_decision',
        ]));

        return response()->json(['data' => [
            ...$visible,
            'feedback_context' => $routing->context($request, $row->feedback_id),
            'mandatory' => (bool) $row->mandatory,
            'workflow' => ['name' => $policy->name, 'version' => $policy->version, 'status_path' => $this->workflow->statusPath($policy)],
            'transitions' => $transitions,
            'investigation' => $row->investigation === null ? null : Crypt::decryptString($row->investigation),
            'resolution_summary' => $row->resolution_summary === null ? null : Crypt::decryptString($row->resolution_summary),
            'can_view_case' => $this->access->allows($request->user(), 'case.view', $branch),
            'can_reject_assignment' => (int) $row->assignee_id === $request->user()->id
                && $this->canWork($request, $row)
                && in_array($row->status, ['open', 'acknowledged', 'in_progress', 'action_in_progress'], true),
            'can_decide_routing' => $row->parent_status === 'open' && $row->status !== 'resolved' && $this->canWork($request, $row),
            'can_work' => $this->canWork($request, $row),
            'evidence_enabled' => (bool) config('casework.evidence_scanner_enabled'),
            'can_assign' => $this->access->allows($request->user(), 'ticket.assign', $branch, $department),
            'can_verify' => $this->access->allows($request->user(), 'ticket.verify', $branch, $department),
            'can_manage_dependencies' => $this->access->allows($request->user(), 'case.manage', $branch),
            'dependencies' => $visibleDependencies,
            'has_blockers' => $this->hasBlockers($row->id),
            'verification_evidence' => DB::table('ticket_verification_requests as review')
                ->join('verification_evidence as item', 'item.verification_request_id', '=', 'review.id')
                ->join('ticket_attachments as attachment', 'attachment.id', '=', 'item.attachment_id')
                ->where('review.id', fn ($latest) => $latest->from('ticket_verification_requests')
                    ->where('ticket_id', $row->id)->selectRaw('max(id)'))->pluck('attachment.reference'),
            'activity' => $this->activity->timeline($row->case_id, $row->id),
        ]]);
    }

    public function routingDecision(Request $request, string $reference, RoutedFeedback $routing): JsonResponse
    {
        $decision = $request->validate(['decision' => ['required', Rule::in(['accepted', 'rejected'])]])['decision'];
        DB::transaction(function () use ($request, $reference, $routing, $decision): void {
            [$ticket, $case] = $this->locked($request, $reference, 'ticket.work');
            abort_unless($ticket->routing_decision !== null && $ticket->status !== 'resolved' && $case->status === 'open', 409);
            $routing->decide($ticket, $request->user()->id, $decision, true);
        });

        return response()->json(['decision' => $decision]);
    }

    public function create(Request $request, string $reference): JsonResponse
    {
        $values = $request->validate($this->creationRules());
        $ticket = DB::transaction(function () use ($request, $reference, $values): string {
            $case = $this->access->scope($request->user(), DB::table('cases'), 'branch_id', departmentColumn: null, permission: 'case.manage')
                ->where('reference', $reference)->lockForUpdate()->firstOrFail();
            abort_if($case->status === 'closed', 409, 'Reopen the case before adding tickets.');

            return $this->createForCase($case->id, (int) $case->branch_id, $request->user()->id, $values);
        }, attempts: 3);

        return response()->json(['reference' => $ticket], 201);
    }

    public function creationRules(string $prefix = ''): array
    {
        return [
            $prefix.'title' => ['required', 'string', 'max:140'],
            $prefix.'department_id' => ['required', 'integer'],
            $prefix.'category_id' => ['nullable', 'integer'],
            $prefix.'priority' => ['required', Rule::in(config('casework.priorities'))],
            $prefix.'mandatory' => ['required', 'boolean'],
            $prefix.'assignment' => ['required', Rule::in(['automatic', 'manual', 'unassigned'])],
            $prefix.'assignee_id' => ['nullable', 'integer'],
        ];
    }

    public function createForCase(int $case, int $branch, int $actor, array $values): string
    {
        $department = (int) $values['department_id'];
        $this->validateDepartment($branch, $department, $values['category_id'] ?? null);
        $assignee = $this->resolveAssignee($values, $branch, $department);
        $reference = (string) Str::ulid();
        $id = DB::table('tickets')->insertGetId([
            'reference' => $reference, 'case_id' => $case, 'branch_id' => $branch,
            'department_id' => $department, 'category_id' => $values['category_id'] ?? null,
            'title' => $values['title'], 'priority' => $values['priority'], 'mandatory' => $values['mandatory'],
            'assignee_id' => $assignee, 'created_at' => now(), 'updated_at' => now(),
            'routing_decision' => $values['routing_decision'] ?? null,
            'source_review_id' => $values['source_review_id'] ?? null,
            'source_aspect_index' => $values['source_aspect_index'] ?? null,
        ]);
        $this->workflow->attach(DB::table('tickets')->where('id', $id)->firstOrFail());
        $this->activity->record($case, $id, $actor, 'ticket_created', ['assignee_id' => $assignee]);
        $this->activity->record($case, null, $actor, 'departmental_ticket_added', ['ticket_reference' => $reference]);

        return $reference;
    }

    public function escalate(Request $request, string $reference): JsonResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:1000']])['reason'];
        DB::transaction(function () use ($request, $reference, $reason): void {
            [$ticket] = $this->locked($request, $reference, 'ticket.assign');
            abort_if($ticket->status === 'resolved', 409);
            $timer = DB::table('ticket_sla_timers')->where('ticket_id', $ticket->id)->where('state', 'running')
                ->where('due_at', '<=', now()->addHour())->orderBy('due_at')->orderBy('id')->lockForUpdate()->first();
            abort_unless($timer, 409, 'No running deadline is due within one hour.');
            $key = 'manual-escalation-'.$timer->id;
            abort_if(DB::table('workflow_notices')->where('event_key', $key)->exists(), 409, 'Already escalated for this deadline.');
            $targets = $this->access->eligibleUsers('sla.escalation.2', $ticket->branch_id, $ticket->department_id);
            $sent = 0;
            foreach ($targets as $user) {
                if ($user->id === $request->user()->id || ! $this->access->mayReceiveTicketNotice($user->id, $ticket, false)) {
                    continue;
                }
                DB::table('workflow_notices')->insert([
                    'user_id' => $user->id, 'ticket_id' => $ticket->id, 'event_key' => $key,
                    'template' => 'manual_escalation', 'message' => 'A manager requested review of this deadline.',
                    'created_at' => now(), 'email_claimed_at' => now(), 'broadcast_claimed_at' => now(),
                ]);
                $sent++;
            }
            abort_unless($sent, 409, 'No other eligible reviewer is available.');
            $this->activity->record($ticket->case_id, $ticket->id, $request->user()->id, 'manual_escalation', ['reason' => $reason]);
        }, attempts: 3);

        return response()->json(['message' => 'Internal escalation recorded.']);
    }

    public function bulkAssignment(Request $request): JsonResponse
    {
        $values = $request->validate([
            'references' => ['required', 'array', 'list', 'max:30'],
            'references.*' => ['required', 'ulid', 'distinct'],
            'department_id' => ['required', 'integer'],
            'assignee_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        sort($values['references']);
        DB::transaction(function () use ($request, $values): void {
            foreach ($values['references'] as $reference) {
                $this->assignOne($request, $reference, $values + ['assignment' => 'manual'], true);
            }
        }, attempts: 3);

        return response()->json(['assigned' => count($values['references'])]);
    }

    public function assignment(Request $request, string $reference): JsonResponse
    {
        $values = $request->validate([
            'department_id' => ['required', 'integer'], 'category_id' => ['nullable', 'integer'],
            'assignment' => ['required', Rule::in(['automatic', 'manual', 'unassigned'])],
            'assignee_id' => ['nullable', 'integer'], 'reason' => ['required', 'string', 'max:1000'],
        ]);

        DB::transaction(fn () => $this->assignOne($request, $reference, $values), attempts: 3);

        return response()->json(['message' => 'Assignment updated.']);
    }

    private function assignOne(Request $request, string $reference, array $values, bool $bulk = false): void
    {
        [$row] = $this->locked($request, $reference, 'ticket.assign');
        if ($bulk) {
            abort_unless((int) $values['department_id'] === (int) $row->department_id, 409, 'Refresh the queue and select one department.');
            $values['category_id'] = $row->category_id;
        }
        $branch = (int) $row->branch_id;
        $department = (int) $values['department_id'];
        abort_unless($this->access->allows($request->user(), 'ticket.assign', $branch, $department), 403);
        abort_unless(in_array($row->status, ['open', 'acknowledged', 'in_progress', 'action_in_progress'], true), 409, 'Return the ticket to investigation before changing assignment.');
        $this->validateDepartment($branch, $department, $values['category_id'] ?? null);
        $assignee = $this->resolveAssignee($values, $branch, $department);
        DB::table('tickets')->where('id', $row->id)->update([
            'department_id' => $department, 'category_id' => $values['category_id'] ?? null,
            'routing_decision' => $row->routing_decision !== null && (int) $row->department_id !== $department ? 'routed' : $row->routing_decision,
            'assignee_id' => $assignee, 'updated_at' => now(),
        ]);
        $this->activity->record($row->case_id, $row->id, $request->user()->id,
            (int) $row->department_id === $department ? 'ticket_reassigned' : 'ticket_transferred', [
                'reason' => $values['reason'], 'previous_department_id' => $row->department_id,
                'department_id' => $department, 'previous_assignee_id' => $row->assignee_id, 'assignee_id' => $assignee,
            ]);
    }

    public function rejectAssignment(Request $request, string $reference): JsonResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:1000']])['reason'];
        DB::transaction(function () use ($request, $reference, $reason): void {
            [$row] = $this->locked($request, $reference, 'ticket.work');
            abort_unless((int) $row->assignee_id === $request->user()->id, 403);
            abort_unless(in_array($row->status, ['open', 'acknowledged', 'in_progress', 'action_in_progress'], true), 409);
            DB::table('tickets')->where('id', $row->id)->update(['assignee_id' => null, 'updated_at' => now()]);
            $this->activity->record($row->case_id, $row->id, $request->user()->id, 'assignment_rejected', ['reason' => $reason]);
        });

        return response()->json(['message' => 'Assignment returned to the department.']);
    }

    public function investigation(Request $request, string $reference): JsonResponse
    {
        $text = $request->validate(['investigation' => ['required', 'string', 'max:6000']])['investigation'];
        DB::transaction(function () use ($request, $reference, $text): void {
            [$row] = $this->locked($request, $reference, 'ticket.work');
            abort_unless(in_array($row->status, ['open', 'acknowledged', 'in_progress', 'action_in_progress'], true), 409);
            DB::table('tickets')->where('id', $row->id)->update([
                'investigation' => Crypt::encryptString($text), 'updated_at' => now(),
            ]);
            $this->activity->record($row->case_id, $row->id, $request->user()->id, 'investigation_saved');
        });

        return response()->json(['message' => 'Investigation saved.']);
    }

    public function comment(Request $request, string $reference): JsonResponse
    {
        $comment = $request->validate(['comment' => ['required', 'string', 'max:3000']])['comment'];
        DB::transaction(function () use ($request, $reference, $comment): void {
            [$row] = $this->locked($request, $reference, 'ticket.work');
            $this->activity->record($row->case_id, $row->id, $request->user()->id, 'ticket_comment', ['comment' => $comment]);
        });

        return response()->json(['message' => 'Comment added.'], 201);
    }

    public function transition(Request $request, string $reference): JsonResponse
    {
        $values = $request->validate([
            'status' => ['required', Rule::in(config('casework.ticket_statuses'))],
            'reason' => ['nullable', 'string', 'max:1000'],
            'resolution_summary' => ['nullable', 'required_if:status,pending_verification', 'string', 'max:4000'],
            'evidence' => ['prohibited_unless:status,pending_verification', 'array', 'list', 'max:20'],
            'evidence.*' => ['required', 'string', 'regex:/^[0-9A-Z]{26}$/', 'distinct'],
        ]);
        DB::transaction(function () use ($request, $reference, $values): void {
            [$row, $case] = $this->locked($request, $reference);
            $actor = $request->user();
            $target = $values['status'];
            $policy = $this->workflow->attach($row);
            $edge = $this->workflow->definition($policy)['transitions'][$row->status.':'.$target] ?? null;
            abort_if($edge === null, 409, 'This workflow does not allow the requested transition.');
            abort_unless($this->allowsTransition($request, $row, $edge['permission']), 403);
            $verification = in_array($row->status, ['pending_verification', 'resolved'], true);
            if (($edge['reason_required'] ?? false) && ! filled($values['reason'] ?? null)) {
                throw ValidationException::withMessages(['reason' => 'The workflow requires a reason for this transition.']);
            }

            $evidence = [];
            $fields = ['status' => $target, 'updated_at' => now()];
            if ($target === 'pending_verification') {
                $references = $values['evidence'] ?? [];
                $evidence = DB::table('ticket_attachments')->where('ticket_id', $row->id)
                    ->whereNotNull('scanned_at')->whereIn('reference', $references)->pluck('id')->all();
                if (count($evidence) !== count($references)) {
                    throw ValidationException::withMessages(['evidence' => 'Select scanned evidence belonging to this ticket.']);
                }
                $fields['resolution_summary'] = Crypt::encryptString($values['resolution_summary']);
                $fields['submitted_for_verification_by'] = $actor->id;
            }
            if ($target === 'resolved') {
                abort_if($this->hasBlockers($row->id), 409, 'Resolve ticket dependencies before verifying this ticket.');
                abort_if(in_array($row->priority, ['high', 'urgent'], true)
                    && in_array($actor->id, [(int) $row->assignee_id, (int) $row->submitted_for_verification_by], true),
                    403, 'High-risk tickets require an independent verifier.');
                $fields['resolved_at'] = now();
            }
            if ($target === 'in_progress' && $verification) {
                if (! filled($values['reason'] ?? null)) {
                    throw ValidationException::withMessages(['reason' => 'Explain why this ticket is returning to investigation.']);
                }
                abort_if(DB::table('ticket_dependencies as edge')->join('tickets', 'tickets.id', '=', 'edge.ticket_id')
                    ->where('edge.depends_on_id', $row->id)->where('tickets.status', 'resolved')->exists(), 409,
                    'Reopen the resolved dependent tickets first.');
                $fields['resolved_at'] = null;
                if ($row->mandatory && $case->status === 'closed') {
                    DB::table('cases')->where('id', $case->id)->update(['status' => 'open', 'closed_at' => null, 'updated_at' => now()]);
                    $this->activity->record($case->id, null, $actor->id, 'case_reopened', ['reason' => 'A mandatory ticket returned to investigation.']);
                }
            }

            DB::table('tickets')->where('id', $row->id)->update($fields);
            $this->workflow->onTransition($row, $target, $actor->id, $evidence);
            $this->activity->record($row->case_id, $row->id, $actor->id, 'ticket_status_changed', [
                'from' => $row->status, 'to' => $target, 'reason' => $values['reason'] ?? null,
            ]);
        });

        return response()->json(['message' => 'Ticket status updated.']);
    }

    public function addDependency(Request $request, string $reference): JsonResponse
    {
        $target = $request->validate(['depends_on' => ['required', 'ulid']])['depends_on'];
        DB::transaction(function () use ($request, $reference, $target): void {
            [$row] = $this->locked($request, $reference);
            abort_unless($this->access->allows($request->user(), 'case.manage', (int) $row->branch_id), 403);
            abort_if($row->status === 'resolved', 409, 'Reopen the ticket before adding dependencies.');
            $required = DB::table('tickets')->where('case_id', $row->case_id)->where('reference', $target)->firstOrFail(['id']);
            $edges = DB::table('ticket_dependencies')->where('case_id', $row->case_id)->get(['ticket_id', 'depends_on_id'])->groupBy('ticket_id');
            $queue = [(int) $required->id];
            $visited = [];
            while ($queue !== []) {
                $id = array_pop($queue);
                abort_if($id === (int) $row->id, 409, 'A dependency cannot create a cycle.');
                if (isset($visited[$id])) {
                    continue;
                }
                $visited[$id] = true;
                foreach ($edges->get($id, []) as $edge) {
                    $queue[] = (int) $edge->depends_on_id;
                }
            }
            $inserted = DB::table('ticket_dependencies')->insertOrIgnore([
                'case_id' => $row->case_id, 'ticket_id' => $row->id, 'depends_on_id' => $required->id,
            ]);
            if ($inserted) {
                $this->activity->record($row->case_id, $row->id, $request->user()->id, 'dependency_added');
            }
        });

        return response()->json(['message' => 'Dependency saved.']);
    }

    public function removeDependency(Request $request, string $reference, string $required): JsonResponse
    {
        DB::transaction(function () use ($request, $reference, $required): void {
            [$row] = $this->locked($request, $reference);
            abort_unless($this->access->allows($request->user(), 'case.manage', (int) $row->branch_id), 403);
            abort_if($row->status === 'resolved', 409);
            $dependency = DB::table('tickets')->where('case_id', $row->case_id)->where('reference', $required)->firstOrFail(['id']);
            abort_unless(DB::table('ticket_dependencies')->where('ticket_id', $row->id)->where('depends_on_id', $dependency->id)->delete(), 404);
            $this->activity->record($row->case_id, $row->id, $request->user()->id, 'dependency_removed', ['ticket_reference' => $required]);
        });

        return response()->json(['message' => 'Dependency removed.']);
    }

    public function options(Request $request, int $department): JsonResponse
    {
        $row = $this->access->scope($request->user(), DB::table('departments'), 'branch_id', 'id', 'ticket.assign')
            ->where('id', $department)->firstOrFail();

        return response()->json([
            'staff' => $this->access->eligibleUsers(['ticket.work', 'ticket.work_assigned'], $row->branch_id, $department),
            'rule' => DB::table('ticket_assignment_rules')->where('department_id', $department)->first(),
        ]);
    }

    public function saveRule(Request $request, int $department): JsonResponse
    {
        $values = $request->validate([
            'strategy' => ['required', Rule::in(['workload', 'round_robin'])],
            'default_user_id' => ['nullable', 'integer'], 'backup_user_id' => ['nullable', 'integer', 'different:default_user_id'],
        ]);
        DB::transaction(function () use ($request, $department, $values): void {
            $row = $this->access->scope($request->user(), DB::table('departments'), 'branch_id', 'id', 'ticket.assign')
                ->where('id', $department)->lockForUpdate()->firstOrFail();
            foreach (['default_user_id', 'backup_user_id'] as $field) {
                if (isset($values[$field])) {
                    $this->assignment->validateAssignee((int) $values[$field], (int) $row->branch_id, $department);
                }
            }
            DB::table('ticket_assignment_rules')->updateOrInsert(['department_id' => $department], $values);
            DB::table('audit_events')->insert([
                'actor_id' => $request->user()->id, 'action' => 'ticket_assignment_rule.updated',
                'resource_id' => (string) $department, 'changed_fields' => json_encode(array_keys($values), JSON_THROW_ON_ERROR), 'occurred_at' => now(),
            ]);
        });

        return response()->json(['message' => 'Assignment rule saved.']);
    }

    public function scope(Request $request): Builder
    {
        $user = $request->user();

        return DB::table('tickets as ticket')->where(function (Builder $query) use ($user): void {
            $query->where(fn (Builder $all) => $this->access->scope($user, $all->whereRaw('1 = 1'), 'ticket.branch_id', 'ticket.department_id', 'ticket.view'))
                ->orWhere(fn (Builder $assigned) => $this->access->scope($user, $assigned->where('ticket.assignee_id', $user->id),
                    'ticket.branch_id', 'ticket.department_id', 'ticket.view_assigned'));
        });
    }

    public function locked(Request $request, string $reference, ?string $permission = null): array
    {
        $located = $this->scope($request)->where('ticket.reference', $reference)->firstOrFail(['ticket.case_id']);
        $case = DB::table('cases')->where('id', $located->case_id)->lockForUpdate()->firstOrFail();
        $row = $this->scope($request)->where('ticket.reference', $reference)->lockForUpdate()->firstOrFail();
        if ($permission !== null) {
            abort_unless($permission === 'ticket.work' ? $this->canWork($request, $row)
                : $this->access->allows($request->user(), $permission, (int) $row->branch_id, (int) $row->department_id), 403);
        }

        return [$row, $case];
    }

    private function availableTransitions(Request $request, object $ticket, object $policy): array
    {
        $values = [];
        foreach ($this->workflow->definition($policy)['transitions'] as $edge => $rule) {
            [$from, $to] = explode(':', $edge);
            if ($from === $ticket->status && $this->allowsTransition($request, $ticket, $rule['permission'])) {
                $values[] = ['status' => $to, 'reason_required' => (bool) $rule['reason_required']
                    || ($to === 'in_progress' && in_array($from, ['pending_verification', 'resolved'], true))];
            }
        }

        return $values;
    }

    private function allowsTransition(Request $request, object $ticket, string $permission): bool
    {
        return match ($permission) {
            'work' => $this->canWork($request, $ticket),
            'verify' => $this->access->allows($request->user(), 'ticket.verify', $ticket->branch_id, $ticket->department_id),
            default => $this->access->allows($request->user(), 'case.manage', $ticket->branch_id),
        };
    }

    public function canWork(Request $request, object $row): bool
    {
        $user = $request->user();
        $branch = (int) $row->branch_id;
        $department = (int) $row->department_id;

        return $this->access->allows($user, 'ticket.work', $branch, $department)
            || ((int) $row->assignee_id === $user->id && $this->access->allows($user, 'ticket.work_assigned', $branch, $department));
    }

    private function resolveAssignee(array $values, int $branch, int $department): ?int
    {
        if ($values['assignment'] === 'unassigned') {
            return null;
        }
        if ($values['assignment'] === 'automatic') {
            return $this->assignment->automatic($branch, $department);
        }
        if (! isset($values['assignee_id'])) {
            throw ValidationException::withMessages(['assignee_id' => 'Select a staff member for manual assignment.']);
        }
        $assignee = (int) $values['assignee_id'];
        $this->assignment->validateAssignee($assignee, $branch, $department);

        return $assignee;
    }

    private function validateDepartment(int $branch, int $department, int|string|null $category): void
    {
        if (! DB::table('departments')->where('id', $department)->where('branch_id', $branch)->where('active', true)->exists()) {
            throw ValidationException::withMessages(['department_id' => 'Select an active department in this branch.']);
        }
        if ($category !== null && ! DB::table('service_categories')->where('id', $category)
            ->where('branch_id', $branch)->where('department_id', $department)->exists()) {
            throw ValidationException::withMessages(['category_id' => 'Select a category mapped to this department.']);
        }
    }

    private function hasBlockers(int $ticket): bool
    {
        return DB::table('ticket_dependencies as edge')->join('tickets', 'tickets.id', '=', 'edge.depends_on_id')
            ->where('edge.ticket_id', $ticket)->where('tickets.status', '<>', 'resolved')->exists();
    }
}
