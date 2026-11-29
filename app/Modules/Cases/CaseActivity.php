<?php

namespace App\Modules\Cases;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class CaseActivity
{
    public function record(int $case, ?int $ticket, int $actor, string $action, array $detail = []): void
    {
        DB::table('case_activities')->insert([
            'case_id' => $case,
            'ticket_id' => $ticket,
            'actor_id' => $actor,
            'action' => $action,
            'detail' => $detail === [] ? null : Crypt::encryptString(json_encode($detail, JSON_THROW_ON_ERROR)),
            'occurred_at' => now(),
        ]);
    }

    public function timeline(int $case, ?int $ticket): array
    {
        return DB::table('case_activities as activity')->join('users', 'users.id', '=', 'activity.actor_id')
            ->where('activity.case_id', $case)->where('activity.ticket_id', $ticket)
            ->orderByDesc('activity.id')->limit(50)->get(['activity.id', 'activity.action', 'activity.detail', 'activity.occurred_at', 'users.name'])
            ->map(fn (object $row): array => [
                'id' => $row->id, 'action' => $row->action,
                'detail' => $row->detail === null ? [] : json_decode(Crypt::decryptString($row->detail), true, flags: JSON_THROW_ON_ERROR),
                'occurred_at' => Carbon::parse($row->occurred_at, 'UTC')->toISOString(),
                'actor' => $row->name,
            ])->all();
    }
}
