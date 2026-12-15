<?php

namespace App\Modules\Workflow;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class TicketWorkflow
{
    public function __construct(private BusinessCalendar $calendar, private WorkflowNotices $notices) {}

    public function policy(object $ticket): object
    {
        $pinned = $this->pinnedPolicy($ticket->id);
        if ($pinned !== null) {
            return $pinned;
        }

        foreach ([$ticket->department_id.':'.$ticket->priority, $ticket->department_id.':*', '*:'.$ticket->priority, '*:*'] as $scope) {
            $row = DB::table('workflow_versions')->where('scope_key', $scope)->orderByDesc('version')->first();
            if ($row !== null) {
                return $row;
            }
        }

        abort(503, 'No workflow has been published.');
    }

    private function pinnedPolicy(int $ticketId): ?object
    {
        return DB::table('workflow_versions as policy')
            ->join('ticket_workflows as flow', 'flow.workflow_version_id', '=', 'policy.id')
            ->where('flow.ticket_id', $ticketId)->first(['policy.*']);
    }

    public function definition(object $policy): array
    {
        return json_decode($policy->definition, true, flags: JSON_THROW_ON_ERROR);
    }

    public function statusPath(object $policy): array
    {
        $edges = array_keys($this->definition($policy)['transitions']);
        $reachable = ['open' => true];
        $pending = ['open'];
        while ($pending !== []) {
            $status = array_shift($pending);
            foreach ($edges as $edge) {
                [$from, $to] = explode(':', $edge);
                if ($from === $status && ! isset($reachable[$to])) {
                    $reachable[$to] = true;
                    $pending[] = $to;
                }
            }
        }

        return array_values(array_intersect(config('casework.ticket_statuses'), array_keys($reachable)));
    }

    public function attach(object $ticket): object
    {
        $pinned = $this->pinnedPolicy($ticket->id);
        if ($pinned !== null) {
            return $pinned;
        }
        $policy = $this->policy($ticket);
        $branch = DB::table('branches')->where('id', $ticket->branch_id)->firstOrFail();
        $departmentHours = DB::table('departments')->where('id', $ticket->department_id)->value('hours');
        $inserted = DB::table('ticket_workflows')->insertOrIgnore([
            'ticket_id' => $ticket->id, 'workflow_version_id' => $policy->id,
            'calendar' => json_encode([
                'timezone' => $branch->timezone,
                'hours' => json_decode($departmentHours ?? $branch->hours ?? '[]', true, flags: JSON_THROW_ON_ERROR),
                'holidays' => json_decode($branch->holidays ?? '[]', true, flags: JSON_THROW_ON_ERROR),
            ], JSON_THROW_ON_ERROR),
        ]);
        if ($inserted && $ticket->status !== 'resolved') {
            $this->openCycle($ticket);
            if ($ticket->status !== 'open') {
                $this->complete($ticket->id, 'acknowledgement');
            }
            if (in_array($ticket->status, ['action_in_progress', 'pending_verification'], true)) {
                $this->complete($ticket->id, 'investigation');
            }
            if ($ticket->status === 'pending_verification') {
                $this->complete($ticket->id, 'corrective_action');
            }
        }

        return $policy;
    }

    public function onTransition(object $ticket, string $target, int $actor, array $evidence): void
    {
        if ($ticket->status === 'resolved' && $target === 'in_progress') {
            DB::table('ticket_sla_timers')->where('ticket_id', $ticket->id)->whereIn('state', ['waiting', 'running', 'paused'])
                ->update(['state' => 'stopped', 'next_escalation_at' => null]);
            DB::table('ticket_workflows')->where('ticket_id', $ticket->id)->increment('cycle');
            $this->openCycle($ticket);
        }
        if (in_array($target, ['acknowledged', 'in_progress'], true)) {
            $this->complete($ticket->id, 'acknowledgement');
        }
        if (in_array($target, ['action_in_progress', 'pending_verification'], true)) {
            $this->complete($ticket->id, 'investigation');
        }
        if ($target === 'pending_verification') {
            $this->complete($ticket->id, 'corrective_action');
            $id = DB::table('ticket_verification_requests')->insertGetId([
                'ticket_id' => $ticket->id, 'requested_by' => $actor, 'created_at' => now(),
            ]);
            DB::table('verification_evidence')->insert(array_map(
                fn (int $attachment): array => ['verification_request_id' => $id, 'attachment_id' => $attachment], $evidence
            ));
            $this->notices->verification($ticket, $id, $actor);
        }
        if ($ticket->status === 'pending_verification') {
            $request = DB::table('ticket_verification_requests')->where('ticket_id', $ticket->id)->where('state', 'pending')->latest('id')->first();
            if ($request !== null) {
                DB::table('ticket_verification_requests')->where('id', $request->id)->update([
                    'state' => $target === 'resolved' ? 'approved' : 'returned',
                    'decided_by' => $actor, 'decided_at' => now(),
                ]);
                $this->notices->verificationDecision($ticket, $request->id, $request->requested_by);
            }
        }
        if ($target === 'resolved') {
            $this->complete($ticket->id, 'internal_resolution');
            $flow = $this->flow($ticket->id);
            $this->timers($ticket->id)->where('milestone', '<>', 'customer_follow_up')->whereIn('state', ['running', 'paused'])
                ->update(['state' => 'stopped', 'next_escalation_at' => null]);
            $this->timers($ticket->id)->where('milestone', 'customer_follow_up')->where('state', 'waiting')
                ->update($this->dates($flow, $this->budget($flow, 'customer_follow_up')));
        }
    }

