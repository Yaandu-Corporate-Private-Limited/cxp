<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EnterpriseSsoTest extends TestCase
{
    use RefreshDatabase;

    public function test_enterprise_identity_still_requires_the_staff_authenticator(): void
    {
        $this->get('/sso/start')->assertNotFound();
        $key = $this->configure();
        $user = $this->linkedUser();
        $attempt = $this->startAttempt();
        Http::fake(['https://identity.example.test/token' => Http::response(['id_token' => $this->token($key, $attempt)])]);
        $this->get('/sso/callback?'.http_build_query(['state' => $attempt['state'], 'code' => 'synthetic-code']))
            ->assertRedirect('/sso/challenge')->assertSessionHas('login.id', $user->id);
        $this->assertGuest();
        $this->withoutVite()->get('/sso/challenge')->assertOk();
        Http::assertSent(fn ($request) => $request['code_verifier'] !== ''
            && $request['redirect_uri'] === 'https://cx.example.test/sso/callback'
            && $this->segment(hash('sha256', $request['code_verifier'], true)) === $attempt['code_challenge']);
        $this->postJson('/two-factor-challenge', ['recovery_code' => 'synthetic-recovery'])->assertSuccessful();
        $this->assertAuthenticatedAs($user);
        $this->withHeader('Origin', 'http://localhost')->getJson('/api/v1/staff/me')->assertJsonPath('data.verified', true);
    }

    public function test_callback_rejects_state_nonce_signature_audience_and_unlinked_subject(): void
    {
        $key = $this->configure();
        $this->linkedUser();
        $signedToken = null;
        Http::fake(['https://identity.example.test/token' => function () use (&$signedToken) {
            return Http::response(['id_token' => $signedToken]);
        }]);
        $attempt = $this->startAttempt();
        $this->get('/sso/callback?state=wrong&code=synthetic')->assertRedirect('/login?sso=failed');
        $this->get('/sso/callback?state='.$attempt['state'].'&code=synthetic')->assertRedirect('/login?sso=failed');
        Http::assertNothingSent();

        $wrongKey = openssl_pkey_new(['private_key_bits' => 2048]);
        foreach ([
            [$key, ['nonce' => 'wrong']],
            [$key, ['aud' => 'other']],
            [$key, ['sub' => 'unlinked']],
            [$key, ['exp' => now()->subSecond()->timestamp]],
            [$wrongKey, []],
        ] as [$signingKey, $claims]) {
            $attempt = $this->startAttempt();
            $signedToken = $this->token($signingKey, $attempt, $claims);
            $this->get('/sso/callback?state='.$attempt['state'].'&code=synthetic')->assertRedirect('/login?sso=failed')
                ->assertSessionMissing('login.id');
        }
        $this->assertGuest();
    }

    public function test_revoked_binding_cancels_pending_factor(): void
    {
        $key = $this->configure();
        $user = $this->linkedUser();
        $attempt = $this->startAttempt();
        Http::fake(['https://identity.example.test/token' => Http::response(['id_token' => $this->token($key, $attempt)])]);
        $this->get('/sso/callback?state='.$attempt['state'].'&code=synthetic')->assertRedirect('/sso/challenge');
        DB::table('staff_sso_links')->where('user_id', $user->id)->delete();
        $this->postJson('/two-factor-challenge', ['recovery_code' => 'synthetic-recovery'])->assertUnprocessable();
        $this->assertContains('synthetic-recovery', $user->fresh()->recoveryCodes());
        $this->assertGuest();
    }

    private function configure(): \OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        config(['sanctum.stateful' => ['localhost'], 'enterprise_sso' => [
            'enabled' => true, 'issuer' => 'https://identity.example.test', 'authorization_url' => 'https://identity.example.test/authorize',
            'token_url' => 'https://identity.example.test/token', 'redirect_uri' => 'https://cx.example.test/sso/callback',
            'client_id' => 'synthetic-client', 'client_secret' => 'synthetic-secret',
            'public_key' => base64_encode(openssl_pkey_get_details($key)['key']),
        ]]);

        return $key;
    }

    private function linkedUser(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['two_factor_secret' => encrypt('synthetic'), 'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => encrypt(json_encode(['synthetic-recovery'], JSON_THROW_ON_ERROR))])->save();
        DB::table('staff_sso_links')->insert(['user_id' => $user->id, 'issuer' => config('enterprise_sso.issuer'), 'subject' => 'staff-subject', 'created_at' => now()]);

        return $user;
    }

    private function startAttempt(): array
    {
        $response = $this->get('/sso/start')->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $attempt);
        $this->assertSame('S256', $attempt['code_challenge_method']);

        return $attempt;
    }

    private function token(\OpenSSLAsymmetricKey $key, array $attempt, array $overrides = []): string
    {
        $claims = [
            'iss' => config('enterprise_sso.issuer'), 'sub' => 'staff-subject', 'aud' => 'synthetic-client',
            'iat' => now()->timestamp, 'exp' => now()->addMinutes(5)->timestamp, 'nonce' => $attempt['nonce'],
            ...$overrides,
        ];
        $encoded = $this->segment('{"alg":"RS256","typ":"JWT"}').'.'.$this->segment(json_encode($claims, JSON_THROW_ON_ERROR));
        openssl_sign($encoded, $signature, $key, OPENSSL_ALGO_SHA256);

        return $encoded.'.'.$this->segment($signature);
    }

    private function segment(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
