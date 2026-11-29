<?php

namespace App\Modules\Cases;

use App\Modules\Access\StaffAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TicketAssignment
{
    public function __construct(private StaffAccess $access) {}

    public function automatic(int $branch, int $department): ?int
    {
        // The department row serializes routing decisions across cases in this department.
        DB::table('departments')->where('id', $department)->where('branch_id', $branch)->lockForUpdate()->firstOrFail();
        $rule = DB::table('ticket_assignment_rules')->where('department_id', $department)->first();
        $staff = $this->access->eligibleUsers(['ticket.work', 'ticket.work_assigned'], $branch, $department, false)->pluck('id')->map(fn ($id): int => (int) $id)->all();

        foreach ([$rule?->default_user_id, $rule?->backup_user_id] as $candidate) {
            if ($candidate !== null && $this->canAssign((int) $candidate, $branch, $department)) {
                return (int) $candidate;
            }
        }

        if ($staff === []) {
            return null;
        }

        sort($staff);
        if ($rule?->strategy === 'round_robin') {
            $next = collect($staff)->first(fn (int $id): bool => $id > (int) $rule->last_assignee_id) ?? $staff[0];
            DB::table('ticket_assignment_rules')->where('department_id', $department)->update(['last_assignee_id' => $next]);

            return $next;
        }

        $loads = DB::table('tickets')->where('branch_id', $branch)->where('department_id', $department)
            ->where('status', '<>', 'resolved')->whereIn('assignee_id', $staff)
            ->groupBy('assignee_id')->selectRaw('assignee_id, count(*) as workload')->pluck('workload', 'assignee_id');
        usort($staff, fn (int $a, int $b): int => [(int) ($loads[$a] ?? 0), $a] <=> [(int) ($loads[$b] ?? 0), $b]);

        return $staff[0];
    }

    public function validateAssignee(int $user, int $branch, int $department): void
    {
        if (! $this->canAssign($user, $branch, $department)) {
            throw ValidationException::withMessages(['assignee_id' => 'Select staff authorised to work in this department.']);
        }
    }

    private function canAssign(int $user, int $branch, int $department): bool
    {
        return $this->access->eligibleUsers(['ticket.work', 'ticket.work_assigned'], $branch, $department)->contains(fn (object $member): bool => (int) $member->id === $user);
    }
}