    public function complete(int $ticketId, string $milestone): bool
    {
        $active = $this->timers($ticketId)->where('milestone', $milestone)->whereIn('state', ['running', 'paused']);
        $timer = (clone $active)->lockForUpdate()->first();
        if ($timer === null) {
            return false;
        }
        if ($timer->state === 'running' && $timer->next_escalation_at !== null && CarbonImmutable::parse($timer->next_escalation_at, 'UTC')->lessThanOrEqualTo(CarbonImmutable::now())) {
            $this->tick($timer->id);
        }

        return (bool) $active->update(['state' => 'completed', 'completed_at' => now(), 'next_escalation_at' => null, 'remaining_seconds' => null]);
    }

    public function pause(object $timer): bool
    {
        $now = CarbonImmutable::now();
        if ($timer->state !== 'running' || CarbonImmutable::parse($timer->due_at, 'UTC')->lessThanOrEqualTo($now)) {
            return false;
        }
        $flow = $this->flow($timer->ticket_id);
        $remaining = $this->calendar->between($now, CarbonImmutable::parse($timer->due_at, 'UTC'), $flow->calendar);

        return (bool) DB::table('ticket_sla_timers')->where('id', $timer->id)->update([
            'state' => 'paused', 'remaining_seconds' => $remaining, 'next_escalation_at' => null,
        ]);
    }

    public function resume(object $timer): bool
    {
        if ($timer->state !== 'paused') {
            return false;
        }

        return (bool) DB::table('ticket_sla_timers')->where('id', $timer->id)->update(
            $this->dates($this->flow($timer->ticket_id), (int) $timer->remaining_seconds)
        );
    }

    public function tick(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $timer = DB::table('ticket_sla_timers')->where('id', $id)->lockForUpdate()->first();
            if ($timer === null || $timer->state !== 'running') {
                return;
            }
            $ticket = DB::table('tickets')->where('id', $timer->ticket_id)->firstOrFail();
            $now = CarbonImmutable::now();
            if ($timer->next_escalation_at !== null && CarbonImmutable::parse($timer->next_escalation_at, 'UTC')->lessThanOrEqualTo($now)) {
                $level = (int) $timer->escalation_level + 1;
                $event = $this->event($id, 'breach', $level, $now);
                $flow = $this->flow($ticket->id);
                $next = $level < 4 ? $this->calendar->add($now, $flow->definition['escalation_minutes'] * 60, $flow->calendar) : null;
                DB::table('ticket_sla_timers')->where('id', $id)->update([
                    'escalation_level' => $level, 'next_escalation_at' => $next, 'reminded_at' => $timer->reminded_at ?? $now,
                ]);
                $this->notices->escalated($ticket, $event, $level);

                return;
            }
            if ($timer->reminded_at === null && $timer->remind_at !== null && CarbonImmutable::parse($timer->remind_at, 'UTC')->lessThanOrEqualTo($now)) {
                $event = $this->event($id, 'reminder', 0, $now);
                DB::table('ticket_sla_timers')->where('id', $id)->update(['reminded_at' => $now]);
                $this->notices->reminder($ticket, $event);
            }
        });
    }

    private function event(int $timer, string $kind, int $level, CarbonImmutable $time): int
    {
        return DB::table('ticket_sla_events')->insertGetId(['timer_id' => $timer, 'kind' => $kind, 'level' => $level, 'created_at' => $time]);
    }

    private function openCycle(object $ticket): void
    {
        $flow = $this->flow($ticket->id);
        foreach (array_keys(config('workflow.milestones')) as $milestone) {
            DB::table('ticket_sla_timers')->insert([
                'ticket_id' => $ticket->id, 'cycle' => $flow->cycle, 'milestone' => $milestone,
                ...($milestone === 'customer_follow_up' ? ['state' => 'waiting'] : $this->dates($flow, $this->budget($flow, $milestone))),
            ]);
        }
    }

    private function timers(int $ticketId): Builder
    {
        return DB::table('ticket_sla_timers')->where('ticket_id', $ticketId)
            ->where('cycle', DB::table('ticket_workflows')->where('ticket_id', $ticketId)->select('cycle'));
    }

    private function flow(int $ticketId): object
    {
        $flow = DB::table('ticket_workflows as flow')->join('workflow_versions as policy', 'policy.id', '=', 'flow.workflow_version_id')
            ->where('flow.ticket_id', $ticketId)->firstOrFail(['flow.cycle', 'flow.calendar', 'policy.definition']);
        $flow->calendar = json_decode($flow->calendar, true, flags: JSON_THROW_ON_ERROR);
        $flow->definition = json_decode($flow->definition, true, flags: JSON_THROW_ON_ERROR);

        return $flow;
    }

    private function budget(object $flow, string $milestone): int
    {
        return $flow->definition['sla_minutes'][$milestone] * 60;
    }

    private function dates(object $flow, int $seconds): array
    {
        $now = CarbonImmutable::now();
        $due = $this->calendar->add($now, $seconds, $flow->calendar);
        $remind = max(0, $seconds - $flow->definition['reminder_minutes'] * 60);

        return [
            'state' => 'running', 'remaining_seconds' => null, 'due_at' => $due,
            'remind_at' => $this->calendar->add($now, $remind, $flow->calendar), 'next_escalation_at' => $due,
        ];
    }
}
