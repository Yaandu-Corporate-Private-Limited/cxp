<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class OrganisationAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_organisation_tree_templates_and_calendar_validation(): void
    {
        $this->signIn(User::factory()->create(['is_administrator' => true]));
        $north = $this->postJson('/api/v1/branches', $this->branch('North'))->assertCreated()->json('data.id');
        $south = $this->postJson('/api/v1/branches', [...$this->branch('South'), 'parent_id' => $north])->assertCreated()->json('data.id');
        $this->putJson('/api/v1/branches/'.$north, [...$this->branch('North'), 'parent_id' => $south])
            ->assertUnprocessable()->assertJsonValidationErrors('parent_id');
        $this->putJson('/api/v1/branches/'.$north, [
            ...$this->branch('North'), 'hours' => ['mon' => ['opens' => '17:00', 'closes' => '09:00']],
        ])->assertUnprocessable()->assertJsonValidationErrors('hours.mon.closes');

        $this->postJson("/api/v1/branches/$north/template", ['template' => 'Healthcare'])->assertOk();
        $count = DB::table('service_categories')->where('branch_id', $north)->count();
        $this->assertGreaterThan(0, $count);
        $this->postJson("/api/v1/branches/$north/template", ['template' => 'Healthcare'])->assertOk();
        $this->assertSame($count, DB::table('service_categories')->where('branch_id', $north)->count());
        $this->postJson("/api/v1/branches/$south/template", ['template' => 'Hospitality'])->assertOk();
        $this->assertDatabaseHas('departments', ['branch_id' => $south, 'code' => 'reception']);

        $parent = DB::table('departments')->where('branch_id', $south)->value('id');
        $this->postJson("/api/v1/branches/$north/departments", [
            'name' => 'Cross scope', 'code' => 'cross', 'parent_id' => $parent, 'active' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('parent_id');
    }

    public function test_additional_templates_preserve_custom_departments_and_stay_in_the_selected_branch(): void
    {
        $this->signIn(User::factory()->create(['is_administrator' => true]));
        $retail = DB::table('branches')->insertGetId($this->bareBranch('Retail'));
        $education = DB::table('branches')->insertGetId($this->bareBranch('Education'));
        $finance = DB::table('branches')->insertGetId($this->bareBranch('Finance'));
        $custom = DB::table('departments')->insertGetId(['branch_id' => $retail, 'code' => 'returns', 'name' => 'Custom returns']);

        $this->getJson('/api/v1/organisation/templates')->assertOk()
            ->assertJsonPath('templates', ['Healthcare', 'Hospitality', 'Retail', 'Education', 'Financial services']);

        foreach ([[$retail, 'Retail'], [$education, 'Education'], [$finance, 'Financial services']] as [$branch, $template]) {
            $this->postJson("/api/v1/branches/$branch/template", ['template' => $template])->assertOk();
            $this->postJson("/api/v1/branches/$branch/template", ['template' => $template])->assertOk();
            $this->assertSame(4, DB::table('departments')->where('branch_id', $branch)->count());
            $this->assertSame(8, DB::table('service_categories')->where('branch_id', $branch)->count());
        }

        $this->assertDatabaseHas('departments', ['id' => $custom, 'name' => 'Custom returns']);
        $this->assertDatabaseHas('service_categories', ['branch_id' => $retail, 'department_id' => $custom, 'category' => 'Refund status']);
        $this->assertDatabaseHas('service_categories', ['branch_id' => $education, 'category' => 'Course scheduling']);
        $this->assertDatabaseHas('service_categories', ['branch_id' => $finance, 'category' => 'Payment disputes']);
        $this->assertDatabaseMissing('service_categories', ['branch_id' => $retail, 'category' => 'Course scheduling']);
        $this->postJson("/api/v1/branches/$retail/template", ['template' => 'Unknown'])
            ->assertUnprocessable()->assertJsonValidationErrors('template');
    }

    public function test_scoped_staff_cannot_view_edit_or_export_other_records(): void
    {
        $staff = User::factory()->create();
        $north = DB::table('branches')->insertGetId($this->bareBranch('North'));
        $south = DB::table('branches')->insertGetId($this->bareBranch('South'));
        $allowed = DB::table('departments')->insertGetId(['branch_id' => $north, 'name' => 'Allowed', 'code' => 'a']);
        $sibling = DB::table('departments')->insertGetId(['branch_id' => $north, 'name' => 'Sibling', 'code' => 'b']);
        $foreign = DB::table('departments')->insertGetId(['branch_id' => $south, 'name' => 'Foreign', 'code' => 'c']);
        $grant = DB::table('staff_grants')->insertGetId([
            'user_id' => $staff->id, 'role' => 'department_head', 'branch_id' => $north, 'department_id' => $allowed,
        ]);
        $this->signIn($staff);
        $this->getJson('/api/v1/organisation/structure')
            ->assertJsonCount(1, 'branches')->assertJsonCount(1, 'departments')
            ->assertJsonPath('departments.0.id', $allowed);
        $this->getJson('/api/v1/departments/'.$allowed)->assertOk();
        $this->getJson('/api/v1/departments/'.$sibling)->assertNotFound();
        $this->getJson('/api/v1/departments/'.$foreign)->assertNotFound();
        $this->getJson('/api/v1/branches/'.$south)->assertNotFound();
        $this->putJson('/api/v1/branches/'.$north, $this->branch('Updated'))->assertForbidden();
        $this->getJson('/api/v1/organisation/structure/export')->assertForbidden();

        DB::table('staff_grants')->where('id', $grant)->update(['role' => 'branch_manager', 'department_id' => null]);
        $this->putJson('/api/v1/branches/'.$north, $this->branch('Updated'))->assertOk();
        $this->putJson('/api/v1/branches/'.$south, $this->branch('Denied'))->assertForbidden();
        $download = $this->get('/api/v1/organisation/structure/export')->assertOk();
        $csv = $download->streamedContent();
        $this->assertStringContainsString('Allowed', $csv);
        $this->assertStringNotContainsString('Foreign', $csv);
        $this->assertStringNotContainsString('South', $csv);
    }

    public function test_invitation_is_single_use_and_deactivation_revokes_sessions(): void
    {
        $admin = User::factory()->create(['is_administrator' => true]);
        $this->signIn($admin);
        $created = $this->postJson('/api/v1/staff/invitations', ['name' => 'Invitee', 'email' => 'Invitee@example.test'])
            ->assertCreated()->json('id');
        $this->assertDatabaseHas('users', ['id' => $created, 'email' => 'invitee@example.test', 'active' => false]);
        $transport = app('mailer')->getSymfonyTransport();
        $email = $transport->messages()->last()->getOriginalMessage();
        $this->assertMatchesRegularExpression('~/accept-invitation#[A-Za-z0-9]{64}~', $email->getTextBody());
        $token = substr($email->getTextBody(), -64);
        $this->assertDatabaseHas('staff_invitations', ['user_id' => $created, 'token_hash' => hash('sha256', $token)]);

        $payload = ['token' => $token, 'password' => 'synthetic-invitee-password', 'password_confirmation' => 'synthetic-invitee-password'];
        $this->postJson('/api/v1/staff/invitations/accept', $payload)->assertOk();
        $this->postJson('/api/v1/staff/invitations/accept', $payload)->assertUnprocessable();
        $this->assertTrue(Hash::check($payload['password'], User::findOrFail($created)->password));
        DB::table('sessions')->insert(['id' => 'synthetic', 'user_id' => $created, 'payload' => '', 'last_activity' => time()]);
        $this->putJson("/api/v1/staff/$created/status", ['active' => false])->assertOk();
        $this->assertDatabaseMissing('sessions', ['user_id' => $created]);
        $this->assertNull(app('auth')->createUserProvider('users')->retrieveById($created));
        $this->putJson("/api/v1/staff/$created/status", ['active' => true])->assertOk();
        $this->assertNotNull(app('auth')->createUserProvider('users')->retrieveById($created));
    }

    public function test_delegation_expires_and_source_revocation_removes_scope(): void
    {
        $admin = User::factory()->create(['is_administrator' => true]);
        $source = User::factory()->create();
        $delegate = User::factory()->create();
        $branch = DB::table('branches')->insertGetId($this->bareBranch('Branch'));
        $this->signIn($admin);
        $this->postJson('/api/v1/staff/'.$source->id.'/grants', ['role' => 'branch_manager', 'branch_id' => $branch])->assertCreated();
        $grant = DB::table('staff_grants')->where('user_id', $source->id)->value('id');
        $this->postJson("/api/v1/staff/grants/$grant/delegations", [
            'user_id' => $delegate->id, 'expires_at' => now()->addDay()->toISOString(),
        ])->assertCreated();
        $this->signIn($delegate);
        $this->getJson('/api/v1/branches/'.$branch)->assertOk();
        $this->travel(2)->days();
        $this->getJson('/api/v1/branches/'.$branch)->assertNotFound();
        $this->travelBack();
        $this->signIn($admin);
        $this->deleteJson("/api/v1/staff/grants/$grant")->assertOk();
        $this->signIn($delegate);
        $this->getJson('/api/v1/branches/'.$branch)->assertNotFound();
    }

    public function test_administrator_defines_and_updates_a_branch_scoped_role(): void
    {
        $admin = User::factory()->create(['is_administrator' => true]);
        $staff = User::factory()->create();
        $north = DB::table('branches')->insertGetId($this->bareBranch('North'));
        $south = DB::table('branches')->insertGetId($this->bareBranch('South'));
        $this->signIn($admin);
        $role = ['name' => 'Reception reviewer', 'scope' => 'branch', 'permissions' => ['structure.view']];
        $key = $this->postJson('/api/v1/staff/roles', $role)->assertCreated()->json('key');
        $this->postJson('/api/v1/staff/roles', [...$role, 'permissions' => ['organisation.manage']])->assertUnprocessable();
        $this->postJson("/api/v1/staff/{$staff->id}/grants", ['role' => $key, 'branch_id' => $north])->assertCreated();
        $this->signIn($staff);
        $this->getJson("/api/v1/branches/$north")->assertOk();
        $this->getJson("/api/v1/branches/$south")->assertNotFound();
        $this->postJson('/api/v1/staff/roles', $role)->assertForbidden();

        $this->signIn($admin);
        $this->putJson("/api/v1/staff/roles/$key", $role)->assertUnprocessable();
        $this->putJson("/api/v1/staff/roles/$key", ['name' => $role['name'], 'permissions' => ['feedback.view']])->assertOk();
        $this->signIn($staff);
        $this->getJson("/api/v1/branches/$north")->assertNotFound();
    }

    public function test_staff_password_change_requires_the_current_password_and_revokes_sessions(): void
    {
        $staff = User::factory()->create(['password' => 'synthetic-old-password']);
        $this->signIn($staff);
        DB::table('sessions')->insert(['id' => 'synthetic-other-session', 'user_id' => $staff->id, 'payload' => '', 'last_activity' => time()]);
        $change = [
            'current_password' => 'synthetic-old-password',
            'password' => 'synthetic-new-password',
            'password_confirmation' => 'synthetic-new-password',
        ];
        $this->putJson('/api/v1/staff/password', [...$change, 'current_password' => 'wrong'])->assertUnprocessable();
        $this->putJson('/api/v1/staff/password', $change)->assertOk();
        $this->assertTrue(Hash::check($change['password'], $staff->fresh()->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'synthetic-other-session']);
        $this->assertGuest('web');
    }

    private function signIn(User $staff): void
    {
        $staff->forceFill(['two_factor_secret' => encrypt('synthetic'), 'two_factor_confirmed_at' => now()])->save();
        config(['sanctum.stateful' => ['localhost']]);
        app('auth')->forgetGuards();
        $this->actingAs($staff, 'web')->withHeader('Origin', 'http://localhost')
            ->withSession(['staff.mfa_fingerprint' => $staff->mfaFingerprint()]);
    }

    private function branch(string $name): array
    {
        return [...$this->bareBranch($name), 'hours' => ['mon' => ['opens' => '09:00', 'closes' => '17:00']], 'holidays' => ['2026-12-25']];
    }

    private function bareBranch(string $name): array
    {
        return ['name' => $name, 'code' => strtolower($name), 'timezone' => 'Asia/Kolkata', 'active' => true];
    }
}
