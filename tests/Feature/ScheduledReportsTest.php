<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Reports\ScheduledReports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ScheduledReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_schedule_states_and_scope_without_delivery(): void
    {
        [$branch, $owner, $reviewer] = $this->fixture('North');
        [, $other] = $this->fixture('South');
        $path = '/api/v1/report-schedules';
        $this->signIn($owner);
        $id = $this->postJson($path, [
            'branch_id' => $branch, 'metric' => 'cases_open', 'frequency' => 'weekly', 'channel' => 'in_app',
        ])->assertCreated()->json('id');
        $this->getJson($path)->assertJsonPath('schedules.0.state', 'pending');
        $this->putJson($path.'/'.$id, ['action' => 'approve'])->assertForbidden();

        $this->signIn($other);
        $this->getJson($path)->assertJsonCount(0, 'schedules');
        $this->putJson($path.'/'.$id, ['action' => 'disable'])->assertNotFound();

        $this->signIn($reviewer);
        $this->putJson($path.'/'.$id, ['action' => 'approve'])->assertOk();
        $this->getJson($path.'?view=pending')->assertJsonCount(0, 'schedules');
        $this->getJson($path.'?view=approved&page=1')->assertJsonPath('has_more', false)->assertJsonPath('schedules.0.id', $id);
        $this->getJson($path.'?view=approved&page=2')->assertJsonCount(0, 'schedules');
        $this->getJson($path)->assertJsonPath('schedules.0.state', 'approved');
        $this->putJson($path.'/'.$id, ['action' => 'disable'])->assertOk();
        $this->assertDatabaseHas('report_schedules', ['id' => $id, 'state' => 'disabled', 'next_at' => null]);
        $this->assertDatabaseCount('scheduled_report_runs', 0);
    }

    public function test_a02_approved_schedule_matches_branch_counts_and_loses_visibility_after_revocation(): void
    {
        $this->travelTo(now('UTC')->startOfDay()->addHours(12));
        [$north, $owner, $approver] = $this->fixture('North');
        [$south, $outsider] = $this->fixture('South');
        foreach ([$north, $north, $south] as $branch) {
            DB::table('cases')->insert([
                'reference' => (string) Str::ulid(), 'branch_id' => $branch, 'owner_id' => $owner->id,
                'title' => 'Synthetic confidential case', 'created_at' => now(),
            ]);
        }
        $this->signIn($owner);
        $input = ['branch_id' => $north, 'metric' => 'cases_open', 'frequency' => 'daily', 'channel' => 'in_app'];
        $this->postJson('/api/v1/report-schedules', [...$input, 'branch_id' => $south])->assertForbidden();
        $this->postJson('/api/v1/report-schedules', [...$input, 'metric' => 'response_review'])->assertUnprocessable();
        $this->postJson('/api/v1/report-schedules', [...$input, 'channel' => 'sms'])->assertUnprocessable();
        $id = $this->postJson('/api/v1/report-schedules', $input)->assertCreated()->json('id');
        $path = '/api/v1/report-schedules/'.$id;
        $this->putJson($path, ['action' => 'approve'])->assertForbidden();
        $this->artisan('reports:scheduled')->assertSuccessful();
        $this->assertDatabaseCount('scheduled_report_runs', 0);
        $this->signIn($outsider);
        $this->getJson('/api/v1/report-schedules')->assertOk()->assertJsonCount(0, 'schedules')->assertJsonCount(0, 'runs');
        $this->putJson($path, ['action' => 'approve'])->assertNotFound()->assertJsonMissingPath('data');

        $this->signIn($approver);
        $this->putJson($path, ['action' => 'approve'])->assertOk();
        $this->putJson($path, ['action' => 'approve'])->assertConflict();
        $this->travel(1)->days();
        config(['product.edition' => 'standard']);
        $this->artisan('reports:scheduled')->assertSuccessful();
        $this->assertDatabaseCount('scheduled_report_runs', 0);
        config(['product.edition' => 'professional']);
        $this->artisan('reports:scheduled')->assertSuccessful();
        $this->artisan('reports:scheduled')->assertSuccessful();
        $this->assertDatabaseCount('scheduled_report_runs', 1);
        $this->assertDatabaseCount('workflow_notices', 1);
        $this->assertDatabaseHas('scheduled_report_runs', ['report_schedule_id' => $id, 'record_count' => 2, 'email_state' => 'none']);
        $this->getJson('/api/v1/report-schedules')->assertJsonCount(0, 'runs');
        $this->signIn($owner);
        $this->getJson('/api/v1/report-schedules')->assertJsonPath('runs.0.record_count', 2)->assertDontSee('confidential case');
        $this->getJson('/api/v1/workflow-notices')->assertJsonPath('data.0.template', 'scheduled_report');

        $this->signIn($approver);
        DB::table('staff_grants')->where('user_id', $approver->id)->update(['revoked_at' => now()]);
        $this->travel(1)->days();
        $this->artisan('reports:scheduled')->assertSuccessful();
        $this->assertDatabaseCount('scheduled_report_runs', 1);
        $this->assertDatabaseHas('report_schedules', ['id' => $id, 'state' => 'disabled']);
        $this->signIn($owner);
        DB::table('staff_grants')->where('user_id', $owner->id)->update(['revoked_at' => now()]);
        $this->getJson('/api/v1/report-schedules')->assertOk()->assertJsonCount(0, 'schedules')->assertJsonCount(0, 'runs');
        $this->putJson($path, ['action' => 'disable'])->assertNotFound();

    }

    public function test_email_is_opt_in_minimal_and_bound_to_the_approved_address(): void
    {
        $this->travelTo(now('UTC')->startOfDay()->addHours(12));
        [$branch, $owner, $approver] = $this->fixture('North');
        $this->signIn($owner);
        $input = ['branch_id' => $branch, 'metric' => 'cases_open', 'frequency' => 'daily', 'channel' => 'email'];
        $this->postJson('/api/v1/report-schedules', $input)->assertUnprocessable();
        config(['reporting.scheduled_email_enabled' => true, 'mail.default' => 'array']);
        $id = $this->postJson('/api/v1/report-schedules', $input)->assertCreated()->json('id');
        $changed = $this->postJson('/api/v1/report-schedules', $input)->assertCreated()->json('id');
        $this->signIn($approver);
        foreach ([$id, $changed] as $schedule) {
            $this->putJson('/api/v1/report-schedules/'.$schedule, ['action' => 'approve'])->assertOk();
        }
        $this->travel(1)->days();
        app(ScheduledReports::class)->generate();
        DB::table('report_schedules')->where('id', $changed)->update(['email_digest' => str_repeat('0', 64)]);
        app(ScheduledReports::class)->deliver();
        app(ScheduledReports::class)->deliver();
        $messages = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $email = $messages->first()->getOriginalMessage();
        $this->assertSame($owner->email, $email->getTo()[0]->getAddress());
        $this->assertStringContainsString('/scheduled-reports', $email->getTextBody());
        $this->assertStringNotContainsString('Open cases', $email->getTextBody());
        $this->assertDatabaseHas('scheduled_report_runs', ['report_schedule_id' => $id, 'email_state' => 'delivered']);
        $this->assertDatabaseHas('scheduled_report_runs', ['report_schedule_id' => $changed, 'email_state' => 'suppressed']);
    }

    private function fixture(string $name): array
    {
        $branch = DB::table('branches')->insertGetId(['name' => $name, 'code' => strtolower($name), 'timezone' => 'UTC']);
        $users = [];
        for ($i = 0; $i < 2; $i++) {
            $user = User::factory()->create(['email_verified_at' => now(), 'email_notifications' => true]);
            DB::table('staff_grants')->insert(['user_id' => $user->id, 'role' => 'branch_manager', 'branch_id' => $branch]);
            $users[] = $user;
        }

        return [$branch, ...$users];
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
