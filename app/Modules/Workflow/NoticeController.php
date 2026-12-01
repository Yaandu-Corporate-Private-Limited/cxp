<?php

namespace App\Modules\Workflow;

use App\Modules\Access\StaffAccess;
use App\Modules\Cases\TicketController;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class NoticeController
{
    public function __construct(private WorkflowNotices $notices) {}

    public function index(Request $request, StaffAccess $access, TicketController $tickets): JsonResponse
    {
        abort_unless($access->verified($request->user()), 403);
        $rows = $this->visible($request, $tickets, $access)->orderByDesc('id')->limit(50)
            ->get(['id', 'ticket_id', 'message', 'template', 'created_at', 'read_at']);
        $references = $tickets->scope($request)->whereIn('ticket.id', $rows->pluck('ticket_id'))
            ->pluck('ticket.reference', 'ticket.id');
        $rows->transform(function (object $row) use ($references): object {
            $row->ticket_reference = $references[$row->ticket_id] ?? null;
            $row->created_at = Carbon::parse($row->created_at, 'UTC')->toISOString();
            $row->read_at = $row->read_at === null ? null : Carbon::parse($row->read_at, 'UTC')->toISOString();
            unset($row->ticket_id);

            return $row;
        });

        return response()->json(['data' => $rows]);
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
