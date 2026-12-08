<?php

namespace App\Modules\Cases;

use App\Modules\Access\StaffAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class RoutedFeedback
{
    public function __construct(private StaffAccess $access, private CaseActivity $activity) {}

    public function context(Request $request, ?int $feedback): ?array
    {
        if ($feedback === null) {
            return null;
        }

        $row = $this->access->scope($request->user(), DB::table('feedback'), 'branch_id', 'department_id', 'feedback.view')
            ->where('id', $feedback)->where('expires_at', '>', now())
            ->whereIn('source', config('feedback_ai.sources'))->first(['reference', 'rating', 'message']);

        return $row === null ? null : [
            'reference' => $row->reference,
            'rating' => $row->rating === null ? null : (int) $row->rating,
            'message' => Crypt::decryptString($row->message),
        ];
    }

    public function decide(object $record, int $actor, string $decision, bool $ticket): void
    {
        if ($record->routing_decision === $decision) {
            return;
        }
        DB::table($ticket ? 'tickets' : 'cases')->where('id', $record->id)
            ->update(['routing_decision' => $decision, 'updated_at' => now()]);
        $this->activity->record($ticket ? $record->case_id : $record->id, $ticket ? $record->id : null,
            $actor, 'routing_'.$decision);
        if ($ticket && $decision === 'rejected') {
            $this->activity->record($record->case_id, null, $actor, 'ticket_routing_rejected', ['ticket_reference' => $record->reference]);
        }
    }
}
