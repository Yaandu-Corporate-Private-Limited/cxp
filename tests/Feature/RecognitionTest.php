<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Feedback\FeedbackIntake;
use App\Modules\Feedback\FirstPartyFeedbackSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class RecognitionTest extends TestCase
{
    use RefreshDatabase;

    public function test_verified_approval_enqueues_one_internal_notice_and_personal_projection(): void
    {
        [$branch, $department, $suggestion, $feedback] = $this->fixture();
        $nominator = $this->user('department_head', $branch, $department);
        DB::table('staff_grants')->insert([
            'user_id' => $nominator->id, 'role' => 'quality_assurance_manager', 'branch_id' => $branch, 'department_id' => $department,
        ]);
        $recipient = $this->user('department_executive', $branch, $department);
        $quality = $this->user('quality_assurance_manager', $branch, $department);
        $approver = $this->user('branch_manager', $branch);
        $outsider = $this->user('branch_manager', DB::table('branches')->insertGetId(['name' => 'South', 'code' => 'south', 'timezone' => 'UTC']));
        $path = '/api/v1/recognition/'.$suggestion;
        $input = ['recipient_id' => $recipient->id, 'rationale' => 'Synthetic private nomination'];

        $this->signIn($outsider);
        $this->getJson($path)->assertNotFound()->assertJsonMissingPath('data');
        $this->getJson('/api/v1/recognition')->assertOk()->assertJsonCount(0, 'data')->assertJsonCount(0, 'mine');
        $this->postJson($path.'/nomination', $input)->assertNotFound()->assertDontSee('Synthetic private nomination');
        $this->postJson($path.'/decision', ['action' => 'verify', 'note' => 'Synthetic outside note'])
            ->assertNotFound()->assertJsonMissingPath('data');
        $this->signIn($nominator);
        $this->getJson($path)->assertJsonPath('data.case_reference', null);
        $this->postJson($path.'/nomination', [...$input, 'recipient_id' => $outsider->id])->assertUnprocessable();
        $this->postJson($path.'/nomination', $input)->assertCreated();
        $this->postJson($path.'/nomination', $input)->assertConflict();
        $this->assertStringNotContainsString('private nomination', DB::table('recognitions')->value('rationale'));
        $this->postJson($path.'/decision', ['action' => 'verify', 'note' => 'Self review'])->assertForbidden();
        $this->assertDatabaseCount('workflow_notices', 0);

        $this->signIn($approver);
        $this->postJson($path.'/decision', ['action' => 'approve', 'note' => 'Skip verification'])->assertConflict();
        $this->signIn($quality);
        DB::table('feedback')->where('id', $feedback)->update(['department_id' => null]);
        $this->getJson($path)->assertJsonPath('data.source_reference', null);
        $this->postJson($path.'/decision', ['action' => 'verify', 'note' => 'Cannot see source'])->assertForbidden();
        DB::table('feedback')->where('id', $feedback)->update(['department_id' => $department]);
        $this->postJson($path.'/decision', ['action' => 'verify', 'note' => 'Source checked'])->assertOk();
        $this->postJson($path.'/decision', ['action' => 'approve', 'note' => 'Out of authority'])->assertForbidden();
        $this->assertDatabaseCount('workflow_notices', 0);

        $this->signIn($recipient);
        $this->getJson('/api/v1/recognition')->assertJsonCount(0, 'mine')->assertJsonCount(0, 'data');
        $this->getJson($path)->assertNotFound();

        $this->signIn($approver);
        $this->postJson($path.'/decision', ['action' => 'approve', 'note' => 'Approved internally'])->assertOk();
        $this->postJson($path.'/decision', ['action' => 'approve', 'note' => 'Repeated delivery'])->assertConflict();
        $this->assertDatabaseCount('recognition_events', 3);
        $this->assertDatabaseCount('workflow_notices', 1);
        $this->assertDatabaseHas('workflow_notices', ['user_id' => $recipient->id, 'template' => 'recognition_approved', 'ticket_id' => null]);
        $this->assertNotNull(DB::table('workflow_notices')->value('email_claimed_at'));

        $this->signIn($recipient);
        $this->getJson('/api/v1/recognition')->assertJsonCount(1, 'mine')->assertJsonPath('mine.0.topic', 'staff')
            ->assertDontSee('private nomination')->assertDontSee('Source checked');
        $this->getJson('/api/v1/workflow-notices')->assertJsonPath('data.0.template', 'recognition_approved')
            ->assertJsonPath('data.0.ticket_reference', null)->assertDontSee('private nomination');
    }

    public function test_expired_sources_and_deactivated_recipients_prevent_delivery(): void
    {
        [$branch, $department, $suggestion, $feedback] = $this->fixture();
        $nominator = $this->user('department_head', $branch, $department);
        $recipient = $this->user('department_executive', $branch, $department);
        $reviewer = $this->user('branch_manager', $branch);
        $path = '/api/v1/recognition/'.$suggestion;
        $this->signIn($nominator);
        $this->postJson($path.'/nomination', ['recipient_id' => $recipient->id, 'rationale' => 'Synthetic nomination'])->assertCreated();
        $this->signIn($reviewer);
        $this->postJson($path.'/decision', ['action' => 'verify', 'note' => 'Checked'])->assertOk();

        $recipient->forceFill(['active' => false])->save();
        $this->postJson($path.'/decision', ['action' => 'approve', 'note' => 'Inactive'])->assertConflict();
        $recipient->forceFill(['active' => true])->save();
        DB::table('feedback')->where('id', $feedback)->update(['expires_at' => now()->subSecond()]);
        $this->postJson($path.'/decision', ['action' => 'approve', 'note' => 'Expired'])->assertConflict();
        $this->postJson($path.'/decision', ['action' => 'reject', 'note' => 'Source expired'])->assertOk();
        $this->assertDatabaseHas('recognitions', ['recommendation_id' => $suggestion, 'state' => 'rejected']);
        $this->assertDatabaseCount('workflow_notices', 0);
    }

    private function fixture(): array
    {
        $branch = DB::table('branches')->insertGetId(['name' => 'North', 'code' => 'north', 'timezone' => 'UTC']);
        $department = DB::table('departments')->insertGetId(['branch_id' => $branch, 'name' => 'Billing', 'code' => 'billing']);
        $reference = app(FeedbackIntake::class)->store(new FirstPartyFeedbackSource('manual', 'recognition-test'), [
            'branch_id' => $branch, 'department_id' => $department, 'message' => 'Synthetic positive feedback.', 'language' => 'en',
        ], (string) Str::uuid())['reference'];
        $feedback = DB::table('feedback')->where('reference', $reference)->value('id');
        $case = DB::table('cases')->insertGetId([
            'reference' => (string) Str::ulid(), 'branch_id' => $branch, 'owner_id' => User::factory()->create()->id,
            'title' => 'Synthetic recognition case', 'feedback_id' => $feedback,
        ]);
        $suggestion = DB::table('case_recognition_recommendations')->insertGetId([
            'case_id' => $case, 'department_id' => $department, 'topic' => 'staff', 'created_at' => now(),
        ]);

        return [$branch, $department, $suggestion, $feedback];
    }

    private function user(string $role, int $branch, ?int $department = null): User
    {
        $user = User::factory()->create();
        DB::table('staff_grants')->insert(['user_id' => $user->id, 'role' => $role, 'branch_id' => $branch, 'department_id' => $department]);

        return $user;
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
