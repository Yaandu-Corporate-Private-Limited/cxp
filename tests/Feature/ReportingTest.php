<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Feedback\FeedbackIntake;
use App\Modules\Feedback\FirstPartyFeedbackSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReportingTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_and_drill_down_reconcile_and_distinguish_ratings_from_coverage(): void
    {
        [$branch, $department, $case, $ticket] = $this->records('North');
        $admin = User::factory()->create(['is_administrator' => true]);
        $this->signIn($admin);
        $this->validation($case, 'unverified_closed', null, $admin->id, 1);
        $this->validation($case, 'confirmed', 5, $admin->id, 2);
        [, , $unverified] = $this->records('South');
        $this->validation($unverified, 'unverified_closed', null, $admin->id, 1);
        [, , $unrated] = $this->records('East');
        $this->validation($unrated, 'rejected', null, $admin->id, 1);
        foreach (['acknowledgement', 'first_response'] as $milestone) {
            DB::table('ticket_sla_timers')->insert([
                'ticket_id' => $ticket, 'cycle' => 1, 'milestone' => $milestone, 'state' => 'running', 'due_at' => now()->subMinute(),
            ]);
        }
        $this->getJson('/api/v1/role-dashboards')->assertOk()->assertJsonPath('decision_count', 2);
        $this->getJson('/api/v1/role-dashboards?branch_id='.$branch)->assertOk()->assertJsonPath('decision_count', 1);
        $metrics = $this->getJson('/api/v1/reports')->assertOk()
            ->assertJsonPath('response_coverage.decided', 2)->assertJsonPath('response_coverage.eligible', 3)
            ->assertJsonPath('response_coverage.percentage', 66.7)
            ->assertJsonPath('satisfaction.rated', 1)->assertJsonPath('satisfaction.average', 5)
            ->json('metrics');
        $previous = $this->getJson('/api/v1/reports/comparison/feedback_received')->assertOk()->json('previous.count');
        $this->getJson('/api/v1/reports?include_previous=1')->assertOk()->assertJsonPath('previous_feedback_count', $previous);
        foreach ($metrics as $metric) {
            $this->getJson('/api/v1/reports/'.$metric['key'])->assertOk()
                ->assertJsonPath('total', $metric['count'])->assertJsonCount($metric['count'], 'data');
        }
        $this->getJson('/api/v1/reports/tickets_overdue?department_id='.$department)->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.destination.path', '/casework');
        $this->getJson('/api/v1/reports/validation_eligible?branch_id='.$branch)->assertJsonPath('total', 1);
        $this->getJson('/api/v1/reports/tickets_open?from=2000-01-01&to=2000-01-02')->assertJsonPath('total', 0);
        $this->getJson('/api/v1/reports?from=2000-01-01')->assertUnprocessable();
    }

    public function test_sentiment_chart_and_quick_queues_share_scoped_drill_downs(): void
    {
        [$north, , $case] = $this->records('North');
        [$south] = $this->records('South');
        $manager = User::factory()->create();
        $this->grant($manager->id, 'branch_manager', $north);
        $this->validation($case, 'pending', null, $manager->id, 1);
        $references = [];
        foreach ([
            [$north, 'positive', 'normal', 'reviewed', false],
            [$north, 'negative', 'urgent', 'new', false],
            [$north, 'unclassified', 'normal', 'new', true],
            [$north, 'mixed', 'urgent', 'dismissed', false],
            [$south, 'positive', 'urgent', 'new', false],
        ] as [$branch, $sentiment, $priority, $status, $hint]) {
            $reference = app(FeedbackIntake::class)->store(new FirstPartyFeedbackSource('manual', 'report-test'), [
                'branch_id' => $branch, 'message' => 'Synthetic reporting feedback', 'language' => 'en',
            ], (string) Str::uuid())['reference'];
            $feedback = DB::table('feedback')->where('reference', $reference);
            $feedback->update(compact('sentiment', 'priority', 'status'));
            if ($hint) {
                DB::table('feedback_analyses')->where('feedback_id', $feedback->value('id'))->update(['critical_hint' => true]);
            }
            $references[] = $reference;
        }

        $this->signIn($manager);
        $report = $this->getJson('/api/v1/reports')->assertOk()->assertJsonPath('sentiment_distribution.total', 4);
        $metrics = collect($report->json('metrics'))->keyBy('key');
        $this->assertSame(1, $metrics['feedback_positive']['count']);
        $this->assertSame(2, $metrics['feedback_critical']['count']);
        $this->assertSame(1, $metrics['validation_pending']['count']);
        $this->getJson('/api/v1/reports/feedback_positive')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.reference', $references[0]);
        $critical = $this->getJson('/api/v1/reports/feedback_critical')->assertOk()->assertJsonPath('total', 2);
        $this->assertEqualsCanonicalizing([$references[1], $references[2]], array_column($critical->json('data'), 'reference'));
        $this->getJson('/api/v1/reports/validation_pending')->assertOk()->assertJsonPath('total', 1);
    }

    public function test_outcome_metrics_use_first_cycle_timers_and_reconcile_with_scoped_records(): void
    {
        $this->travelTo(now('UTC')->startOfDay()->addHours(12));
        [$north, , $northCase, $northTicket] = $this->records('North');
        [$south, , , $southTicket] = $this->records('South');
        $admin = User::factory()->create(['is_administrator' => true]);
        $this->validation($northCase, 'confirmed', 5, $admin->id, 1);
        foreach ([
            [$northTicket, 1, 'acknowledgement', 30, 60],
            [$southTicket, 1, 'acknowledgement', 60, 60],
            [$northTicket, 1, 'internal_resolution', 120, 180],
            [$southTicket, 1, 'internal_resolution', 240, 180],
            [$southTicket, 2, 'internal_resolution', 300, 360],
        ] as [$ticket, $cycle, $milestone, $completed, $due]) {
            DB::table('ticket_sla_timers')->insert([
                'ticket_id' => $ticket, 'cycle' => $cycle, 'milestone' => $milestone, 'state' => 'completed',
                'completed_at' => now()->addMinutes($completed), 'due_at' => now()->addMinutes($due),
            ]);
        }
        app(FeedbackIntake::class)->store(new FirstPartyFeedbackSource('manual', 'rating'), [
            'branch_id' => $north, 'message' => 'Synthetic rated feedback', 'language' => 'en', 'rating' => 4,
        ], (string) Str::uuid());
        $this->signIn($admin);
        $outcomes = collect($this->getJson('/api/v1/reports')->assertOk()->json('outcomes'))->keyBy('metric');
        $this->assertEquals(50, $outcomes['cases_responded']['value']);
        $this->assertEquals(50, $outcomes['tickets_sla_met']['value']);
        $this->assertEquals(100, $outcomes['validation_confirmed']['value']);
        $this->assertEquals(45, $outcomes['tickets_acknowledged']['value']);
        $this->assertEquals(180, $outcomes['tickets_sla_completed']['value']);
        $this->assertEquals(4, $outcomes['feedback_rated']['value']);
        $this->getJson('/api/v1/reports/tickets_sla_met')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/v1/reports/tickets_sla_completed')->assertOk()->assertJsonPath('total', 2);

        $manager = User::factory()->create();
        $this->grant($manager->id, 'branch_manager', $south);
        $this->signIn($manager);
        $scoped = collect($this->getJson('/api/v1/reports')->assertOk()->json('outcomes'))->keyBy('metric');
        $this->assertEquals(0, $scoped['tickets_sla_met']['value']);
        $this->assertEquals(240, $scoped['tickets_sla_completed']['value']);
        $this->assertNull($scoped['feedback_rated']['value']);
    }

    public function test_operational_metrics_respect_scope_and_link_to_source_records(): void
    {
        [$north, $department, $case, $ticket] = $this->records('North');
        [$south] = $this->records('South');
        $manager = User::factory()->create();
        $this->grant($manager->id, 'branch_manager', $north);
        $category = DB::table('service_categories')->insertGetId([
            'branch_id' => $north, 'department_id' => $department, 'service' => 'Accounts', 'category' => 'Billing delay',
        ]);
        foreach ([$north, $north, $south] as $branch) {
            $result = app(FeedbackIntake::class)->store(new FirstPartyFeedbackSource('manual', 'operations-report'), [
                'branch_id' => $branch, 'message' => 'Synthetic billing delay', 'language' => 'en',
                'service_category_id' => $branch === $north ? $category : null,
            ], (string) Str::uuid());
            DB::table('feedback')->where('reference', $result['reference'])->update(['sentiment' => 'negative']);
        }
        $visible = DB::table('feedback_analyses')->whereIn('feedback_id', DB::table('feedback')->where('branch_id', $north)->select('id'));
        $visible->update([
            'state' => 'reviewed', 'review' => Crypt::encryptString(json_encode([
                'decision' => 'accepted',
                'aspects' => [
                    ['topic' => 'billing', 'sentiment' => 'negative'],
                    ['topic' => 'billing', 'sentiment' => 'negative'],
                    ['topic' => 'staff', 'sentiment' => 'positive'],
                ],
            ], JSON_THROW_ON_ERROR)),
        ]);
        $this->artisan('reports:backfill-reviewed-aspects')->assertSuccessful();
        $this->artisan('reports:backfill-reviewed-aspects')->assertSuccessful();
        $this->assertDatabaseCount('feedback_reviewed_aspects', 4);
        $this->validation($case, 'rejected', null, $manager->id, 1);
        $timer = DB::table('ticket_sla_timers')->insertGetId([
            'ticket_id' => $ticket, 'cycle' => 1, 'milestone' => 'acknowledgement', 'state' => 'running',
        ]);
        DB::table('ticket_sla_events')->insert([
            'timer_id' => $timer, 'kind' => 'breach', 'level' => 1, 'created_at' => now(),
        ]);
        $plan = DB::table('improvement_plans')->insertGetId([
            'reference' => (string) Str::ulid(), 'branch_id' => $north, 'department_id' => $department,
            'category_id' => $category, 'created_by' => $manager->id, 'title' => 'Synthetic plan',
            'root_cause' => 'Synthetic cause', 'window_days' => 14, 'created_at' => now(),
        ]);
        DB::table('improvement_actions')->insert([
            'improvement_plan_id' => $plan, 'kind' => 'corrective', 'created_by' => $manager->id, 'description' => 'Synthetic action',
        ]);
        $suggestion = DB::table('case_recognition_recommendations')->insertGetId([
            'case_id' => $case, 'department_id' => $department, 'topic' => 'staff', 'created_at' => now(),
        ]);
        $award = DB::table('recognitions')->insertGetId([
            'recommendation_id' => $suggestion, 'recipient_id' => $manager->id, 'submitted_by' => $manager->id,
            'state' => 'approved', 'rationale' => Crypt::encryptString('Synthetic reason'), 'created_at' => now(),
        ]);
        DB::table('recognition_events')->insert([
            'recognition_id' => $award, 'actor_id' => $manager->id, 'action' => 'approved', 'created_at' => now(),
        ]);

        $this->signIn($manager);
        $metrics = collect($this->getJson('/api/v1/reports')->assertOk()->json('metrics'))->keyBy('key');
        foreach ([
            'recurring_complaints' => [2, '/feedback-inbox'], 'actionable_grievances' => [2, '/feedback-inbox'],
            'cases_reopened' => [1, '/casework'], 'tickets_escalated' => [1, '/casework'],
            'corrective_pending' => [1, '/improvement'], 'positive_recognitions' => [1, '/recognition'],
        ] as $metric => [$count, $destination]) {
            $this->assertSame($count, $metrics[$metric]['count']);
            $this->getJson('/api/v1/reports/'.$metric)->assertOk()->assertJsonPath('total', $count)
                ->assertJsonPath('data.0.destination.path', $destination);
        }
        $this->getJson('/api/v1/reports/positive_recognitions')->assertDontSee('Synthetic reason');
        $this->getJson('/api/v1/reports/charts/complaint_categories')->assertOk()
            ->assertJsonPath('entries.0.filters.category_id', $category)->assertJsonPath('entries.0.value', 2);
        $this->getJson('/api/v1/reports/actionable_grievances?category_id='.$category)->assertJsonPath('total', 2);
        $this->getJson('/api/v1/reports/charts/negative_aspects')->assertOk()
            ->assertJsonPath('entries.0.filters.aspect_topic', 'billing')->assertJsonPath('entries.0.value', 2);
        $this->getJson('/api/v1/reports/feedback_negative_aspect?aspect_topic=billing')->assertJsonPath('total', 2);

        $today = now('UTC')->toDateString();
        foreach ([
            'feedback_trend', 'sla_trend', 'resolution_trend', 'satisfaction_trend', 'escalation_trend', 'recurrence_trend',
        ] as $chart) {
            $this->getJson("/api/v1/reports/charts/$chart?from=$today&to=$today")->assertOk()->assertJsonCount(1, 'entries');
        }
        $this->getJson("/api/v1/reports/charts/recurrence_trend?from=$today&to=$today")->assertJsonPath('entries.0.value', 2);
        $this->getJson('/api/v1/reports/charts/branch_performance')->assertOk()
            ->assertJsonCount(1, 'entries')->assertJsonPath('entries.0.filters.branch_id', $north);
        $this->getJson('/api/v1/reports/charts/department_workload')->assertOk()
            ->assertJsonCount(1, 'entries')->assertJsonPath('entries.0.filters.department_id', $department);
        $this->getJson('/api/v1/reports/charts/unknown')->assertNotFound();

    }

    public function test_role_dashboard_presets_respect_branch_and_assigned_ticket_scope(): void
    {
        [$north, $department, , $ticket] = $this->records('North');
        [$south] = $this->records('South');
        $manager = User::factory()->create();
        $this->grant($manager->id, 'branch_manager', $north);
        $this->signIn($manager);
        $route = '/api/v1/role-dashboards';
        $northDashboard = $this->getJson($route)->assertOk()->assertJsonPath('selected', 'branch_manager')
            ->assertJsonCount(1, 'roles')->json('metrics');
        $this->assertSame(1, collect($northDashboard)->firstWhere('key', 'cases_open')['count']);
        $this->getJson($route.'?role=executive_management')->assertNotFound();
        $outside = $this->getJson($route.'?branch_id='.$south)->assertOk()->assertJsonPath('decision_count', null);
        $this->assertSame(0, collect($outside->json('metrics'))->sum('count'));

        $worker = User::factory()->create();
        $this->grant($worker->id, 'department_executive', $north, $department);
        $this->signIn($worker);
        $this->getJson($route)->assertOk()->assertJsonPath('selected', 'department_executive')
            ->assertJsonPath('metrics.0.key', 'tickets_open')->assertJsonPath('metrics.0.count', 0);
        DB::table('tickets')->where('id', $ticket)->update(['assignee_id' => $worker->id]);
        $this->getJson($route)->assertOk()->assertJsonPath('metrics.0.count', 1);

        $this->signIn(User::factory()->create(['is_administrator' => true]));
        $this->getJson($route)->assertOk()->assertJsonCount(6, 'roles')
            ->assertJsonPath('selected', 'executive_management')->assertJsonPath('decision_count', 0);
        $scoped = $this->getJson($route.'?branch_id='.$north)->assertOk()->json('metrics');
        $this->assertSame(1, collect($scoped)->firstWhere('key', 'cases_open')['count']);
        $this->getJson($route.'?branch_id=0')->assertUnprocessable();
        $this->getJson($route.'?role=quality_assurance_manager')->assertOk()->assertJsonPath('metrics.0.key', 'tickets_verification');
    }

    public function test_saved_report_definitions_are_personal_and_preview_uses_live_scope(): void
    {
        [$north, $northDepartment] = $this->records('North');
        [$south] = $this->records('South');
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->grant($owner->id, 'branch_manager', $north);
        $this->grant($owner->id, 'branch_manager', $south);
        $this->grant($other->id, 'branch_manager', $north);
        $endpoint = '/api/v1/report-builder';
        $this->getJson($endpoint)->assertUnauthorized();
        $this->signIn($owner);
        $definition = ['name' => 'Synthetic report', 'days' => 7, 'branch_id' => $south, 'metrics' => ['cases_open', 'tickets_open']];
        $this->postJson($endpoint, [...$definition, 'department_id' => $northDepartment])->assertForbidden();
        $reference = $this->postJson($endpoint, $definition)->assertCreated()->assertJsonPath('data.revision', 1)->json('data.reference');
        $path = $endpoint.'/'.$reference;
        $this->postJson($endpoint.'/preview', $definition)->assertOk()
            ->assertJsonPath('filters.branch_id', $south)->assertJsonPath('metrics.0.count', 1)
            ->assertJsonPath('metrics.1.key', 'tickets_open');
        $this->putJson($path, [...$definition, 'revision' => 1, 'name' => 'Synthetic weekly report'])
            ->assertOk()->assertJsonPath('data.revision', 2);
        $this->putJson($path, [...$definition, 'revision' => 1])->assertConflict();

        $this->signIn($other);
        $this->getJson($endpoint)->assertOk()->assertJsonCount(0, 'data');
        $this->putJson($path, [...$definition, 'revision' => 2])->assertNotFound();
        $this->deleteJson($path)->assertNotFound();

        $this->signIn($owner);
        DB::table('staff_grants')->where('user_id', $owner->id)->where('branch_id', $south)->update(['revoked_at' => now()]);
        $this->postJson($endpoint.'/preview', $definition)->assertForbidden();
        $this->getJson($endpoint)->assertJsonPath('data.0.name', 'Synthetic weekly report');
        $this->deleteJson($path)->assertOk();
        $this->getJson($endpoint)->assertJsonCount(0, 'data');
    }

    public function test_detail_destinations_and_export_follow_separate_live_grants(): void
    {
        [$north, $department, , $northTicket] = $this->records('=North');
        [$south, $southDept, , $southTicket] = $this->records('South');
        $worker = User::factory()->create();
        $this->grant($worker->id, 'branch_manager', $north);
        $this->grant($worker->id, 'department_executive', $south, $southDept);
        DB::table('tickets')->where('id', $southTicket)->update(['assignee_id' => $worker->id]);
        [, , , $hidden] = $this->records('West');

        $this->signIn($worker);
        $this->getJson('/api/v1/reports/tickets_open')->assertJsonPath('total', 2)->assertJsonPath('exportable_count', 1);
        $this->getJson('/api/v1/reports/tickets_open/export?branch_id='.$south)->assertForbidden();
        $csv = $this->get('/api/v1/reports/tickets_open/export')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=North", $csv);
        $this->assertStringContainsString(DB::table('tickets')->find($northTicket)->reference, $csv);
        $this->assertStringNotContainsString(DB::table('tickets')->find($southTicket)->reference, $csv);
        $this->assertStringNotContainsString(DB::table('tickets')->find($hidden)->reference, $csv);
        $this->assertDatabaseHas('audit_events', ['actor_id' => $worker->id, 'action' => 'report.exported', 'resource_id' => 'tickets_open']);

        DB::table('staff_grants')->where('user_id', $worker->id)->where('branch_id', $north)->update(['revoked_at' => now()]);
        $this->getJson('/api/v1/reports/tickets_open')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('exportable_count', 0);
        $this->getJson('/api/v1/reports/tickets_open/export')->assertForbidden();

        $quality = User::factory()->create();
        $this->grant($quality->id, 'quality_assurance_manager', $north, $department);
        $this->signIn($quality);
        $this->getJson('/api/v1/reports/tickets_open')->assertJsonPath('total', 1)->assertJsonPath('exportable_count', 0);
        $this->getJson('/api/v1/reports/tickets_open/export')->assertForbidden();
        $this->getJson('/api/v1/reports/cases_open')->assertJsonPath('total', 0);

        $executive = User::factory()->create();
        $this->grant($executive->id, 'executive_management');
        $this->signIn($executive);
        $this->getJson('/api/v1/reports/tickets_open')->assertJsonPath('total', 3)
            ->assertJsonPath('data.0.destination', null)->assertJsonMissingPath('data.0.title');
        $this->getJson('/api/v1/reports/tickets_open/export')->assertForbidden();
        $this->signIn(User::factory()->create());
        $this->getJson('/api/v1/reports')->assertForbidden();
    }

    public function test_period_comparison_zero_fills_days_and_respects_report_scope(): void
    {
        [$north, $department, , $current] = $this->records('North');
        [, , , $hidden] = $this->records('South');
        $other = DB::table('tickets')->find($current);
        $row = (array) $other;
        unset($row['id']);
        $row['reference'] = (string) Str::ulid();
        $row['created_at'] = '2026-01-02 23:59:59';
        DB::table('tickets')->insert($row);
        DB::table('tickets')->whereIn('id', [$current, $hidden])->update(['created_at' => '2026-01-03 00:00:00']);
        $worker = User::factory()->create();
        $this->grant($worker->id, 'quality_assurance_manager', $north, $department);
        $this->signIn($worker);
        $route = '/api/v1/reports/comparison/tickets_open';
        $this->getJson($route.'?from=2026-01-03&to=2026-01-04')->assertOk()
            ->assertJsonPath('current.count', 1)->assertJsonPath('previous.count', 1)
            ->assertJsonPath('previous.filters.from', '2026-01-01')->assertJsonPath('previous.filters.to', '2026-01-02')
            ->assertJsonPath('current.daily', [['date' => '2026-01-03', 'count' => 1], ['date' => '2026-01-04', 'count' => 0]])
            ->assertJsonPath('difference', 0)->assertJsonPath('change_percent', 0);
        $this->getJson($route.'?from=2026-01-01&to=2026-01-02')->assertOk()->assertJsonPath('change_percent', null);
        $this->getJson($route.'?from=2024-01-01&to=2026-01-01')->assertUnprocessable();
    }

    public function test_a02_branch_manager_cannot_read_or_export_cross_branch_resources(): void
    {
        [$north] = $this->records('North');
        [$south, , $southCase, $southTicket] = $this->records('South restricted');
        $caseRef = DB::table('cases')->where('id', $southCase)->value('reference');
        $ticketRef = DB::table('tickets')->where('id', $southTicket)->value('reference');
        $manager = User::factory()->create();
        $other = User::factory()->create();
        $this->grant($other->id, 'branch_manager', $south);
        $this->signIn($other);
        $definition = ['name' => 'Synthetic restricted report', 'days' => 7, 'branch_id' => $south, 'metrics' => ['tickets_open']];
        $report = $this->postJson('/api/v1/report-builder', $definition)->assertCreated()->json('data.reference');
        $feedback = $this->postJson('/api/v1/public/feedback', [
            'branch_id' => $south, 'message' => 'Synthetic restricted phrase', 'language' => 'en',
            'consent' => true, 'consent_version' => config('feedback.consent_version'),
        ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->json('reference');
        $notice = DB::table('workflow_notices')->insertGetId([
            'user_id' => $manager->id, 'ticket_id' => $southTicket, 'event_key' => 'synthetic-cross-branch',
            'template' => 'sla_reminder', 'message' => 'Synthetic restricted notice', 'created_at' => now(),
        ]);

        $this->grant($manager->id, 'branch_manager', $north);
        $this->signIn($manager);
        foreach (['cases', 'tickets'] as $queue) {
            $this->getJson("/api/v1/$queue?branch_id=$south")->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('has_more', false);
        }
        foreach (["cases/$caseRef", "tickets/$ticketRef", "feedback/$feedback", "feedback/$feedback/attachment/link"] as $path) {
            $this->getJson("/api/v1/$path")->assertNotFound()->assertDontSee($caseRef)->assertDontSee($ticketRef)
                ->assertDontSee('Synthetic restricted')->assertHeaderMissing('Content-Disposition');
        }
        $this->getJson('/api/v1/feedback?q=Synthetic%20restricted%20phrase')->assertOk()
            ->assertJsonCount(0, 'data')->assertDontSee($feedback);
        $this->getJson("/api/v1/reports/tickets_open?branch_id=$south")->assertOk()
            ->assertJsonPath('total', 0)->assertJsonPath('exportable_count', 0)->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/reports/tickets_open/export?branch_id=$south")->assertForbidden()
            ->assertHeaderMissing('Content-Disposition')->assertDontSee('South restricted');
        $this->getJson('/api/v1/workflow-notices')->assertExactJson(['data' => [], 'has_more' => false]);
        $this->putJson("/api/v1/workflow-notices/$notice")->assertNotFound()->assertDontSee('Synthetic restricted notice');
        $this->getJson('/api/v1/report-builder')->assertJsonCount(0, 'data')->assertDontSee($report);
        $this->putJson("/api/v1/report-builder/$report", [...$definition, 'revision' => 1])->assertNotFound();
        $this->deleteJson("/api/v1/report-builder/$report")->assertNotFound();
        $this->postJson('/api/v1/report-builder/preview', $definition)->assertForbidden()->assertDontSee($ticketRef);
    }

    public function test_a02_report_scope_intersects_resource_visibility_and_export_scope(): void
    {
        [$north, $northDepartment] = $this->records('North');
        [$south] = $this->records('South');
        $viewer = User::factory()->create();
        $this->grant($viewer->id, 'department_executive', $north, $northDepartment);
        $key = 'custom_'.strtolower((string) Str::ulid());
        DB::table('custom_staff_roles')->insert([
            'key' => $key, 'name' => 'Synthetic ticket-only viewer', 'scope' => 'branch',
            'permissions' => json_encode(['ticket.view'], JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->grant($viewer->id, $key, $south);
        $this->signIn($viewer);
        $this->getJson("/api/v1/tickets?branch_id=$south")->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/reports/tickets_open?branch_id=$south")->assertJsonPath('total', 0);
    }

    private function records(string $name): array
    {
        $branch = DB::table('branches')->insertGetId(['name' => $name, 'code' => Str::random(12), 'timezone' => 'UTC']);
        $department = DB::table('departments')->insertGetId(['branch_id' => $branch, 'name' => 'Billing', 'code' => 'billing']);
        $owner = User::factory()->create();
        $case = DB::table('cases')->insertGetId([
            'reference' => (string) Str::ulid(), 'branch_id' => $branch, 'owner_id' => $owner->id, 'title' => 'Synthetic case', 'created_at' => now(),
        ]);
        $ticket = DB::table('tickets')->insertGetId([
            'reference' => (string) Str::ulid(), 'case_id' => $case, 'branch_id' => $branch, 'department_id' => $department,
            'title' => 'Synthetic ticket', 'created_at' => now(),
        ]);

        return [$branch, $department, $case, $ticket];
    }

    private function validation(int $case, string $state, ?int $rating, int $actor, int $version): void
    {
        $response = DB::table('case_responses')->insertGetId([
            'case_id' => $case, 'audience' => 'private', 'version' => $version, 'state' => 'published', 'body' => Crypt::encryptString('Synthetic'),
            'authored_by' => $actor, 'published_at' => now(), 'created_at' => now(),
        ]);
        DB::table('customer_validations')->insert([
            'case_id' => $case, 'case_response_id' => $response, 'state' => $state, 'rating' => $rating,
            'follow_up_hours' => 48, 'follow_up_limit' => 2, 'survey_version' => 1,
        ]);
    }

    private function grant(int $user, string $role, ?int $branch = null, ?int $department = null): void
    {
        DB::table('staff_grants')->insert(['user_id' => $user, 'role' => $role, 'branch_id' => $branch, 'department_id' => $department]);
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
