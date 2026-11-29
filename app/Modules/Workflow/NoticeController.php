<?php

namespace App\Modules\Workflow;

use App\Modules\Access\StaffAccess;
use App\Modules\Cases\TicketController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class NoticeController
{
    public function index(Request $request, StaffAccess $access, TicketController $tickets): JsonResponse
    {
        abort_unless($access->verified($request->user()), 403);
        $rows = DB::table('workflow_notices')->where('user_id', $request->user()->id)->orderByDesc('id')->limit(50)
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

    public function read(Request $request, int $notice, StaffAccess $access): JsonResponse
    {
        abort_unless($access->verified($request->user()), 403);
        $query = DB::table('workflow_notices')->where('user_id', $request->user()->id)->where('id', $notice);
        $query->firstOrFail(['id']);
        $query->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['message' => 'Notice read.']);
    }
}
