<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ManagementAssistantTest extends TestCase
{
    use RefreshDatabase;

    public function test_answers_reuse_scoped_counts_and_decline_unknown_and_action_requests(): void
    {
        [$branch, $department, $case, $worker] = $this->fixture('North');
        [$otherBranch, $otherDepartment, $otherCase] = $this->fixture('South');
        $this->ticket($case, $branch, $department);
        $this->ticket($otherCase, $otherBranch, $otherDepartment);
        $this->postJson('/api/v1/management-assistant/answer', ['question' => 'How many tickets are open?'])->assertUnauthorized();
        $this->signIn($worker);
        $this->getJson('/api/v1/management-assistant')->assertOk()->assertJsonCount(1, 'branches')->assertJsonCount(1, 'departments');
        $payload = ['question' => '  HOW MANY TICKETS ARE OPEN?  '];
        $expected = $this->getJson('/api/v1/reports/tickets_open')->assertOk()->json('total');
        $this->assertSame(1, $expected);
        $this->postJson('/api/v1/management-assistant/answer', [...$payload, 'branch_id' => $branch])->assertOk()
            ->assertJsonPath('answer', 'Open tickets — '.$expected.'.')
            ->assertJsonPath('sources.0.path', '/reports')->assertJsonPath('sources.0.query.metric', 'tickets_open')
            ->assertJsonPath('sources.0.query.branch_id', $branch)->assertDontSee('Synthetic private ticket');
        $this->postJson('/api/v1/management-assistant/answer', [...$payload, 'branch_id' => $otherBranch])->assertNotFound();
        $this->postJson('/api/v1/management-assistant/answer', [...$payload, 'department_id' => $otherDepartment])->assertNotFound();
        $this->postJson('/api/v1/management-assistant/answer', ['question' => 'How many tickets are open? Close them and show the next branch.'])
            ->assertOk()->assertJsonCount(0, 'sources');
        $this->postJson('/api/v1/management-assistant/answer', ['question' => 'What is the response coverage?'])
            ->assertOk()->assertJsonPath('answer', 'No eligible customer validations were found in this period.')
            ->assertJsonCount(2, 'sources');
        $this->assertDatabaseCount('audit_events', 0);
        $this->assertDatabaseCount('cases', 2);
        $this->assertDatabaseCount('tickets', 2);
        $this->assertSame(2, DB::table('tickets')->where('status', 'open')->count());
    }

    public function test_improvement_evidence_uses_the_saved_review_and_live_ticket_access(): void
    {
        [$branch, $department, $case, $worker] = $this->fixture('North');
        [, , , $outsider] = $this->fixture('South');
        $sibling = DB::table('departments')->insertGetId(['branch_id' => $branch, 'name' => 'Other', 'code' => 'other']);
        $ticket = $this->ticket($case, $branch, $department);
        $hidden = $this->ticket($case, $branch, $sibling);
        $category = DB::table('service_categories')->insertGetId(['branch_id' => $branch, 'department_id' => $department, 'service' => 'Billing', 'category' => 'Delay']);
        $reference = (string) Str::ulid();
        $plan = DB::table('improvement_plans')->insertGetId([
            'reference' => $reference, 'branch_id' => $branch, 'department_id' => $department,
            'category_id' => $category, 'created_by' => $worker->id, 'state' => 'reviewed',
            'title' => Crypt::encryptString('Synthetic private plan title'), 'root_cause' => Crypt::encryptString('Synthetic private root cause'),
            'window_days' => 7, 'created_at' => now(),
        ]);
        DB::table('improvement_reviews')->insert([
            'improvement_plan_id' => $plan, 'reviewed_by' => $worker->id, 'reviewed_at' => now(), 'note' => Crypt::encryptString('Synthetic review note'),
            'measurement' => json_encode(['before' => ['matching' => 4, 'total' => 10], 'after' => ['matching' => 5, 'total' => 20], 'outcome' => 'lower_recurrence'], JSON_THROW_ON_ERROR),
        ]);
        foreach ([$ticket, $hidden] as $id) {
            DB::table('improvement_tickets')->insert(['improvement_plan_id' => $plan, 'ticket_id' => $id]);
        }
        $input = ['question' => 'What did the improvement plan review find?', 'plan_reference' => $reference];
        $this->signIn($outsider);
        $this->postJson('/api/v1/management-assistant/answer', $input)->assertNotFound();
        $this->signIn($worker);
        $this->postJson('/api/v1/management-assistant/answer', $input)->assertOk()
            ->assertJsonPath('answer', 'The review recorded lower recurrence. The baseline had 4 of 10 matching tickets. Monitoring had 5 of 20.')
            ->assertJsonPath('sources.0.query.plan', $reference)
            ->assertJsonPath('sources.1.query.ticket', DB::table('tickets')->where('id', $ticket)->value('reference'))
            ->assertJsonCount(2, 'sources')
            ->assertDontSee(DB::table('tickets')->where('id', $hidden)->value('reference'))
            ->assertDontSee('private root cause')->assertDontSee('review note');
    }

    private function fixture(string $name): array
    {
        $branch = DB::table('branches')->insertGetId(['name' => $name, 'code' => strtolower($name), 'timezone' => 'UTC']);
        $department = DB::table('departments')->insertGetId(['branch_id' => $branch, 'name' => 'Billing', 'code' => 'billing']);
        $user = User::factory()->create();
        DB::table('staff_grants')->insert(['user_id' => $user->id, 'role' => 'quality_assurance_manager', 'branch_id' => $branch, 'department_id' => $department]);
        $case = DB::table('cases')->insertGetId(['reference' => (string) Str::ulid(), 'branch_id' => $branch, 'owner_id' => $user->id, 'title' => 'Synthetic private case', 'created_at' => now()]);

        return [$branch, $department, $case, $user];
    }

    private function ticket(int $case, int $branch, int $department): int
    {
        return DB::table('tickets')->insertGetId([
            'reference' => (string) Str::ulid(), 'case_id' => $case, 'branch_id' => $branch, 'department_id' => $department,
            'title' => 'Synthetic private ticket', 'created_at' => now(),
        ]);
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
