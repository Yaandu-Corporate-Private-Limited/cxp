<?php

namespace App\Modules\Workflow;

use App\Modules\Access\StaffAccess;
use App\Modules\Cases\CaseController;
use App\Modules\Cases\TicketController;
use App\Modules\Feedback\InboxController;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class NoticeController
{
    public function __construct(private WorkflowNotices $notices) {}

    public function index(Request $request, StaffAccess $access, TicketController $tickets, CaseController $cases, InboxController $inbox): JsonResponse
    {
        abort_unless($access->verified($request->user()), 403);
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        $page = $this->visible($request, $tickets, $access)->orderByDesc('id')
            ->simplePaginate(50, ['id', 'ticket_id', 'message', 'template', 'created_at', 'read_at', 'event_key']);
        $rows = $page->getCollection();
        $extra = [];
        if ($request->boolean('preview') && $page->currentPage() === 1) {
            // The header shows four items but marks all unread notices in the latest 50.
            $extra['unread_ids'] = $rows->whereNull('read_at')->pluck('id');
            $rows = $rows->take(4);
            if ($request->boolean('compact')) {
                // A recipient may see an executive alert without access to the ticket.
                $ids = $rows->pluck('ticket_id')->filter();
                $references = $ids->isEmpty() ? collect() : $tickets->scope($request)
                    ->whereIn('ticket.id', $ids)->pluck('ticket.reference', 'ticket.id');
                $rows->transform(function (object $row) use ($references): object {
                    $row->ticket_reference = $references->get($row->ticket_id);
                    $row->ticket = $row->case = $row->feedback = $row->sla = null;
                    $row->created_at = Carbon::parse($row->created_at, 'UTC')->toISOString();
                    $row->read_at = $row->read_at === null ? null : Carbon::parse($row->read_at, 'UTC')->toISOString();
                    unset($row->ticket_id, $row->event_key);

                    return $row;
                });

                return response()->json(['data' => $rows, 'has_more' => $page->hasMorePages()] + $extra);
            }
        }
        $work = $tickets->scope($request)->whereIn('ticket.id', $rows->pluck('ticket_id'))
            ->join('departments', 'departments.id', '=', 'ticket.department_id')
            ->join('cases', 'cases.id', '=', 'ticket.case_id')
            ->leftJoin('users as assignee', 'assignee.id', '=', 'ticket.assignee_id')
            ->get(['ticket.id', 'ticket.reference', 'ticket.title', 'ticket.status', 'ticket.created_at', 'ticket.routing_decision',
                'ticket.case_id', 'cases.feedback_id', 'departments.name as department', 'assignee.name as assignee'])->keyBy('id');
        $visibleCases = $cases->scope($request)->whereIn('cases.id', $work->pluck('case_id'))
            ->join('users as owner', 'owner.id', '=', 'cases.owner_id')
            ->get(['cases.id', 'cases.reference', 'cases.title', 'cases.status', 'owner.name as owner'])->keyBy('id');
        $visibleFeedback = $inbox->records($request)->whereIn('id', $work->pluck('feedback_id')->filter())
            ->get(['id', 'reference', 'status'])->keyBy('id');
        $escalations = $rows->whereIn('template', ['sla_breached', 'sla_reminder'])
            ->map(fn (object $row) => (int) substr($row->event_key, 4));
        $events = DB::table('ticket_sla_events as event')->join('ticket_sla_timers as timer', 'timer.id', '=', 'event.timer_id')
            ->whereIn('event.id', $escalations)->get(['event.id', 'event.level', 'timer.milestone', 'timer.ticket_id'])->keyBy('id');
        $rows->transform(function (object $row) use ($work, $visibleCases, $visibleFeedback, $events): object {
            $ticket = $work->get($row->ticket_id);
            $case = $ticket ? $visibleCases->get($ticket->case_id) : null;
            $feedback = $ticket ? $visibleFeedback->get($ticket->feedback_id) : null;
            $row->ticket_reference = $ticket?->reference;
            $row->ticket = $ticket ? [
                'title' => $ticket->title, 'status' => $ticket->status, 'department' => $ticket->department,
                'assignee' => $ticket->assignee, 'created_at' => Carbon::parse($ticket->created_at, 'UTC')->toISOString(),
                'pending_with' => match (true) {
                    $ticket->status === 'resolved' => null,
                    $ticket->routing_decision === 'rejected' => $case?->owner ?? 'Case owner',
                    $ticket->status === 'pending_verification' => 'Authorised verifier · '.$ticket->department,
                    default => $ticket->assignee ?? $ticket->department.' assignment queue',
                },
            ] : null;
            $row->case = $case ? [
                'reference' => $case->reference, 'title' => $case->title, 'status' => $case->status, 'owner' => $case->owner,
            ] : null;
            $row->feedback = $feedback ? ['reference' => $feedback->reference, 'status' => $feedback->status] : null;
            $row->created_at = Carbon::parse($row->created_at, 'UTC')->toISOString();
            $row->read_at = $row->read_at === null ? null : Carbon::parse($row->read_at, 'UTC')->toISOString();
            $event = in_array($row->template, ['sla_breached', 'sla_reminder'], true)
                ? $events->get((int) substr($row->event_key, 4))
                : null;
            $row->sla = $event && (int) $event->ticket_id === (int) $row->ticket_id ? ['milestone' => $event->milestone, 'level' => (int) $event->level] : null;
            unset($row->ticket_id, $row->event_key);

            return $row;
        });

        return response()->json(['data' => $rows, 'has_more' => $page->hasMorePages()] + $extra);
    }

    public function read(Request $request, int $notice, StaffAccess $access, TicketController $tickets): JsonResponse
    {
        abort_unless($access->verified($request->user()), 403);
        $query = $this->visible($request, $tickets, $access)->where('id', $notice);
        $query->firstOrFail(['id']);
        $query->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['message' => 'Notice read.']);
    }

    private function visible(Request $request, TicketController $tickets, StaffAccess $access): Builder
    {
        $visibleTickets = $tickets->scope($request)->select('ticket.id');

        return DB::table('workflow_notices')->where('user_id', $request->user()->id)
            ->where(function (Builder $query) use ($request, $access, $visibleTickets): void {
                $query->whereNull('ticket_id')->orWhereIn('ticket_id', $visibleTickets);
                if ($access->allows($request->user(), 'sla.escalation.4')) {
                    $query->orWhere($this->notices->executiveEscalation());
                }
            });
    }
}
