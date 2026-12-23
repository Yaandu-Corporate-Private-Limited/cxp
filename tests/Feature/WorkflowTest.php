<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Workflow\BusinessCalendar;
use App\Modules\Workflow\StaffNoticeChanged;
use App\Modules\Workflow\WorkflowNotices;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_calendar_counts_only_working_time_in_the_branch_time_zone(): void
    {
        $calendar = new BusinessCalendar;
        $hours = array_fill_keys(['mon', 'tue', 'wed', 'thu', 'fri'], ['opens' => '09:00', 'closes' => '17:00']);
        $schedule = ['timezone' => 'Asia/Kolkata', 'hours' => $hours, 'holidays' => ['2026-11-30']];
        $start = CarbonImmutable::parse('2026-11-27 16:30', $schedule['timezone']);
        $due = $calendar->add($start, 5400, $schedule);

        $this->assertSame('2026-12-01T04:30:00+00:00', $due->toIso8601String());
        $this->assertSame(5400, $calendar->between($start, $due, $schedule));
    }

    public function test_publishing_preserves_pinned_versions_and_verification_guards(): void
    {
        [$admin, $branch, $department] = $this->organisation();
        $this->signIn($admin);
        $old = $this->createTicket($branch, $department);
        $base = $this->getJson('/api/v1/workflow-policies')->assertOk()->json('policies');
        $policy = collect($base)->firstWhere('scope_key', '*:*')['definition'];
        $policy['name'] = 'Billing policy';
        $policy['department_id'] = $department;
        $policy['transitions']['open:in_progress']['reason_required'] = true;
        $this->postJson('/api/v1/workflow-policies/validate', $policy)->assertOk()->assertJsonPath('message', 'Workflow draft is valid.');
        $this->assertDatabaseCount('workflow_versions', count($base));
        $this->postJson('/api/v1/workflow-policies', $policy)->assertCreated();
        $policy['name'] = 'Billing policy updated';
        unset($policy['transitions']['in_progress:action_in_progress'], $policy['transitions']['action_in_progress:pending_verification']);
        $this->postJson('/api/v1/workflow-policies', $policy)->assertCreated();
        $deadEnd = $policy;
        unset($deadEnd['transitions']['acknowledged:in_progress']);
        $this->postJson('/api/v1/workflow-policies/validate', $deadEnd)->assertUnprocessable()->assertJsonValidationErrors('transitions');
        $this->postJson('/api/v1/workflow-policies', $deadEnd)->assertUnprocessable();
        $policy['transitions']['pending_verification:resolved']['permission'] = 'work';
        $this->postJson('/api/v1/workflow-policies', $policy)->assertUnprocessable();

        $new = $this->createTicket($branch, $department);
        $this->getJson($old)->assertJsonPath('data.workflow.version', 1)
            ->assertJsonPath('data.workflow.status_path', ['open', 'acknowledged', 'in_progress', 'action_in_progress', 'pending_verification', 'resolved']);
        $this->getJson($new)->assertJsonPath('data.workflow.version', 2)
            ->assertJsonPath('data.workflow.status_path', ['open', 'acknowledged', 'in_progress', 'pending_verification', 'resolved'])
            ->assertJsonFragment(['status' => 'in_progress', 'reason_required' => true]);
        $this->postJson($old.'/transition', ['status' => 'in_progress'])->assertOk();
        $this->postJson($new.'/transition', ['status' => 'in_progress'])->assertUnprocessable();
        $this->postJson($new.'/transition', ['status' => 'in_progress', 'reason' => 'Synthetic triage'])->assertOk();
        $this->signIn(User::factory()->create());
        $this->getJson('/api/v1/workflow-policies')->assertForbidden();
        $this->postJson('/api/v1/workflow-policies/validate', $deadEnd)->assertForbidden();
        $this->getJson($new.'/sla')->assertNotFound();
    }

    public function test_healthcare_and_hospitality_templates_use_configured_workflows_and_sla_timers(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'UTC'));
        $this->signIn(User::factory()->create(['is_administrator' => true]));
        $baseline = collect($this->getJson('/api/v1/workflow-policies')->assertOk()->json('policies'))
            ->firstWhere('scope_key', '*:*')['definition'];
        $cases = [];
        foreach ([
            ['Healthcare', 'outpatient', 15, true], ['Hospitality', 'reception', 45, false],
        ] as [$template, $departmentCode, $minutes, $needsReason]) {
            $branch = DB::table('branches')->insertGetId([
                'name' => $template, 'code' => strtolower($template), 'timezone' => 'UTC',
            ]);
            $this->postJson("/api/v1/branches/$branch/template", ['template' => $template])->assertOk();
            $department = DB::table('departments')->where('branch_id', $branch)->where('code', $departmentCode)->value('id');
            $policy = [...$baseline, 'name' => $template.' service policy', 'department_id' => $department];
            $policy['sla_minutes']['acknowledgement'] = $minutes;
            $policy['transitions']['open:in_progress']['reason_required'] = $needsReason;
            $this->postJson('/api/v1/workflow-policies', $policy)->assertCreated();
            $path = $this->createTicket($branch, $department);
            $timer = collect($this->getJson($path.'/sla')->assertOk()->json('timers'))->firstWhere('milestone', 'acknowledgement');
            $this->assertSame(now()->addMinutes($minutes)->toIso8601String(), CarbonImmutable::parse($timer['due_at'])->toIso8601String());
            $cases[] = ['path' => $path, 'timer' => $timer['id']];
        }

        [$healthcare, $hospitality] = $cases;
        $this->travel(16)->minutes();
        $this->artisan('workflow:tick')->assertSuccessful();
        $this->artisan('workflow:tick')->assertSuccessful();
        $this->assertSame(1, DB::table('ticket_sla_events')->where('timer_id', $healthcare['timer'])->where('kind', 'breach')->count());
        $this->assertSame(0, DB::table('ticket_sla_events')->where('timer_id', $hospitality['timer'])->where('kind', 'breach')->count());
        $this->postJson($healthcare['path'].'/transition', ['status' => 'in_progress'])->assertUnprocessable();
        $this->postJson($healthcare['path'].'/transition', ['status' => 'in_progress', 'reason' => 'Synthetic triage'])->assertOk();
        $this->postJson($hospitality['path'].'/transition', ['status' => 'in_progress'])->assertOk();
    }

    public function test_independent_pause_and_resume_preserve_remaining_time(): void
    {
        [$admin, $branch, $department, $reviewer] = $this->organisation();
        $this->signIn($admin);
        $path = $this->createTicket($branch, $department).'/sla';
        $timer = collect($this->getJson($path)->assertOk()->json('timers'))->firstWhere('milestone', 'first_response');
        $this->postJson($path.'/exceptions', ['timer_id' => $timer['id'], 'action' => 'pause', 'reason' => 'Awaiting information'])->assertCreated();
        $exception = DB::table('ticket_sla_exceptions')->value('id');
        $approval = ['decision' => 'approved', 'reason' => 'Reviewed request'];
        $this->putJson($path.'/exceptions/'.$exception, $approval)->assertForbidden();
        $this->signIn($reviewer);
        $this->putJson($path.'/exceptions/'.$exception, $approval)->assertOk();
        $this->assertDatabaseHas('ticket_sla_timers', ['id' => $timer['id'], 'state' => 'paused']);
        $this->putJson($path.'/exceptions/'.$exception, $approval)->assertConflict();

        $this->travel(30)->minutes();
        $this->signIn($admin);
        $this->postJson($path.'/exceptions', ['timer_id' => $timer['id'], 'action' => 'resume', 'reason' => 'Information arrived'])->assertCreated();
        $exception = DB::table('ticket_sla_exceptions')->max('id');
        $this->signIn($reviewer);
        $this->putJson($path.'/exceptions/'.$exception, $approval)->assertOk();
        $restarted = DB::table('ticket_sla_timers')->find($timer['id']);
        $this->assertSame('running', $restarted->state);
        $this->assertGreaterThan(CarbonImmutable::parse($timer['due_at'])->addMinutes(29), CarbonImmutable::parse($restarted->due_at, 'UTC'));
        $this->postJson($path.'/milestones', ['milestone' => 'first_response', 'reason' => 'Initial reply recorded'])->assertOk();
        $this->assertDatabaseHas('ticket_sla_timers', ['id' => $timer['id'], 'state' => 'completed']);
    }

    public function test_escalations_notices_and_private_channel_are_scoped_and_idempotent(): void
    {
        [$admin, $branch, $department, $reviewer] = $this->organisation();
        $this->signIn($admin);
        $ticket = $this->createTicket($branch, $department);
        $timer = DB::table('ticket_sla_timers')->where('milestone', 'acknowledgement')->value('id');
        DB::table('ticket_sla_timers')->where('id', $timer)->update(['due_at' => now()->subMinute(), 'next_escalation_at' => now()->subMinute()]);
        $this->postJson('/api/v1/tickets/deadline-summary', ['references' => [basename($ticket)]])
            ->assertOk()->assertJsonPath('data.0.reference', basename($ticket))->assertJsonPath('data.0.milestones', 1);
        $this->getJson('/api/v1/tickets?overdue=1&per_page=1')->assertOk()
            ->assertJsonPath('data.0.reference', basename($ticket))
            ->assertJsonMissingPath('data.0.id')->assertJsonPath('has_more', false)
            ->assertJsonPath('data.0.deadline', fn ($due) => is_string($due) && str_ends_with($due, 'Z'));
        $this->artisan('workflow:tick')->assertSuccessful();
        $this->artisan('workflow:tick')->assertSuccessful();
        $this->assertDatabaseCount('ticket_sla_events', 1);
        $this->assertDatabaseCount('workflow_notices', 1);
        $id = DB::table('workflow_notices')->value('id');
        $this->getJson('/api/v1/workflow-notices')->assertJsonCount(0, 'data');
        $this->putJson('/api/v1/workflow-notices/'.$id)->assertNotFound();

        $this->signIn($reviewer);
        $this->getJson('/api/v1/workflow-notices?preview=1&compact=1')->assertOk()
            ->assertJsonPath('unread_ids', [$id])->assertJsonPath('data.0.ticket_reference', basename($ticket))
            ->assertJsonPath('data.0.ticket', null)->assertJsonPath('data.0.sla', null)
            ->assertJsonMissingPath('data.0.ticket_id')->assertJsonMissingPath('data.0.event_key');
        $this->getJson('/api/v1/workflow-notices?preview=1')->assertOk()->assertJsonPath('unread_ids', [$id]);
        $this->getJson('/api/v1/workflow-notices?page=2')->assertJsonCount(0, 'data')->assertJsonPath('has_more', false);
        $this->getJson('/api/v1/workflow-notices')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.ticket_reference', basename($ticket))
            ->assertJsonPath('data.0.ticket.status', 'open')
            ->assertJsonPath('data.0.case', null)
            ->assertJsonStructure(['data' => [['created_at', 'ticket' => ['title', 'department', 'pending_with', 'created_at']]]]);
        $this->putJson('/api/v1/workflow-notices/'.$id)->assertOk();
        $this->assertNotNull(DB::table('workflow_notices')->find($id)->read_at);
        $event = DB::table('ticket_sla_events')->value('id');
        $this->putJson($ticket.'/sla/events/'.$event)->assertOk();
        $this->putJson($ticket.'/sla/events/'.$event)->assertOk();
        $this->assertDatabaseHas('ticket_sla_events', ['id' => $event, 'acknowledged_by' => $reviewer->id]);

        config([
            'mail.default' => 'array',
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'synthetic-key',
            'broadcasting.connections.reverb.secret' => 'synthetic-secret',
            'broadcasting.connections.reverb.app_id' => 'synthetic-id',
        ]);
        // The test selects Reverb after application boot.
        require base_path('routes/channels.php');
        Event::fake([StaffNoticeChanged::class]);
        $this->artisan('workflow:deliver')->assertSuccessful();
        $this->artisan('workflow:deliver')->assertSuccessful();
        Event::assertDispatchedTimes(StaffNoticeChanged::class);
        $this->assertCount(1, app('mailer')->getSymfonyTransport()->messages());
        $this->postJson('/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-staff.notices.'.$reviewer->id])->assertOk();
        $this->postJson('/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-staff.notices.'.$admin->id])->assertForbidden();

        $queued = DB::table('workflow_notices')->insertGetId([
            'user_id' => $reviewer->id, 'ticket_id' => DB::table('tickets')->where('reference', basename($ticket))->value('id'),
            'event_key' => 'synthetic-revocation', 'template' => 'sla_reminder',
            'message' => 'Synthetic queued ticket notice', 'created_at' => now(),
        ]);
        DB::table('staff_grants')->where('user_id', $reviewer->id)->update(['revoked_at' => now()]);
        $this->getJson('/api/v1/workflow-notices')->assertJsonCount(0, 'data');
        $this->putJson('/api/v1/workflow-notices/'.$queued)->assertNotFound();
        $this->artisan('workflow:deliver')->assertSuccessful();
        Event::assertDispatchedTimes(StaffNoticeChanged::class);
        $this->assertCount(1, app('mailer')->getSymfonyTransport()->messages());
        $this->assertDatabaseHas('workflow_notices', ['id' => $queued, 'email_delivered_at' => null]);
        $this->assertSame(['refresh' => true], (new StaffNoticeChanged($reviewer->id))->broadcastWith());

        $executive = User::factory()->create(['email_notifications' => true]);
        DB::table('staff_grants')->insert(['user_id' => $executive->id, 'role' => 'executive_management']);
        $ticketRow = DB::table('tickets')->where('reference', basename($ticket))->first();
        $timer = DB::table('ticket_sla_timers')->where('ticket_id', $ticketRow->id)->value('id');
        $escalation = DB::table('ticket_sla_events')->insertGetId([
            'timer_id' => $timer, 'kind' => 'breach', 'level' => 4, 'created_at' => now(),
        ]);
        app(WorkflowNotices::class)->escalated($ticketRow, $escalation, 4);
        $this->signIn($executive);
        $this->getJson('/api/v1/workflow-notices?preview=1&compact=1')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.ticket_reference', null)->assertJsonMissingPath('data.0.ticket_id');
        $this->getJson('/api/v1/workflow-notices')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.ticket_reference', null)->assertJsonPath('data.0.template', 'sla_breached')
            ->assertJsonPath('data.0.sla.level', 4)
            ->assertJsonPath('data.0.ticket', null)->assertJsonPath('data.0.case', null)->assertJsonPath('data.0.feedback', null);
        $this->artisan('workflow:deliver')->assertSuccessful();
        Event::assertDispatchedTimes(StaffNoticeChanged::class, 2);
        $this->assertCount(2, app('mailer')->getSymfonyTransport()->messages());

    }

    #[DataProvider('accessChanges')]
    public function test_a02_pending_notice_and_broadcast_recheck_access_after_dispatch(string $change): void
    {
        [$admin, $branch, $department, $recipient] = $this->organisation();
        $this->signIn($admin);
        $ticket = basename($this->createTicket($branch, $department));
        $ticketId = DB::table('tickets')->where('reference', $ticket)->value('id');
        $notice = DB::table('workflow_notices')->insertGetId([
            'user_id' => $recipient->id, 'ticket_id' => $ticketId, 'event_key' => 'synthetic-pending',
            'template' => 'sla_reminder', 'message' => 'Synthetic proposed notice', 'created_at' => now(),
        ]);
        config([
            'mail.default' => 'array', 'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'synthetic-key',
            'broadcasting.connections.reverb.secret' => 'synthetic-secret',
            'broadcasting.connections.reverb.app_id' => 'synthetic-id',
        ]);
        require base_path('routes/channels.php');
        Event::fake([StaffNoticeChanged::class]);
        $channel = ['socket_id' => '123.456', 'channel_name' => 'private-staff.notices.'.$recipient->id];
        $this->signIn($recipient);
        $this->postJson('/broadcasting/auth', $channel)->assertOk();

        $grant = DB::table('staff_grants')->where('user_id', $recipient->id);
        match ($change) {
            'revoked' => $grant->update(['revoked_at' => now()]),
            'expired' => $grant->update(['expires_at' => now()->subMinute()]),
            'deactivated' => $recipient->forceFill(['active' => false])->save(),
            'demoted' => $grant->update(['role' => 'response_approver']),
        };

        $this->signIn($recipient->refresh());
        $this->postJson('/broadcasting/auth', $channel)->assertForbidden()->assertDontSee('Synthetic proposed notice');
        $this->artisan('workflow:deliver')->assertSuccessful();
        Event::assertNotDispatched(StaffNoticeChanged::class);
        $this->assertCount(0, app('mailer')->getSymfonyTransport()->messages());
        $this->assertDatabaseHas('workflow_notices', ['id' => $notice, 'email_delivered_at' => null]);
    }

    public static function accessChanges(): array
    {
        return array_map(fn (string $change): array => [$change], ['revoked', 'expired', 'deactivated', 'demoted']);
    }

    private function organisation(): array
    {
        $branch = DB::table('branches')->insertGetId(['name' => 'North', 'code' => 'north', 'timezone' => 'UTC']);
        $department = DB::table('departments')->insertGetId(['branch_id' => $branch, 'name' => 'Billing', 'code' => 'billing']);
        $admin = User::factory()->create(['is_administrator' => true]);
        $reviewer = User::factory()->create(['email_notifications' => true]);
        DB::table('staff_grants')->insert(['user_id' => $reviewer->id, 'role' => 'department_head', 'branch_id' => $branch, 'department_id' => $department]);

        return [$admin, $branch, $department, $reviewer];
    }

    private function createTicket(int $branch, int $department): string
    {
        $case = $this->postJson('/api/v1/cases', [
            'branch_id' => $branch, 'title' => 'Synthetic case', 'priority' => 'normal', 'tickets' => [[
                'title' => 'Synthetic ticket', 'department_id' => $department, 'priority' => 'normal', 'mandatory' => true, 'assignment' => 'automatic',
            ]],
        ])->assertCreated()->json('reference');

        return '/api/v1/tickets/'.$this->getJson('/api/v1/cases/'.$case)->assertOk()->json('data.tickets.0.reference');
    }

    private function signIn(User $user): void
    {
        $user->forceFill(['two_factor_secret' => encrypt('synthetic'), 'two_factor_confirmed_at' => now()])->save();
        config(['sanctum.stateful' => ['localhost']]);
        app('auth')->forgetGuards();
        $this->actingAs($user, 'web')->withHeader('Origin', 'http://localhost')
            ->withSession(['staff.mfa_fingerprint' => $user->mfaFingerprint()]);
    }
}
