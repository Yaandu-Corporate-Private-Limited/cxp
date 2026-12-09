<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_readiness_and_unauthenticated_settings(): void
    {
        $this->getJson('/health/live')->assertOk();
        $this->getJson('/health/ready')->assertOk();
        $this->getJson('/api/v1/organisation/settings')->assertUnauthorized();
    }

    public function test_password_only_session_cannot_change_settings_even_with_an_enrolled_factor(): void
    {
        $admin = $this->administrator();
        $this->actingAs($admin)->putJson('/api/v1/organisation/settings', $this->settings())->assertForbidden();
        $this->assertDatabaseCount('audit_events', 0);
    }

    public function test_mfa_login_allows_validated_audited_updates_and_ignores_no_op_updates(): void
    {
        $admin = $this->administrator();
        config(['sanctum.stateful' => ['localhost']]);
        $this->withHeader('Origin', 'http://localhost');

        $this->postJson('/login', ['email' => $admin->email, 'password' => 'password'])
            ->assertOk()->assertJson(['two_factor' => true]);
        $this->assertGuest();
        $this->postJson('/two-factor-challenge', ['recovery_code' => 'synthetic-recovery'])
            ->assertNoContent();
        $this->assertAuthenticatedAs($admin);

        config([
            'organisation.industries' => ['General', 'Healthcare', 'Custom industry'],
            'organisation.timezones' => ['Asia/Kolkata'],
        ]);
        DB::table('organisation_settings')->where('id', 1)->update(['industry' => 'Existing industry']);
        $this->getJson('/api/v1/organisation/settings')->assertOk()
            ->assertJsonPath('data.industry', 'Existing industry')
            ->assertJsonPath('options.industries', ['General', 'Healthcare', 'Custom industry', 'Existing industry'])
            ->assertJsonPath('options.timezones', ['Asia/Kolkata', 'UTC']);
        $this->putJson('/api/v1/organisation/settings', [...$this->settings(), 'timezone' => 'IST'])
            ->assertUnprocessable()->assertJsonValidationErrors('timezone');
        $this->putJson('/api/v1/organisation/settings', [...$this->settings(), 'industry' => 'Unconfigured'])
            ->assertUnprocessable()->assertJsonValidationErrors('industry');
        $this->putJson('/api/v1/organisation/settings', $this->settings())->assertOk()
            ->assertJsonPath('data.name', 'Synthetic Group');
        $this->putJson('/api/v1/organisation/settings', $this->settings())->assertOk();
        $this->assertDatabaseCount('audit_events', 1);
        $this->assertEqualsCanonicalizing(
            ['name', 'industry', 'timezone', 'locale'],
            json_decode(DB::table('audit_events')->value('changed_fields'), true, flags: JSON_THROW_ON_ERROR),
        );
    }

    public function test_verified_administrator_can_save_organisation_profile_and_logo(): void
    {
        $admin = $this->administrator();
        config(['sanctum.stateful' => ['localhost']]);
        $this->withHeader('Origin', 'http://localhost');
        $this->postJson('/login', ['email' => $admin->email, 'password' => 'password'])->assertOk();
        $this->postJson('/two-factor-challenge', ['recovery_code' => 'synthetic-recovery'])->assertNoContent();
        $logo = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l1sAAAAASUVORK5CYII=';
        $profile = [...$this->settings(), 'address' => '1 Synthetic Lane', 'website' => 'https://example.test',
            'contact_email' => 'office@example.test', 'contact_phone' => '+1 555 0100', 'font' => 'system', 'logo' => $logo];
        $this->putJson('/api/v1/organisation/settings', $profile)->assertOk()
            ->assertJsonPath('data.logo', $logo)->assertJsonPath('data.font', 'system');
        $this->getJson('/api/v1/organisation/settings')->assertOk()->assertJsonPath('data.website', 'https://example.test');
        $this->putJson('/api/v1/organisation/settings', [...$profile, 'logo' => 'data:image/svg+xml;base64,PHN2Zz4='])
            ->assertUnprocessable()->assertJsonValidationErrors('logo');
        $this->putJson('/api/v1/organisation/settings', [...$profile, 'logo' => null])
            ->assertOk()->assertJsonPath('data.logo', null);
    }

    public function test_enrolling_an_authenticator_requires_a_new_mfa_login_for_privileged_access(): void
    {
        $admin = User::factory()->create(['is_administrator' => true]);
        config(['sanctum.stateful' => ['localhost']]);
        $this->withHeader('Origin', 'http://localhost');

        $this->postJson('/login', ['email' => $admin->email, 'password' => 'password'])->assertOk();
        $this->postJson('/user/confirm-password', ['password' => 'password'])->assertSuccessful();
        $this->postJson('/user/two-factor-authentication')->assertSuccessful();
        $secret = $this->getJson('/user/two-factor-secret-key')->assertOk()->json('secretKey');
        $authenticator = new Google2FA;
        $this->postJson('/user/confirmed-two-factor-authentication', [
            'code' => $authenticator->getCurrentOtp($secret),
        ])->assertSuccessful();
        $this->getJson('/api/v1/organisation/settings')->assertForbidden();
        $recovery = $this->getJson('/user/two-factor-recovery-codes')->assertOk()->json('0');

        $this->postJson('/logout')->assertNoContent();
        // The test client reuses one application across separate HTTP requests.
        app('auth')->forgetGuards();

        $this->postJson('/login', ['email' => $admin->email, 'password' => 'password'])
            ->assertOk()->assertJson(['two_factor' => true]);
        $this->postJson('/two-factor-challenge', ['recovery_code' => $recovery])->assertNoContent();
        $this->getJson('/api/v1/organisation/settings')->assertOk();
    }

    public function test_verified_factor_does_not_grant_administrative_permissions(): void
    {
        $staff = User::factory()->create();
        $this->actingAs($staff)->withSession(['staff.mfa_fingerprint' => $staff->mfaFingerprint()])
            ->getJson('/api/v1/organisation/settings')->assertForbidden();
    }

    public function test_password_reset_link_response_hides_account_existence(): void
    {
        $staff = User::factory()->create();
        $known = $this->postJson('/forgot-password', ['email' => $staff->email])->assertOk();
        $this->postJson('/forgot-password', ['email' => 'unknown@example.test'])
            ->assertOk()->assertExactJson($known->json());
    }

    public function test_production_password_reset_is_explicitly_unavailable_with_array_mail(): void
    {
        $this->app->instance('env', 'production');
        config(['mail.default' => 'array']);
        $this->withSession(['_token' => 'synthetic-csrf-token'])->withHeader('X-CSRF-TOKEN', 'synthetic-csrf-token')
            ->postJson('/forgot-password', ['email' => 'synthetic@example.test'])
            ->assertServiceUnavailable()
            ->assertJsonPath('message', 'Password reset email is unavailable. Contact your organisation administrator.');
    }

    public function test_reset_changes_password_and_revokes_only_the_affected_staff_sessions(): void
    {
        $staff = User::factory()->create();
        $other = User::factory()->create();
        foreach ([$staff, $other] as $owner) {
            DB::table('sessions')->insert([
                'id' => (string) $owner->id, 'user_id' => $owner->id,
                'payload' => '', 'last_activity' => time(),
            ]);
        }

        $this->postJson('/reset-password', [
            'token' => Password::broker()->createToken($staff),
            'email' => $staff->email,
            'password' => 'synthetic-updated-password',
            'password_confirmation' => 'synthetic-updated-password',
        ])->assertOk();

        $this->assertTrue(Hash::check('synthetic-updated-password', $staff->fresh()->password));
        $this->assertDatabaseMissing('sessions', ['user_id' => $staff->id]);
        $this->assertDatabaseHas('sessions', ['user_id' => $other->id]);
    }

    private function administrator(): User
    {
        return User::factory()->create([
            'is_administrator' => true,
            'two_factor_secret' => encrypt('synthetic-secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['synthetic-recovery'], JSON_THROW_ON_ERROR)),
            'two_factor_confirmed_at' => now(),
        ]);
    }

    private function settings(): array
    {
        return ['name' => 'Synthetic Group', 'industry' => 'Healthcare', 'timezone' => 'Asia/Kolkata', 'locale' => 'ta'];
    }
}
