<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Improvement\RecurrenceMeasurement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ImprovementTest extends TestCase
{
    use RefreshDatabase;

    public function test_effectiveness_uses_equal_volume_cohorts_and_an_independent_review(): void
    {
        $this->travelTo(now('UTC')->startOfDay()->addHours(12));
        [$branch, $department, $category, $case, $user] = $this->fixture('North');
        [$otherBranch, , , $otherCase, $other] = $this->fixture('South');
        $reference = $this->ticket($case, $branch, $department, $category, now()->subDays(4));
        $reviewer = User::factory()->create();
        DB::table('staff_grants')->insert([
            'user_id' => $reviewer->id, 'role' => 'quality_assurance_manager', 'branch_id' => $branch, 'department_id' => $department,
        ]);
        $this->signIn($user);
        $input = ['title' => 'Synthetic improvement', 'root_cause' => 'Synthetic missing handoff', 'category_id' => $category, 'window_days' => 7, 'ticket_references' => [$reference]];
        $plan = $this->postJson('/api/v1/improvement-plans', $input)->assertCreated()->json('reference');
        $path = '/api/v1/improvement-plans/'.$plan;
        $this->assertStringNotContainsString('missing handoff', DB::table('improvement_plans')->value('root_cause'));
        $this->getJson($path)->assertOk()->assertJsonPath('data.tickets.0', $reference);
        $this->postJson($path.'/monitor')->assertConflict();
        $revision = ['title' => 'Synthetic improvement', 'root_cause' => 'Updated handoff analysis', 'whys' => ['Unclear handoff', 'Missing owner'], 'window_days' => 7];
        $this->putJson($path, $revision)->assertOk();
        $this->getJson($path)->assertJsonPath('data.root_cause', 'Updated handoff analysis')->assertJsonPath('data.whys.1', 'Missing owner');

        foreach (['corrective', 'preventive'] as $kind) {
            $this->postJson($path.'/actions', ['kind' => $kind, 'description' => 'Synthetic '.$kind.' action'])->assertCreated();
            $action = DB::table('improvement_actions')->max('id');
            $this->putJson($path.'/actions/'.$action, ['note' => 'Completed with supervisor'])->assertOk();
            $this->putJson($path.'/actions/'.$action, ['note' => 'Duplicate'])->assertConflict();
        }
        $this->postJson($path.'/monitor')->assertOk();
        $this->putJson($path, $revision)->assertConflict();
        $this->postJson($path.'/actions', ['kind' => 'corrective', 'description' => 'Late addition'])->assertConflict();
        $this->postJson($path.'/review', ['note' => 'Self review'])->assertForbidden();

        $this->signIn($other);
        $this->getJson('/api/v1/improvement-plans')->assertOk()->assertJsonCount(0, 'data')->assertDontSee($plan);
        $this->getJson($path)->assertNotFound()->assertJsonMissingPath('data');
        $this->putJson($path, $revision)->assertNotFound()->assertDontSee('Updated handoff analysis');
        $this->postJson($path.'/actions', ['kind' => 'corrective', 'description' => 'Synthetic outside action'])->assertNotFound();
        $this->putJson($path.'/actions/'.$action, ['note' => 'Synthetic outside action'])->assertNotFound();
        $this->postJson($path.'/monitor')->assertNotFound();
        $this->postJson($path.'/tickets', ['ticket_reference' => $reference])->assertNotFound();
        $this->postJson($path.'/review', ['note' => 'Wrong site'])->assertNotFound();
        $this->postJson('/api/v1/improvement-plans', $input)->assertNotFound();

        $this->signIn($reviewer);
        $this->postJson($path.'/review', ['note' => 'Premature review'])->assertConflict();
        for ($i = 0; $i < 9; $i++) {
            $this->ticket($case, $branch, $department, $i < 3 ? $category : null, now()->subDays(2));
        }
        $this->ticket($case, $branch, $department, $category, now());
        for ($i = 0; $i < 20; $i++) {
            $this->ticket($case, $branch, $department, $i < 5 ? $category : null, now()->addDays(2));
        }
        $otherDepartment = DB::table('departments')->where('branch_id', $otherBranch)->value('id');
        $this->ticket($otherCase, $otherBranch, $otherDepartment, null, now()->addDays(2));

        $this->travel(9)->days();
        $this->postJson($path.'/review', ['note' => 'Verified comparable cohort'])->assertOk();
        $this->getJson($path)->assertOk()->assertJsonPath('data.state', 'reviewed')
            ->assertJsonPath('data.review.measurement.before.matching', 4)->assertJsonPath('data.review.measurement.before.total', 10)
            ->assertJsonPath('data.review.measurement.after.matching', 5)->assertJsonPath('data.review.measurement.after.total', 20)
            ->assertJsonPath('data.review.measurement.outcome', 'lower_recurrence');
        $this->postJson($path.'/review', ['note' => 'Repeated review'])->assertConflict();
        $this->assertDatabaseCount('improvement_reviews', 1);
    }

    public function test_insufficient_volume_and_ticket_scope(): void
    {
        [$branch, $department, $category, $case, $user] = $this->fixture('North');
        $outsideCohort = $this->ticket($case, $branch, $department, null, now());
        $this->signIn($user);
        $this->postJson('/api/v1/improvement-plans', ['title' => 'Scope', 'root_cause' => 'Synthetic cause', 'category_id' => $category,
            'window_days' => 7, 'ticket_references' => [$outsideCohort]])->assertUnprocessable();
        $result = app(RecurrenceMeasurement::class)->measure((object) [
            'branch_id' => $branch, 'department_id' => $department, 'category_id' => $category,
            'effective_date' => now('UTC')->subDays(8)->toDateString(), 'window_days' => 7,
        ]);
        $this->assertSame('insufficient_volume', $result['outcome']);
        $this->assertNull($result['after']['percentage']);
    }

    private function fixture(string $name): array
    {
        $branch = DB::table('branches')->insertGetId(['name' => $name, 'code' => strtolower($name), 'timezone' => 'UTC']);
        $department = DB::table('departments')->insertGetId(['branch_id' => $branch, 'name' => 'Billing', 'code' => 'billing']);
        $category = DB::table('service_categories')->insertGetId(['branch_id' => $branch, 'department_id' => $department, 'service' => 'Billing', 'category' => 'Delay']);
        $user = User::factory()->create();
        DB::table('staff_grants')->insert(['user_id' => $user->id, 'role' => 'branch_manager', 'branch_id' => $branch]);
        $case = DB::table('cases')->insertGetId(['reference' => (string) Str::ulid(), 'branch_id' => $branch, 'owner_id' => $user->id, 'title' => 'Synthetic case']);

        return [$branch, $department, $category, $case, $user];
    }

    private function ticket(int $case, int $branch, int $department, ?int $category, \DateTimeInterface $created): string
    {
        $reference = (string) Str::ulid();
        DB::table('tickets')->insert([
            'reference' => $reference, 'case_id' => $case, 'branch_id' => $branch, 'department_id' => $department,
            'category_id' => $category, 'title' => 'Synthetic ticket', 'created_at' => $created,
        ]);

        return $reference;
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
