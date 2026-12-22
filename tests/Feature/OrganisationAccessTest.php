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
            ->assertJsonPath('previews.Healthcare', array_values(config('industry_templates.Healthcare')))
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
        $this->getJson('/api/v1/organisation/templates')->assertForbidden();
        $this->putJson('/api/v1/organisation/settings', [])->assertForbidden();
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

    public function test_directory_pages_and_search_are_admin_only(): void
    {
        $path = '/api/v1/staff/directory';
        $this->signIn(User::factory()->create());
        $this->postJson($path, ['page' => 1])->assertForbidden();
        $this->signIn(User::factory()->create(['is_administrator' => true]));
        User::factory()->count(11)->create(['name' => 'Directory Test', 'active' => true]);
        $filters = ['status' => 'Active', 'search' => 'directory test'];
        $this->postJson($path, $filters + ['page' => 1])->assertOk()->assertJsonCount(10, 'data')
            ->assertJsonPath('total', 11)->assertJsonMissingPath('permissions');
        $this->postJson($path, $filters + ['page' => 2])->assertOk()->assertJsonCount(1, 'data');
        $this->postJson($path, ['page' => 1, 'search' => '%'])->assertJsonPath('total', 0);
    }

    public function test_direct_staff_creation_requires_authority_and_valid_role_scope(): void
    {
        $admin = User::factory()->create(['is_administrator' => true]);
        $branch = DB::table('branches')->insertGetId($this->bareBranch('Direct setup'));
        $payload = [
            'name' => 'Synthetic staff', 'email' => 'Direct@example.test',
            'password' => 'synthetic-initial-password', 'password_confirmation' => 'synthetic-initial-password',
            'role' => 'branch_manager',
        ];

        $this->signIn(User::factory()->create());
        $this->postJson('/api/v1/staff', $payload)->assertForbidden();
        $this->signIn($admin);
        $this->postJson('/api/v1/staff', $payload)->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->assertDatabaseMissing('users', ['email' => 'direct@example.test']);
        $payload['branch_id'] = $branch;
        $id = $this->postJson('/api/v1/staff', $payload)->assertCreated()->assertJsonMissingPath('password')->json('id');
        $this->assertDatabaseHas('users', ['id' => $id, 'email' => 'direct@example.test', 'active' => true, 'is_administrator' => false]);
        $this->assertTrue(Hash::check($payload['password'], User::findOrFail($id)->password));
        $this->assertDatabaseHas('staff_grants', ['user_id' => $id, 'role' => 'branch_manager', 'branch_id' => $branch]);
        $this->postJson('/api/v1/staff', $payload)->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_direct_staff_setup_reuses_pending_account_and_invalidates_its_invite(): void
    {
        $this->signIn(User::factory()->create(['is_administrator' => true]));
        $staff = User::factory()->create(['active' => false]);
        $token = str_repeat('x', 64);
        DB::table('staff_invitations')->insert([
            'user_id' => $staff->id, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDay(),
        ]);

        $this->postJson('/api/v1/staff', [
            'name' => $staff->name, 'email' => $staff->email,
            'password' => 'synthetic-initial-password', 'password_confirmation' => 'synthetic-initial-password',
            'role' => 'executive_management',
        ])->assertCreated()->assertJsonPath('id', $staff->id);
        $this->assertTrue($staff->refresh()->active);
        $this->assertDatabaseMissing('staff_invitations', ['user_id' => $staff->id]);
        $this->postJson('/api/v1/staff/invitations/accept', [
            'token' => $token, 'password' => 'synthetic-other-password', 'password_confirmation' => 'synthetic-other-password',
        ])->assertUnprocessable();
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

    public function test_a02_case_permissions_cannot_be_granted_at_department_scope(): void
    {
        $admin = User::factory()->create(['is_administrator' => true]);
        $staff = User::factory()->create();
        $branch = DB::table('branches')->insertGetId($this->bareBranch('Scope proof'));
        $department = DB::table('departments')->insertGetId(['branch_id' => $branch, 'name' => 'Service', 'code' => 'service']);
        $this->signIn($admin);
        $endpoint = "/api/v1/staff/{$staff->id}/grants";
        $scope = ['branch_id' => $branch, 'department_id' => $department];

        foreach (config('staff_roles') as $role => $definition) {
            if (array_intersect(['case.view', 'case.manage'], $definition['permissions']) !== []) {
                $this->postJson($endpoint, [...$scope, 'role' => $role])->assertUnprocessable()->assertJsonValidationErrors('role');
            }
        }

        foreach (['case.view', 'case.manage'] as $permission) {
            $definition = ['name' => 'Synthetic '.$permission, 'permissions' => [$permission]];
            $this->postJson('/api/v1/staff/roles', [...$definition, 'scope' => 'department'])
                ->assertUnprocessable()->assertJsonValidationErrors('permissions.0');
            $role = $this->postJson('/api/v1/staff/roles', [...$definition, 'scope' => 'branch'])->assertCreated()->json('key');
            $this->postJson($endpoint, [...$scope, 'role' => $role])->assertUnprocessable()->assertJsonValidationErrors('role');
        }
        $this->assertDatabaseMissing('staff_grants', ['user_id' => $staff->id]);
    }

    public function test_role_editor_catalogue_and_updates_enforce_each_scope(): void
    {
        $this->signIn(User::factory()->create(['is_administrator' => true]));
        $available = $this->getJson('/api/v1/staff')->assertOk()->json('assignable_permissions');
        $endpoint = '/api/v1/staff/roles';

        foreach (['installation', 'branch', 'department'] as $scope) {
            $this->assertNotContains('organisation.manage', $available[$scope]);
            $this->assertSame($scope !== 'department', in_array('case.view', $available[$scope], true));
            $input = ['name' => 'Example '.$scope, 'permissions' => ['structure.view']];
            $key = $this->postJson($endpoint, [...$input, 'scope' => $scope])->assertCreated()->json('key');
            $this->putJson($endpoint.'/'.$key, [...$input, 'scope' => 'installation'])->assertUnprocessable();
            $this->putJson($endpoint.'/'.$key, [...$input, 'permissions' => ['organisation.manage']])
                ->assertUnprocessable()->assertJsonValidationErrors('permissions.0');
            $response = $this->putJson($endpoint.'/'.$key, [...$input, 'permissions' => ['case.view']]);
            if ($scope === 'department') {
                $response->assertUnprocessable()->assertJsonValidationErrors('permissions.0');
                $this->assertSame(['structure.view'], json_decode(DB::table('custom_staff_roles')->where('key', $key)->value('permissions'), true));
            } else {
                $response->assertOk();
            }
        }

        $this->signIn(User::factory()->create());
        $this->postJson($endpoint, [...$input, 'scope' => 'department'])->assertForbidden();
    }

    public function test_password_only_account_can_save_preferences_but_cannot_revoke_sessions_or_change_password(): void
    {
        $user = User::factory()->create(['is_administrator' => true]);
        $this->actingAs($user, 'web')->withHeader('Origin', 'http://localhost');
        $this->getJson('/api/v1/staff/me')->assertOk()->assertJsonPath('data.verified', false);
        $this->deleteJson('/api/v1/staff/other-sessions')->assertForbidden();
        $this->putJson('/api/v1/staff/password', [])->assertForbidden();
        $this->putJson('/api/v1/staff/preferences', ['preferred_locale' => 'invalid'])->assertUnprocessable();
        $this->putJson('/api/v1/staff/preferences', ['preferred_locale' => 'ta', 'email_notifications' => false])->assertOk();
        $this->getJson('/api/v1/staff/me')->assertJsonPath('data.preferred_locale', 'ta')->assertJsonPath('data.email_notifications', false);
    }

    public function test_bulk_staff_creation_is_atomic_and_enforces_each_role_scope(): void
    {
        $admin = User::factory()->create(['is_administrator' => true]);
        $north = DB::table('branches')->insertGetId($this->bareBranch('Batch North'));
        $south = DB::table('branches')->insertGetId($this->bareBranch('Batch South'));
        $department = DB::table('departments')->insertGetId(['branch_id' => $south, 'name' => 'Service desk', 'code' => 'desk']);
        $batch = [
            ['name' => 'Synthetic manager', 'email' => 'Manager@example.test', 'role' => 'branch_manager', 'branch_id' => $north,
                'password' => ' synthetic-manager-password ', 'password_confirmation' => ' synthetic-manager-password '],
            ['name' => 'Synthetic department head', 'email' => 'department@example.test', 'role' => 'department_head', 'branch_id' => $north,
                'department_id' => $department, 'password' => 'synthetic-department-password', 'password_confirmation' => 'synthetic-department-password'],
        ];
        $this->signIn(User::factory()->create());
        $this->postJson('/api/v1/staff/bulk', ['accounts' => $batch])->assertForbidden();
        $this->signIn($admin);
        $this->postJson('/api/v1/staff/bulk', ['accounts' => $batch])->assertUnprocessable()
            ->assertJsonValidationErrors('accounts.1.department_id');
        $this->assertDatabaseMissing('users', ['email' => 'manager@example.test']);
        $batch[1]['branch_id'] = $south;
        $this->postJson('/api/v1/staff/bulk', ['accounts' => [$batch[0], [...$batch[1], 'email' => 'MANAGER@example.test']]])
            ->assertUnprocessable()->assertJsonValidationErrors('accounts.1.email');
        $this->postJson('/api/v1/staff/bulk', ['accounts' => [$batch[0], [...$batch[1], 'password_confirmation' => 'wrong']]])
            ->assertUnprocessable()->assertJsonValidationErrors('accounts.1.password');
        $ids = $this->postJson('/api/v1/staff/bulk', ['accounts' => $batch])->assertCreated()
            ->assertJsonPath('count', 2)->assertJsonMissingPath('password')->json('ids');
        $this->assertTrue(Hash::check($batch[0]['password'], User::findOrFail($ids[0])->password));
        $this->assertDatabaseHas('staff_grants', ['user_id' => $ids[0], 'role' => 'branch_manager', 'branch_id' => $north]);
        $this->assertDatabaseHas('staff_grants', ['user_id' => $ids[1], 'role' => 'department_head', 'branch_id' => $south, 'department_id' => $department]);
        $this->postJson('/api/v1/staff/bulk', ['accounts' => [[...$batch[0], 'email' => 'new@example.test'], $batch[1]]])
            ->assertUnprocessable()->assertJsonValidationErrors('accounts.1.email');
        $this->assertDatabaseMissing('users', ['email' => 'new@example.test']);
    }

    public function test_custom_role_deletion_requires_installation_admin_and_no_active_grants(): void
    {
        $admin = User::factory()->create(['is_administrator' => true]);
        $staff = User::factory()->create();
        $this->signIn($admin);
        $key = $this->postJson('/api/v1/staff/roles', [
            'name' => 'Synthetic viewer', 'scope' => 'installation', 'permissions' => ['structure.view'],
        ])->assertCreated()->json('key');
        $this->postJson("/api/v1/staff/{$staff->id}/grants", ['role' => $key])->assertCreated();
        $grantId = DB::table('staff_grants')->where('role', $key)->value('id');
        $this->deleteJson("/api/v1/staff/roles/$key")->assertConflict();
        $this->deleteJson('/api/v1/staff/roles/system_administrator')->assertForbidden();
        $this->signIn($staff);
        $this->deleteJson("/api/v1/staff/roles/$key")->assertForbidden();
        $this->signIn($admin);
        $this->deleteJson("/api/v1/staff/grants/$grantId")->assertOk();
        $this->deleteJson("/api/v1/staff/roles/$key")->assertNoContent();
        $this->getJson('/api/v1/staff')->assertOk()->assertJsonMissingPath("roles.$key");
        $this->assertDatabaseHas('staff_grants', ['id' => $grantId, 'role' => $key]);
        $this->assertDatabaseHas('audit_events', ['action' => 'staff.role.deleted', 'actor_id' => $admin->id]);
    }

    public function test_existing_role_updates_grants_in_place_and_can_be_retired_after_revocation(): void
    {
        $admin = User::factory()->create(['is_administrator' => true]);
        $staff = User::factory()->create();
        $branch = DB::table('branches')->insertGetId($this->bareBranch('North'));
        $endpoint = '/api/v1/staff/roles/branch_manager';
        $values = ['name' => 'Location lead', 'permissions' => ['feedback.view']];

        $this->signIn($admin);
        $this->postJson("/api/v1/staff/{$staff->id}/grants", ['role' => 'branch_manager', 'branch_id' => $branch])->assertCreated();
        $grant = DB::table('staff_grants')->where('user_id', $staff->id)->value('id');
        $this->putJson('/api/v1/staff/roles/system_administrator', $values)->assertForbidden();
        $this->deleteJson($endpoint)->assertConflict();

        $this->signIn($staff);
        $this->getJson("/api/v1/branches/$branch")->assertOk();
        $this->putJson($endpoint, $values)->assertForbidden();
        $this->signIn($admin);
        $this->putJson($endpoint, [...$values, 'scope' => 'installation'])->assertUnprocessable();
        $this->putJson($endpoint, $values)->assertOk()->assertJsonPath('key', 'branch_manager');
        $this->getJson('/api/v1/staff')->assertJsonPath('role_names.branch_manager', 'Location lead')
            ->assertJsonPath('roles.branch_manager', 'branch')->assertJsonMissingPath('custom_roles.branch_manager');
        $this->assertDatabaseHas('staff_grants', ['id' => $grant, 'role' => 'branch_manager', 'revoked_at' => null]);

        $this->signIn($staff);
        $this->getJson("/api/v1/branches/$branch")->assertNotFound();
        $this->signIn($admin);
        $this->deleteJson("/api/v1/staff/grants/$grant")->assertOk();
        $this->deleteJson($endpoint)->assertNoContent();
        $this->getJson('/api/v1/staff')->assertJsonMissingPath('roles.branch_manager');
        $this->putJson($endpoint, $values)->assertNotFound();
        $this->postJson("/api/v1/staff/{$staff->id}/grants", ['role' => 'branch_manager', 'branch_id' => $branch])->assertUnprocessable();
        $this->assertDatabaseHas('staff_grants', ['id' => $grant, 'role' => 'branch_manager']);
    }

    public function test_staff_profile_edit_is_authorised_and_email_changes_invalidate_credentials(): void
    {
        $admin = User::factory()->create(['is_administrator' => true]);
        $staff = User::factory()->create(['remember_token' => 'synthetic-token']);
        $path = "/api/v1/staff/{$staff->id}";
        $values = ['name' => 'Updated synthetic staff', 'email' => 'UPDATED@example.test'];
        $this->signIn($staff);
        $this->putJson($path, $values)->assertForbidden();

        $this->signIn($admin);
        $this->putJson($path, [...$values, 'email' => $admin->email])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->putJson("/api/v1/staff/{$admin->id}", $values)->assertForbidden();
        DB::table('password_reset_tokens')->insert(['email' => $staff->email, 'token' => 'synthetic-reset']);
        $this->putJson($path, $values)->assertOk();
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $staff->email]);
        $this->assertDatabaseHas('users', [
            'id' => $staff->id, 'name' => $values['name'], 'email' => 'updated@example.test',
            'email_verified_at' => null, 'remember_token' => null,
        ]);
        $this->assertDatabaseHas('audit_events', ['action' => 'staff.updated', 'actor_id' => $admin->id]);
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

    public function test_admin_password_reset_revokes_target_credentials_and_protects_privileged_accounts(): void
    {
        $admin = User::factory()->create(['is_administrator' => true]);
        $staff = User::factory()->create(['remember_token' => 'synthetic-remember']);
        $path = "/api/v1/staff/{$staff->id}/password";
        $values = ['password' => 'synthetic-replacement-password', 'password_confirmation' => 'synthetic-replacement-password'];
        $this->signIn(User::factory()->create());
        $this->putJson($path, $values)->assertForbidden();
        $this->signIn($admin);
        $this->putJson("/api/v1/staff/{$admin->id}/password", $values)->assertForbidden();
        $this->putJson($path, [...$values, 'password_confirmation' => 'invalid'])->assertUnprocessable();
        DB::table('sessions')->insert(['id' => 'target-session', 'user_id' => $staff->id, 'payload' => '', 'last_activity' => time()]);
        DB::table('password_reset_tokens')->insert(['email' => $staff->email, 'token' => 'synthetic-reset']);
        $this->putJson($path, $values)->assertOk()->assertJsonMissingPath('password');
        $this->assertTrue(Hash::check($values['password'], $staff->fresh()->password));
        $this->assertNull($staff->fresh()->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'target-session']);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $staff->email]);
        $this->assertDatabaseHas('audit_events', ['action' => 'staff.password.reset', 'actor_id' => $admin->id]);
        $this->assertAuthenticatedAs($admin, 'web');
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
