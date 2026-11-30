<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Feedback\FeedbackIntake;
use App\Modules\Feedback\FirstPartyFeedbackSource;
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
        $this->putJson($route.'/'.$one['reference'], ['action' => 'revoke'])->assertOk();
        $this->putJson($route.'/'.$one['reference'], ['action' => 'revoke'])->assertOk();
        $this->event($event, $body, $time, $replacement, connection: $one['reference'])->assertNotFound();
        $this->putJson($route.'/'.$one['reference'], ['action' => 'rotate'])->assertConflict();
        $this->event($event, $body, $time, $two['secret'], connection: $two['reference'])->assertOk()->assertExactJson($second);
        $this->assertDatabaseCount('feedback', 2);
        $this->assertDatabaseCount('audit_events', 4);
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
