<?php

namespace App\Modules\Cases;

use App\Modules\Access\StaffAccess;
use App\Modules\Feedback\FeedbackIntake;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FeedbackCaseRouting
{
    public function __construct(
        private StaffAccess $access,
        private CaseActivity $activity,
        private TicketController $tickets,
    ) {}

    // Called in the analysis completion transaction after locking the feedback row.
    public function open(object $feedback, array $result, bool $suggestion): void
    {
        if (! config('feedback_ai.automatic_casework') || ! in_array($feedback->source, ['direct', 'qr', 'widget'], true)) {
            return;
        }

        $lowRating = $feedback->rating !== null && (int) $feedback->rating < 5;
        $complaint = in_array($result['sentiment'], ['negative', 'mixed'], true);
        if (! $lowRating && ! $complaint && ! $suggestion) {
            return;
        }

        $branch = (int) $feedback->branch_id;
        $existing = DB::table('cases')->where('feedback_id', $feedback->id)->lockForUpdate()->first();
        if ($existing !== null && ($existing->status !== 'open'
            || $existing->routing_decision === 'rejected' || ! $this->isAutomatic($existing)
            || DB::table('case_activities')->where('case_id', $existing->id)->where('action', 'ticket_transferred')->exists())) {
            return;
        }

        $owner = $existing?->owner_id
            ?? $this->access->eligibleUsers('case.manage', $branch, includeAdministrator: false)->first()?->id
            ?? $this->access->eligibleUsers('case.manage', $branch)->first()?->id;
        if ($owner === null) {
            return;
        }

        $priority = in_array('critical_safety', $result['flags'], true) || $result['priority'] === 'urgent' ? 'urgent'
            : ($result['priority'] === 'high' ? 'high' : FeedbackIntake::initialPriority($feedback->rating === null ? null : (int) $feedback->rating));
        $title = $complaint ? 'Customer complaint' : ($suggestion ? 'Customer suggestion' : 'Customer rating follow-up');
        $departments = DB::table('departments')->where('branch_id', $branch)->where('active', true)->pluck('name', 'id');
        $targets = collect(in_array('untrusted_instructions', $result['flags'], true) ? [] : $result['aspects'])
            ->filter(fn (array $aspect): bool => $departments->has($aspect['department_id'])
                && ($suggestion || in_array($aspect['sentiment'], ['negative', 'mixed'], true)))
            ->sortByDesc(fn (array $aspect): bool => $aspect['category_id'] !== null)
            ->unique('department_id')
            ->keyBy(fn (array $aspect): int => (int) $aspect['department_id'])->sortKeys();
        if ($targets->isEmpty() && $departments->has($feedback->department_id)) {
            $targets->put($feedback->department_id, ['category_id' => null]);
        }
        if ($targets->count() === 1) {
            $title .= ' · '.$departments[$targets->keys()->first()];
        }

        $case = $existing?->id ?? DB::table('cases')->insertGetId([
            'reference' => (string) Str::ulid(), 'branch_id' => $branch, 'feedback_id' => $feedback->id,
            'owner_id' => $owner, 'priority' => $priority, 'title' => Str::limit($title, 140, ''),
            'routing_decision' => 'routed', 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($existing === null) {
            $this->activity->record($case, null, (int) $owner, 'case_created', [
                'automatic' => true, 'low_rating' => $lowRating, 'complaint' => $complaint, 'suggestion' => $suggestion,
            ]);
        }
        $alreadyRouted = DB::table('tickets')->where('case_id', $case)->pluck('department_id');
        foreach ($targets as $department => $aspect) {
            if ($alreadyRouted->contains($department)) {
                continue;
            }
            $category = DB::table('service_categories')->where('branch_id', $branch)->where('department_id', $department)
                ->where('id', $aspect['category_id'])->first(['id', 'category']);
            $this->tickets->createForCase($case, $branch, (int) $owner, [
                'department_id' => $department, 'category_id' => $category?->id,
                'title' => Str::limit($category?->category ?? ($departments[$department].' follow-up'), 140, ''),
                'priority' => $priority, 'mandatory' => true, 'assignment' => 'automatic', 'routing_decision' => 'routed',
            ]);
        }
    }

    public function isAutomatic(object $case): bool
    {
        if ($case->routing_decision !== null) {
            return true;
        }

        $origin = DB::table('case_activities')->where('case_id', $case->id)->whereNull('ticket_id')
            ->where('action', 'case_created')->orderBy('id')->value('detail');

        return $origin !== null && (json_decode(Crypt::decryptString($origin), true)['automatic'] ?? false) === true;
    }
}
