<?php

namespace Tests\Feature;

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
        $this->artisan('feedback:purge-expired')->assertSuccessful();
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

    private function event(string $event, string $body, int $timestamp, string $secret, ?string $signedBody = null)
    {
        $signature = hash_hmac('sha256', $timestamp."\n".$event."\n".($signedBody ?? $body), $secret);

        return $this->call('POST', '/api/v1/integrations/feedback/events', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_YAANDU_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_YAANDU_EVENT' => $event,
            'HTTP_X_YAANDU_SIGNATURE' => 'sha256='.$signature,
        ], content: $body);
    }
}
