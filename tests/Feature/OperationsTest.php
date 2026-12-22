<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Feedback\FeedbackIntake;
use App\Modules\Feedback\FirstPartyFeedbackSource;
use App\Modules\Operations\IntegrationDeliveryHistory;
use App\Modules\Operations\OperationReviews;
use App\Modules\Workflow\WorkflowNotices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class OperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_webhook_requires_a_current_signature_and_replays_one_scoped_record(): void
    {
        $branch = DB::table('branches')->insertGetId(['name' => 'Synthetic', 'code' => 'synthetic', 'timezone' => 'UTC']);
        $secret = str_repeat('synthetic-test-', 3);
        $event = strtolower((string) Str::uuid());
        $body = '{"message":"Synthetic webhook request","language":"en"}';
        $current = now()->timestamp;
        $this->event($event, $body, $current, $secret)->assertNotFound();
        config(['operations.feedback_webhook.secret' => $secret, 'operations.feedback_webhook.branch_id' => $branch]);
        $this->event($event, $body, $current - 600, $secret)->assertUnauthorized();
        $this->event($event, $body, $current + 600, $secret)->assertUnauthorized();
        $this->event($event, $body, $current, 'wrong-key')->assertUnauthorized();
        $this->event($event, $body.' ', $current, $secret, $body)->assertUnauthorized();
        $this->event($event, '{"message":"Synthetic payload","language":"en","branch_id":27}', $current, $secret)->assertUnprocessable();
        $accepted = $this->event($event, $body, $current, $secret)->assertCreated()->json();
        $this->event($event, $body, $current, $secret)->assertOk()->assertExactJson($accepted);
        $this->event($event, str_replace('request', 'change', $body), $current, $secret)->assertConflict();
        $this->assertDatabaseCount('feedback', 1);
        $this->assertDatabaseHas('feedback', ['source' => 'webhook', 'branch_id' => $branch, 'reference' => $accepted['reference']]);
        $this->assertStringNotContainsString('Synthetic webhook request', DB::table('feedback')->value('message'));
    }

    public function test_retention_purges_derived_data_and_records_deferred_evidence(): void
    {
        $branch = DB::table('branches')->insertGetId(['name' => 'Synthetic', 'code' => 'synthetic', 'timezone' => 'UTC']);
        $ids = [];
        foreach (['Expired synthetic record', 'Evidence-held synthetic record', 'Retained synthetic record'] as $body) {
            $stored = app(FeedbackIntake::class)->store(new FirstPartyFeedbackSource('manual', 'operations-test'), [
                'branch_id' => $branch, 'message' => $body, 'language' => 'en',
            ], (string) Str::uuid());
            $ids[] = DB::table('feedback')->where('reference', $stored['reference'])->value('id');
        }
        DB::table('feedback')->whereIn('id', array_slice($ids, 0, 2))->update(['expires_at' => now()->subHour()]);
        DB::table('feedback_evidence')->insert(['feedback_id' => $ids[1], 'private_object_key' => 'synthetic-test-object', 'created_at' => now()]);
        $case = DB::table('cases')->insertGetId([
            'reference' => (string) Str::ulid(), 'branch_id' => $branch, 'feedback_id' => $ids[0],
            'owner_id' => User::factory()->create()->id, 'title' => 'Synthetic linked case',
        ]);
        $this->freezeTime();
        $output = json_encode([
            'cutoff' => now()->toISOString(), 'eligible' => 1, 'deferred_evidence' => 1, 'case_links_detached' => 1,
        ], JSON_THROW_ON_ERROR);
        $this->artisan('feedback:retention-preview')->expectsOutput($output)->assertSuccessful();
        $this->assertDatabaseCount('retention_runs', 0);
        $this->assertDatabaseCount('feedback', 3);
        $this->assertDatabaseHas('cases', ['id' => $case, 'feedback_id' => $ids[0]]);
        $this->artisan('feedback:purge-expired')->assertSuccessful();
        $this->assertDatabaseHas('cases', ['id' => $case, 'feedback_id' => null]);
        $this->assertDatabaseMissing('feedback', ['id' => $ids[0]]);
        $this->assertDatabaseMissing('feedback_events', ['feedback_id' => $ids[0]]);
        $this->assertDatabaseMissing('feedback_search_terms', ['feedback_id' => $ids[0]]);
        $this->assertDatabaseMissing('feedback_analyses', ['feedback_id' => $ids[0]]);
        $this->assertDatabaseHas('feedback', ['id' => $ids[1]]);
        $this->assertDatabaseHas('feedback', ['id' => $ids[2]]);
        $this->assertDatabaseHas('retention_runs', ['scope' => 'feedback', 'deleted' => 1, 'deferred' => 1]);
        $this->assertNotNull(DB::table('retention_runs')->value('completed_at'));
        $this->artisan('feedback:purge-expired')->assertSuccessful();
        $this->assertDatabaseHas('retention_runs', ['scope' => 'feedback', 'deleted' => 0, 'deferred' => 1]);
    }

    public function test_public_readiness_omits_diagnostics(): void
    {
        $this->getJson('/health/live')->assertOk()->assertExactJson(['status' => 'ok']);
        $this->getJson('/health/ready')->assertOk()->assertExactJson(['status' => 'ok']);
        $this->artisan('yaandu:health')->expectsOutput('database ok')->expectsOutput('queue ok')->assertSuccessful();
        DB::table('organisation_settings')->where('id', 1)->delete();
        $this->getJson('/health/ready')->assertServiceUnavailable()->assertExactJson(['status' => 'unavailable']);
        $this->artisan('yaandu:health')->expectsOutput('database unavailable')->assertFailed();
    }

    public function test_setup_reads_have_a_separate_administrator_rate_limit(): void
    {
        $this->signIn(User::factory()->create(['is_administrator' => true]));
        for ($request = 0; $request < 30; $request++) {
            $this->getJson('/api/v1/operations/setup')->assertOk();
        }
        $this->getJson('/api/v1/operations/setup')->assertTooManyRequests();
        $this->getJson('/api/v1/notification-templates')->assertOk();
    }

    public function test_operations_require_verified_administration_and_redact_audit_payloads(): void
    {
        $base = '/api/v1/operations/';
        foreach (['status', 'retention', 'audit', 'setup'] as $section) {
            $this->getJson($base.$section)->assertUnauthorized();
        }

        $branch = DB::table('branches')->insertGetId(['name' => 'Synthetic', 'code' => 'synthetic', 'timezone' => 'UTC']);
        $staff = User::factory()->create();
        DB::table('staff_grants')->insert(['user_id' => $staff->id, 'role' => 'branch_manager', 'branch_id' => $branch]);
        $this->signIn($staff);
        foreach (['status', 'retention', 'audit', 'setup'] as $section) {
            $this->getJson($base.$section)->assertForbidden();
        }

        $administrator = User::factory()->create(['is_administrator' => true]);
        $this->signIn($administrator);
        $this->withSession(['staff.mfa_fingerprint' => 'stale']);
        $this->getJson($base.'audit')->assertForbidden();
        $this->withSession(['staff.mfa_fingerprint' => $administrator->mfaFingerprint()]);
        config(['app.version' => 'synthetic-release', 'queue.default' => 'sync']);
        $this->getJson($base.'status')->assertOk()
            ->assertJsonPath('database', true)->assertJsonPath('worker', 'not_configured')
            ->assertJsonPath('release', 'synthetic-release')->assertJsonPath('classification.enabled', true);
        $this->getJson($base.'retention')->assertOk()->assertJsonPath('preview.eligible', 0)->assertJsonCount(0, 'runs');
        DB::table('departments')->insert(['branch_id' => $branch, 'name' => 'Synthetic department', 'code' => 'synthetic']);
        $this->getJson($base.'setup')->assertOk()->assertJsonPath('administrator_verified', true)
            ->assertJsonPath('active_branches', 1)->assertJsonPath('active_departments', 1)->assertJsonPath('active_channels', 0)
            ->assertJsonStructure(['default_workflow' => ['name', 'version']])
            ->assertJsonMissingPath('mail_credentials');
        $this->assertDatabaseCount('retention_runs', 0);

        foreach (range(1, 26) as $number) {
            DB::table('audit_events')->insert([
                'actor_id' => $administrator->id, 'action' => $number === 1 ? 'feedback.contact.viewed' : 'report.exported',
                'resource_id' => 'synthetic-'.$number, 'changed_fields' => '["payload-canary"]', 'occurred_at' => now(),
            ]);
        }
        $before = $this->getJson($base.'audit')->assertOk()->assertJsonCount(25, 'data')
            ->assertJsonPath('data.0.resource_id', 'synthetic-26')->assertDontSee('payload-canary')->json('next_before');
        $this->getJson($base.'audit?before='.$before)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.resource_id', 'synthetic-1')->assertJsonPath('next_before', null);
        $this->getJson($base.'audit?action=feedback.contact.viewed')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.actor_id', $administrator->id)->assertJsonMissingPath('data.0.changed_fields');
        $this->getJson($base.'audit?before=0')->assertUnprocessable()->assertJsonValidationErrors('before');
    }

    public function test_edition_profiles_enforce_server_features_and_allow_known_overrides(): void
    {
        $this->signIn(User::factory()->create(['is_administrator' => true]));
        $paths = ['/management-assistant', '/report-schedules', '/reports/comparison/cases_open', '/integration-connections'];
        config(['product.edition' => 'standard']);
        foreach ($paths as $path) {
            $this->getJson('/api/v1'.$path)->assertNotFound();
        }
        $this->postJson('/api/v1/integrations/feedback/'.Str::ulid().'/events')->assertNotFound();
        $this->getJson('/api/v1/reports')->assertOk();
        $this->getJson('/api/v1/operations/status')->assertOk()->assertJsonPath('edition', 'standard');
        $this->getJson('/api/v1/staff/me')->assertJsonPath('data.features.management_assistant', false);
        $this->artisan('yaandu:sso-link')->assertFailed();

        config(['product.edition' => 'professional']);
        $this->getJson('/api/v1/report-schedules')->assertOk();
        $this->getJson('/api/v1/management-assistant')->assertNotFound();
        config(['product.overrides' => ['management_assistant' => true, 'scheduled_reports' => false, 'unknown' => true]]);
        $this->getJson('/api/v1/management-assistant')->assertOk();
        $this->getJson('/api/v1/report-schedules')->assertNotFound();
        $this->getJson('/api/v1/staff/me')->assertJsonMissingPath('data.features.unknown');

        config(['product.edition' => 'incorrect', 'product.overrides' => []]);
        $this->getJson('/api/v1/staff/me')->assertJsonPath('data.features.report_comparisons', false);
    }

    public function test_notification_template_revisions_are_authorised_audited_and_apply_only_to_new_notices(): void
    {
        $route = '/api/v1/notification-templates';
        $path = $route.'/recognition_approved';
        $this->getJson($route)->assertUnauthorized();
        $staff = User::factory()->create();
        $this->signIn($staff);
        $this->putJson($path, ['operation' => 'save', 'revision' => 0, 'message' => 'Synthetic'])->assertForbidden();

        $admin = User::factory()->create(['is_administrator' => true]);
        $this->signIn($admin);
        $service = app(WorkflowNotices::class);
        $service->recognitionApproved(101, $staff->id);
        $default = config('workflow.templates.recognition_approved');
        $custom = 'புதிய அங்கீகாரம் கிடைத்துள்ளது.';
        $this->getJson($route)->assertOk()->assertJsonFragment(['message' => $default, 'revision' => 0]);
        $this->putJson($route.'/unknown', ['operation' => 'save', 'revision' => 0, 'message' => $custom])->assertNotFound();
        $this->putJson($path, ['operation' => 'save', 'revision' => 0, 'message' => ' '])
            ->assertUnprocessable()->assertJsonValidationErrors('message');
        $this->putJson($path, ['operation' => 'save', 'revision' => 0, 'message' => $custom])
            ->assertOk()->assertJsonPath('data.revision', 1)->assertJsonPath('data.message', $custom);
        $this->putJson($path, ['operation' => 'reset', 'revision' => 0])->assertConflict();
        $this->getJson($route)->assertOk()->assertJsonFragment(['message' => $custom, 'revision' => 1]);
        $service->recognitionApproved(101, $staff->id);
        $service->recognitionApproved(102, $staff->id);
        $this->putJson($path, ['operation' => 'reset', 'revision' => 1])
            ->assertOk()->assertJsonPath('data.revision', 2)->assertJsonPath('data.message', $default);
        $service->recognitionApproved(103, $staff->id);
        $this->assertSame([$default, $custom, $default], DB::table('workflow_notices')->orderBy('id')->pluck('message')->all());
        $this->assertDatabaseCount('notification_template_versions', 2);
        $this->assertDatabaseHas('audit_events', ['action' => 'notification.template.updated', 'actor_id' => $admin->id]);
        $this->assertDatabaseHas('audit_events', ['action' => 'notification.template.reset', 'actor_id' => $admin->id]);
    }

    public function test_connections_keep_branch_scope_and_isolate_replay_across_rotation(): void
    {
        $north = DB::table('branches')->insertGetId(['name' => 'North', 'code' => 'north', 'timezone' => 'UTC']);
        $south = DB::table('branches')->insertGetId(['name' => 'South', 'code' => 'south', 'timezone' => 'UTC']);
        $route = '/api/v1/integration-connections';
        $this->getJson($route)->assertUnauthorized();
        $this->signIn(User::factory()->create());
        $this->postJson($route, ['name' => 'Unavailable', 'branch_id' => $north])->assertForbidden();
        $this->signIn(User::factory()->create(['is_administrator' => true]));
        $one = $this->postJson($route, ['name' => 'Inbound North', 'branch_id' => $north])->assertCreated()->json();
        $two = $this->postJson($route, ['name' => 'Inbound South', 'branch_id' => $south])->assertCreated()->json();
        $this->getJson($route)->assertJsonCount(2, 'data')->assertDontSee($one['secret'])->assertDontSee($two['secret']);
        $this->assertNotSame($one['secret'], DB::table('integration_connections')->where('reference', $one['reference'])->value('secret'));
        $event = strtolower((string) Str::uuid());
        $body = '{"message":"Synthetic scoped feedback","language":"en"}';
        $time = now()->timestamp;
        $first = $this->event($event, $body, $time, $one['secret'], connection: $one['reference'])->assertCreated()->json();
        $this->event($event, $body, $time, $one['secret'], connection: $two['reference'])->assertUnauthorized();
        $second = $this->event($event, $body, $time, $two['secret'], connection: $two['reference'])->assertCreated()->json();
        $this->assertDatabaseHas('feedback', ['reference' => $first['reference'], 'branch_id' => $north]);
        $this->assertDatabaseHas('feedback', ['reference' => $second['reference'], 'branch_id' => $south]);
        $this->assertNotNull(DB::table('integration_connections')->where('reference', $one['reference'])->value('last_received_at'));
        $replacement = $this->putJson($route.'/'.$one['reference'], ['action' => 'rotate'])->assertOk()->json('secret');
        $this->event($event, $body, $time, $one['secret'], connection: $one['reference'])->assertUnauthorized();
        $this->event($event, $body, $time, $replacement, connection: $one['reference'])->assertOk()->assertExactJson($first);
        $this->event($event, '{"message":"Synthetic altered feedback","language":"en"}', $time, $replacement, connection: $one['reference'])
            ->assertConflict();
        $this->event((string) Str::uuid(), '{"message":"x"}', $time, $replacement, connection: $one['reference'])->assertUnprocessable();
        $history = $route.'/'.$one['reference'].'/delivery-history';
        $this->getJson($history)->assertOk()->assertJsonCount(1, 'days')->assertJsonPath('days.0.received', 1)
            ->assertJsonPath('days.0.replayed', 1)->assertJsonPath('days.0.rejected', 1)->assertJsonPath('days.0.conflicts', 1)
            ->assertDontSee($replacement)->assertDontSee('Synthetic altered feedback');

        $this->putJson($route.'/'.$one['reference'], ['action' => 'revoke'])->assertOk();
        $this->putJson($route.'/'.$one['reference'], ['action' => 'revoke'])->assertOk();
        $this->event($event, $body, $time, $replacement, connection: $one['reference'])->assertNotFound();
        $this->putJson($route.'/'.$one['reference'], ['action' => 'rotate'])->assertConflict();
        $this->event($event, $body, $time, $two['secret'], connection: $two['reference'])->assertOk()->assertExactJson($second);
        $this->assertDatabaseCount('feedback', 2);
        $this->assertDatabaseCount('audit_events', 4);
        $this->signIn(User::factory()->create());
        $this->getJson($history)->assertForbidden();
        $this->travel(30)->days();
        app(IntegrationDeliveryHistory::class)->prune();
        $this->assertDatabaseCount('integration_delivery_days', 0);
    }

    public function test_review_versions_independent_approval_and_redacted_export(): void
    {
        $path = '/api/v1/operations/reviews';
        $admin = User::factory()->create(['is_administrator' => true]);
        $this->signIn($admin);
        $input = ['kind' => 'classifier', 'reason' => 'Review threshold', 'value' => 84, 'version' => null];
        $this->postJson($path, $input)->assertCreated();
        $this->postJson($path, $input)->assertConflict();
        $this->assertSame(0.84, OperationReviews::threshold());
        $this->postJson($path, [...$input, 'kind' => 'retention', 'value' => 7])->assertCreated();
        $url = $path.'/'.DB::table('operation_reviews')->max('id');
        $this->putJson($url, ['state' => 'approved'])->assertForbidden();
        $this->signIn(User::factory()->create(['is_administrator' => true]));
        $this->putJson($url, ['state' => 'approved'])->assertOk();
        $this->putJson($url, ['state' => 'rejected'])->assertConflict();
        $this->assertSame(7, (new FirstPartyFeedbackSource('staff', 'synthetic', 90))->retentionDays());
        $csv = $this->postJson('/api/v1/operations/audit/export', ['action' => 'classifier.updated'])->assertOk()->streamedContent();
        $this->assertStringContainsString('classifier.updated', $csv);
        $this->assertStringNotContainsString('Review threshold', $csv);
        $this->assertStringNotContainsString('retention', $csv);
        $this->signIn(User::factory()->create());
        $this->postJson($path, $input)->assertForbidden();
        $this->postJson('/api/v1/operations/audit/export')->assertForbidden();
    }

    private function signIn(User $user): void
    {
        $user->forceFill(['two_factor_secret' => encrypt('synthetic'), 'two_factor_confirmed_at' => now()])->save();
        config(['sanctum.stateful' => ['localhost']]);
        app('auth')->forgetGuards();
        $this->actingAs($user, 'web')->withHeader('Origin', 'http://localhost')
            ->withSession(['staff.mfa_fingerprint' => $user->mfaFingerprint()]);
    }

    private function event(string $event, string $body, int $timestamp, string $secret, ?string $signedBody = null, ?string $connection = null)
    {
        $signature = hash_hmac('sha256', $timestamp."\n".$event."\n".($signedBody ?? $body), $secret);

        return $this->call('POST', '/api/v1/integrations/feedback/'.($connection === null ? '' : $connection.'/').'events', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_YAANDU_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_YAANDU_EVENT' => $event,
            'HTTP_X_YAANDU_SIGNATURE' => 'sha256='.$signature,
        ], content: $body);
    }
}
