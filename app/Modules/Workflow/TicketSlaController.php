<?php

namespace App\Modules\Workflow;

use App\Modules\Access\StaffAccess;
use App\Modules\Cases\CaseActivity;
use App\Modules\Cases\TicketController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TicketSlaController
{
    public function __construct(
        private TicketController $tickets,
        private TicketWorkflow $workflow,
        private StaffAccess $access,
        private CaseActivity $activity,
        private WorkflowNotices $notices,
    ) {}

    public function show(Request $request, string $reference): JsonResponse
    {
        $ticket = $this->tickets->scope($request)->where('ticket.reference', $reference)->firstOrFail();
        $cycle = DB::table('ticket_workflows')->where('ticket_id', $ticket->id)->value('cycle');
        $timers = DB::table('ticket_sla_timers')->where('ticket_id', $ticket->id)->where('cycle', $cycle)->orderBy('id')->get()
            ->map(fn (object $timer): array => [
                'id' => $timer->id, 'milestone' => $timer->milestone, 'state' => $timer->state,
                'due_at' => $timer->due_at === null ? null : Carbon::parse($timer->due_at, 'UTC')->toISOString(),
                'completed_at' => $timer->completed_at === null ? null : Carbon::parse($timer->completed_at, 'UTC')->toISOString(),
                'escalation_level' => $timer->escalation_level,
            ]);
        $events = DB::table('ticket_sla_events as event')->join('ticket_sla_timers as timer', 'timer.id', '=', 'event.timer_id')
            ->where('timer.ticket_id', $ticket->id)->orderByDesc('event.id')->limit(50)
            ->get(['event.id', 'event.kind', 'event.level', 'event.acknowledged_at', 'event.created_at', 'timer.milestone', 'timer.cycle']);
        $exceptions = DB::table('ticket_sla_exceptions as exception')->join('ticket_sla_timers as timer', 'timer.id', '=', 'exception.timer_id')
            ->where('timer.ticket_id', $ticket->id)->orderByDesc('exception.id')->limit(50)
            ->get(['exception.id', 'exception.action', 'exception.state', 'exception.reason', 'exception.decision_reason', 'exception.requested_by', 'timer.milestone'])
            ->map(fn (object $row): array => [
                'id' => $row->id, 'action' => $row->action, 'state' => $row->state, 'milestone' => $row->milestone,
                'reason' => Crypt::decryptString($row->reason),
                'decision_reason' => $row->decision_reason === null ? null : Crypt::decryptString($row->decision_reason),
                'own_request' => (int) $row->requested_by === $request->user()->id,
            ]);

        return response()->json([
            'cycle' => $cycle, 'timers' => $timers, 'events' => $events, 'exceptions' => $exceptions,
            'can_work' => $this->tickets->canWork($request, $ticket),
            'can_verify' => $this->access->allows($request->user(), 'ticket.verify', $ticket->branch_id, $ticket->department_id),
            'verification' => DB::table('ticket_verification_requests')->where('ticket_id', $ticket->id)
                ->latest('id')->limit(12)->get(['id', 'state', 'created_at', 'decided_at']),
        ]);
    }

    public function milestone(Request $request, string $reference): JsonResponse
    {
        $values = $request->validate([
            'milestone' => ['required', Rule::in(['first_response', 'containment', 'customer_follow_up'])],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        DB::transaction(function () use ($request, $reference, $values): void {
            [$ticket] = $this->tickets->locked($request, $reference, 'ticket.work');
            $this->workflow->attach($ticket);
            abort_unless($this->workflow->complete($ticket->id, $values['milestone']), 409, 'This milestone is not active.');
            $this->activity->record($ticket->case_id, $ticket->id, $request->user()->id, 'sla_milestone_completed', [
                'reason' => $values['reason'], 'milestone' => $values['milestone'],
            ]);
        });

        return response()->json(['message' => 'Milestone recorded.']);
    }

    public function requestException(Request $request, string $reference): JsonResponse
    {
        $values = $request->validate([
            'timer_id' => ['required', 'integer'], 'action' => ['required', Rule::in(['pause', 'resume'])],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        DB::transaction(function () use ($request, $reference, $values): void {
            [$ticket] = $this->tickets->locked($request, $reference, 'ticket.work');
            $timer = DB::table('ticket_sla_timers')->where('id', $values['timer_id'])->where('ticket_id', $ticket->id)->lockForUpdate()->firstOrFail();
            abort_unless($timer->state === ($values['action'] === 'pause' ? 'running' : 'paused'), 409, 'This timer cannot be changed.');
            abort_if(DB::table('ticket_sla_exceptions')->where('timer_id', $timer->id)->where('state', 'pending')->exists(), 409, 'A request is already pending.');
            $id = DB::table('ticket_sla_exceptions')->insertGetId([
                'timer_id' => $timer->id, 'requested_by' => $request->user()->id, 'action' => $values['action'],
                'reason' => Crypt::encryptString($values['reason']), 'created_at' => now(),
            ]);
            $this->notices->exceptionRequested($ticket, $id, $request->user()->id);
        });

        return response()->json(['message' => 'SLA exception requested.'], 201);
    }

    public function decideException(Request $request, string $reference, int $exception): JsonResponse
    {
        $values = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'declined'])], 'reason' => ['required', 'string', 'max:1000'],
        ]);
        DB::transaction(function () use ($request, $reference, $exception, $values): void {
            [$ticket] = $this->tickets->locked($request, $reference, 'ticket.verify');
            $row = DB::table('ticket_sla_exceptions as exception')->join('ticket_sla_timers as timer', 'timer.id', '=', 'exception.timer_id')
                ->where('exception.id', $exception)->where('timer.ticket_id', $ticket->id)->firstOrFail(['exception.*']);
            $timer = DB::table('ticket_sla_timers')->where('id', $row->timer_id)->lockForUpdate()->firstOrFail();
            abort_if((int) $row->requested_by === $request->user()->id, 403, 'An independent reviewer must decide this request.');
            abort_unless($row->state === 'pending', 409, 'This request was already decided.');
            if ($values['decision'] === 'approved') {
                $applied = $row->action === 'pause' ? $this->workflow->pause($timer) : $this->workflow->resume($timer);
                abort_unless($applied, 409, 'The timer can no longer be changed.');
            }
            DB::table('ticket_sla_exceptions')->where('id', $row->id)->update([
                'state' => $values['decision'], 'decision_reason' => Crypt::encryptString($values['reason']),
                'decided_by' => $request->user()->id, 'decided_at' => now(),
            ]);
            $this->notices->exceptionDecided($ticket, $exception, $row->requested_by);
        });

        return response()->json(['message' => 'SLA exception decided.']);
    }

    public function acknowledge(Request $request, string $reference, int $event): JsonResponse
    {
        DB::transaction(function () use ($request, $reference, $event): void {
            [$ticket] = $this->tickets->locked($request, $reference, 'ticket.verify');
            $row = DB::table('ticket_sla_events as event')->join('ticket_sla_timers as timer', 'timer.id', '=', 'event.timer_id')
                ->where('event.id', $event)->where('event.kind', 'breach')->where('timer.ticket_id', $ticket->id)->firstOrFail(['event.id']);
            DB::table('ticket_sla_events')->where('id', $row->id)->whereNull('acknowledged_at')->update([
                'acknowledged_at' => now(), 'acknowledged_by' => $request->user()->id,
            ]);
        });

        return response()->json(['message' => 'Escalation acknowledged.']);
    }
}
