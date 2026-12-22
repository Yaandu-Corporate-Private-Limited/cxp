<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Cases\EvidenceScanner;
use App\Modules\Customer\CustomerAccess;
use App\Modules\Customer\CustomerValidation;
use App\Modules\Feedback\SendIntakeCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerPortalTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/customer';

    public function test_anonymous_access_is_bound_to_one_case_and_survives_intake_replay(): void
    {
        [$case, $receipt, $owner, $otherOwner] = $this->fixture();
        [$other, $otherReceipt] = $this->fixture();
        $validation = $this->release($case, 'Visible private update');
        $otherValidation = $this->release($other, 'Other case update');
        DB::table('case_responses')->insert([
            'case_id' => $case, 'audience' => 'public', 'version' => 1, 'state' => 'release_ready',
            'body' => Crypt::encryptString('Internal publication draft'), 'authored_by' => $owner, 'created_at' => now(),
        ]);
        $this->getJson(self::API.'/case')->assertUnauthorized();
        $this->login($otherReceipt['reference'], $receipt['tracking_code'])->assertUnprocessable();
        $cookie = $this->login($receipt['reference'], $receipt['tracking_code'])->assertOk()->getCookie(CustomerAccess::COOKIE, false);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('strict', $cookie->getSameSite());
        $this->assertSame(self::API, $cookie->getPath());
        $this->withUnencryptedCookie(CustomerAccess::COOKIE, $cookie->getValue());
        $this->getJson(self::API.'/case?reference='.$otherReceipt['reference'])->assertOk()
            ->assertJsonPath('reference', $receipt['reference'])->assertJsonPath('progress', 'awaiting_confirmation')
            ->assertJsonPath('messages.0.message', 'Visible private update')
            ->assertDontSee('Other case update')->assertDontSee('Internal publication draft');
        $reply = ['message' => 'Please check the remaining issue.', 'request_key' => (string) Str::uuid()];
        $this->postJson(self::API.'/replies', $reply, ['Origin' => 'https://unrelated.example'])->assertForbidden();
        $this->postJson(self::API.'/replies', $reply)->assertCreated();
        $this->postJson(self::API.'/replies', $reply)->assertOk();
        $this->postJson(self::API.'/replies', [...$reply, 'message' => 'Different'])->assertConflict();
        $this->assertDatabaseCount('customer_messages', 1);

        DB::table('cases')->where('id', $case)->update(['status' => 'closed', 'closed_at' => now()]);
        $decision = ['validation' => $validation, 'decision' => 'rejected', 'reason' => 'Still unresolved', 'rating' => 2];
        $this->postJson(self::API.'/decision', [...$decision, 'validation' => $otherValidation])->assertConflict();
        $this->assertDatabaseHas('customer_validations', ['id' => $otherValidation, 'state' => 'pending']);
        config(['customer.reopening_evidence' => true, 'casework.evidence_scanner_enabled' => true]);
        $scanner = new class implements EvidenceScanner
        {
            public bool $allow = false;

            public function clean(string $contents): bool
            {
                return $this->allow;
            }
        };
        $this->app->instance(EvidenceScanner::class, $scanner);
        $file = UploadedFile::fake()->createWithContent('evidence.pdf', '%PDF-1.4 synthetic');
        $this->postJson(self::API.'/decision', [...$decision, 'attachment' => $file])->assertUnprocessable();
        $this->assertDatabaseHas('customer_validations', ['id' => $validation, 'state' => 'pending']);
        $this->travel(61)->seconds();
        $scanner->allow = true;
        $this->postJson(self::API.'/decision', [...$decision, 'attachment' => $file])->assertOk();
        $this->assertDatabaseHas('validation_evidence', ['validation_id' => $validation]);
        $this->assertStringNotContainsString('synthetic', DB::table('validation_evidence')->value('contents'));
        $this->postJson(self::API.'/decision', $decision)->assertConflict();
        $this->assertDatabaseHas('cases', ['id' => $case, 'status' => 'open', 'owner_id' => $otherOwner]);
        $this->assertDatabaseHas('customer_validations', ['id' => $validation, 'state' => 'rejected', 'rating' => 2, 'previous_owner_id' => $owner]);
        $this->getJson(self::API.'/case')->assertOk()->assertJsonPath('progress', 'reopened');
        $this->deleteJson(self::API.'/session')->assertOk();
        $this->getJson(self::API.'/case')->assertUnauthorized();
    }

    public function test_tracking_code_can_verify_receipt_before_case_access_is_available(): void
    {
        [$case, $receipt] = $this->fixture();
        DB::table('cases')->where('id', $case)->update(['feedback_id' => null]);

        $this->login($receipt['reference'], str_repeat('x', 32))->assertUnprocessable();
        $this->login($receipt['reference'], $receipt['tracking_code'])->assertOk()
            ->assertExactJson(['progress' => 'received', 'reference' => $receipt['reference']]);
        $this->assertDatabaseCount('customer_sessions', 0);
        $this->getJson(self::API.'/case')->assertUnauthorized();
    }

    public function test_follow_ups_are_idempotent_and_silence_remains_unverified(): void
    {
        [$case, $receipt] = $this->fixture();
        $id = $this->release($case, 'Resolution ready');
        for ($attempt = 0; $attempt < 2; $attempt++) {
            DB::table('customer_validations')->where('id', $id)->update(['next_action_at' => now()->subMinute()]);
            $this->artisan('customer:follow-up')->assertSuccessful();
            $this->artisan('customer:follow-up')->assertSuccessful();
        }
        $branch = DB::table('cases')->where('id', $case)->value('branch_id');
        $department = DB::table('departments')->insertGetId(['branch_id' => $branch, 'name' => 'Synthetic department', 'code' => 'department']);
        $ticket = DB::table('tickets')->insertGetId([
            'case_id' => $case, 'branch_id' => $branch, 'department_id' => $department,
            'reference' => (string) Str::ulid(), 'title' => 'New corrective work', 'status' => 'open',
        ]);
        DB::table('customer_validations')->where('id', $id)->update(['next_action_at' => now()->subMinute()]);
        $this->artisan('customer:follow-up')->assertSuccessful();
        $this->assertDatabaseHas('customer_validations', ['id' => $id, 'state' => 'pending']);
        $this->assertDatabaseHas('cases', ['id' => $case, 'status' => 'open']);

        DB::table('tickets')->where('id', $ticket)->update(['status' => 'resolved']);
        DB::table('customer_validations')->where('id', $id)->update(['next_action_at' => now()->subMinute()]);
        $this->artisan('customer:follow-up')->assertSuccessful();
        $this->artisan('customer:follow-up')->assertSuccessful();
        $this->assertDatabaseCount('customer_follow_ups', 2);
        $this->assertDatabaseHas('customer_validations', ['id' => $id, 'state' => 'unverified_closed', 'rating' => null]);
        $this->assertDatabaseHas('cases', ['id' => $case, 'status' => 'closed']);
        $token = $this->login($receipt['reference'], $receipt['tracking_code'])->assertOk()->getCookie(CustomerAccess::COOKIE, false)->getValue();
        $this->withUnencryptedCookie(CustomerAccess::COOKIE, $token);
        $this->postJson(self::API.'/decision', ['validation' => $id, 'decision' => 'confirmed'])->assertConflict();
        $this->postJson(self::API.'/decision', ['validation' => $id, 'decision' => 'rejected', 'reason' => 'Please reconsider.'])->assertOk();

        $next = $this->release($case, 'Updated resolution');
        $this->postJson(self::API.'/decision', ['validation' => $next, 'decision' => 'confirmed', 'rating' => 5])->assertOk();
        $this->assertDatabaseHas('customer_validations', ['id' => $next, 'state' => 'confirmed', 'rating' => 5, 'survey_version' => 1]);
        $this->travel(61)->minutes();
        $this->getJson(self::API.'/case')->assertUnauthorized();
    }

    public function test_email_code_is_generic_single_use_and_has_bounded_attempts(): void
    {
        config(['customer.otp_enabled' => true]);
        [$case, $receipt] = $this->fixture('synthetic-customer@example.test');
        $this->assertArrayNotHasKey('tracking_code', $receipt);
        $mailer = app('mailer')->getSymfonyTransport();
        $unknown = $this->postJson(self::API.'/code', ['reference' => (string) Str::ulid()])->assertAccepted()->json();
        $this->postJson(self::API.'/code', [])->assertAccepted()->assertExactJson($unknown);
        $this->postJson(self::API.'/code', ['reference' => $receipt['reference']])->assertAccepted()->assertExactJson($unknown);
        $this->assertCount(1, $mailer->messages());
        $email = $mailer->messages()->last()->getOriginalMessage();
        $this->assertSame('synthetic-customer@example.test', $email->getTo()[0]->getAddress());
        $this->assertSame(1, preg_match('/\b[0-9]{6}\b/', $email->getTextBody(), $match));
        $this->postJson(self::API.'/code', ['reference' => $receipt['reference']])->assertAccepted();
        $this->assertCount(1, $mailer->messages());

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->login($receipt['reference'], '000000', 'otp')->assertUnprocessable();
        }
        $this->login($receipt['reference'], $match[0], 'otp')->assertUnprocessable();
        $this->assertDatabaseHas('customer_challenges', ['case_id' => $case, 'attempts' => 5]);
        $this->travel(11)->minutes();
        $this->postJson(self::API.'/code', ['reference' => $receipt['reference']])->assertAccepted();
        preg_match('/\b[0-9]{6}\b/', $mailer->messages()->last()->getOriginalMessage()->getTextBody(), $next);
        $this->login($receipt['reference'], $next[0], 'otp')->assertOk();
        $this->login($receipt['reference'], $next[0], 'otp')->assertUnprocessable();
    }

    public function test_a02_customer_and_staff_realms_are_separate_and_tracking_failures_are_generic(): void
    {
        [$case, $receipt, $owner] = $this->fixture();
        [$other, $otherReceipt] = $this->fixture();
        DB::table('case_responses')->insert([
            'case_id' => $case, 'audience' => 'public', 'version' => 1, 'state' => 'release_ready',
            'body' => Crypt::encryptString('Synthetic private comment'), 'authored_by' => $owner, 'created_at' => now(),
        ]);
        $this->release($other, 'Synthetic other customer response');
        $staff = User::factory()->create(['is_administrator' => true]);
        $this->actingAs($staff, 'web');
        $this->getJson(self::API.'/case')->assertUnauthorized()->assertDontSee($receipt['reference']);
        $this->postJson(self::API.'/replies', ['message' => 'Synthetic staff request'])->assertUnauthorized();
        app('auth')->forgetGuards();
        $this->app['session']->invalidate();

        $failures = [];
        foreach ([$otherReceipt['reference'], (string) Str::ulid()] as $reference) {
            $start = hrtime(true);
            $result = $this->login($reference, str_repeat('x', 32))->assertUnprocessable()
                ->assertHeader('Cache-Control', 'no-store, private')->assertHeaderMissing('Set-Cookie');
            $this->assertGreaterThanOrEqual(95_000_000, hrtime(true) - $start);
            $failures[] = $result->json();
        }
        $this->assertSame($failures[0], $failures[1]);
        $this->postJson(self::API.'/session', ['method' => 'tracking', 'code' => str_repeat('x', 32)])
            ->assertUnprocessable()->assertExactJson($failures[0])->assertHeaderMissing('Set-Cookie');
        $caseRef = DB::table('cases')->where('id', $case)->value('reference');
        $otherRef = DB::table('cases')->where('id', $other)->value('reference');
        $cookie = $this->login($receipt['reference'], $receipt['tracking_code'])->assertOk()->getCookie(CustomerAccess::COOKIE, false);
        $this->withUnencryptedCookie(CustomerAccess::COOKIE, $cookie->getValue());
        $this->getJson('/api/v1/cases/'.$caseRef)->assertUnauthorized()->assertDontSee($caseRef);
        $this->getJson(self::API.'/case?reference='.$otherRef)->assertOk()->assertJsonPath('reference', $receipt['reference'])
            ->assertDontSee($otherRef)->assertDontSee('Synthetic private comment')->assertDontSee('Synthetic other customer response');
    }

    public function test_verified_intake_and_customer_sign_in_lead_to_a_decision_without_a_rating(): void
    {
        config(['feedback.intake_otp_enabled' => true, 'customer.otp_enabled' => true, 'mail.default' => 'array']);
        Bus::fake([SendIntakeCode::class]);
        $email = 'verified@example.test';
        $challenge = $this->postJson('/api/v1/public/feedback/email-code', ['contact_email' => $email],
            ['X-Requested-With' => 'XMLHttpRequest'])->assertAccepted()->json('challenge');
        Bus::dispatched(SendIntakeCode::class)->sole()->handle();
        $mailer = app('mailer')->getSymfonyTransport();
        $this->assertSame(1, preg_match('/\b[0-9]{6}\b/', $mailer->messages()->sole()->getOriginalMessage()->getTextBody(), $match));
        [$case, $receipt] = $this->fixture($email, ['email_challenge' => $challenge, 'email_code' => $match[0]]);
        $this->assertArrayNotHasKey('tracking_code', $receipt);
        $validation = $this->release($case, 'Synthetic resolution');
        $this->postJson(self::API.'/code', ['reference' => $receipt['reference']])->assertAccepted();
        $this->assertCount(2, $mailer->messages());
        $this->assertSame(1, preg_match('/\b[0-9]{6}\b/', $mailer->messages()->last()->getOriginalMessage()->getTextBody(), $match));
        $cookie = $this->login($receipt['reference'], $match[0], 'otp')->assertOk()->getCookie(CustomerAccess::COOKIE, false);
        $this->withUnencryptedCookie(CustomerAccess::COOKIE, $cookie->getValue());
        $this->getJson(self::API.'/case')->assertOk()->assertJsonPath('progress', 'awaiting_confirmation');
        $this->postJson(self::API.'/decision', ['validation' => $validation, 'decision' => 'confirmed'])->assertOk();
        $this->assertDatabaseHas('customer_validations', ['id' => $validation, 'state' => 'confirmed', 'rating' => null]);
        $this->deleteJson(self::API.'/session')->assertOk();
        $this->getJson(self::API.'/case')->assertUnauthorized();
    }

    private function fixture(?string $email = null, array $verification = []): array
    {
        $branch = DB::table('branches')->insertGetId(['name' => 'Synthetic branch', 'code' => Str::random(12), 'timezone' => 'UTC']);
        $owner = User::factory()->create();
        $alternative = User::factory()->create();
        DB::table('staff_grants')->insert(['user_id' => $alternative->id, 'role' => 'branch_manager', 'branch_id' => $branch]);
        $input = [
            ...$verification,
            'branch_id' => $branch, 'message' => 'Synthetic customer feedback', 'language' => 'en', 'contact_email' => $email,
            'consent' => true, 'consent_version' => config('feedback.consent_version'),
        ];
        $key = ['Idempotency-Key' => (string) Str::uuid()];
        $receipt = $this->postJson('/api/v1/public/feedback', $input, $key)->assertCreated()->json();
        $this->postJson('/api/v1/public/feedback', $input, $key)->assertOk()->assertExactJson($receipt);
        $feedback = DB::table('feedback')->where('reference', $receipt['reference'])->value('id');
        $case = DB::table('cases')->insertGetId([
            'branch_id' => $branch, 'owner_id' => $owner->id, 'feedback_id' => $feedback, 'reference' => (string) Str::ulid(),
            'title' => 'Synthetic internal case', 'status' => 'open', 'priority' => 'normal', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$case, $receipt, $owner->id, $alternative->id];
    }

    private function release(int $case, string $message): int
    {
        $response = DB::table('case_responses')->insertGetId([
            'case_id' => $case, 'audience' => 'private', 'version' => DB::table('case_responses')->where('case_id', $case)->count() + 1,
            'state' => 'published', 'body' => Crypt::encryptString($message), 'authored_by' => DB::table('cases')->find($case)->owner_id,
            'created_at' => now(), 'published_at' => now(),
        ]);
        app(CustomerValidation::class)->start($case, $response);

        return (int) DB::table('customer_validations')->where('case_response_id', $response)->value('id');
    }

    private function login(string $reference, string $code, string $method = 'tracking')
    {
        return $this->postJson(self::API.'/session', compact('reference', 'code', 'method'));
    }

    public function test_staff_closure_observes_scope_and_the_existing_wait_period(): void
    {
        [$case] = $this->fixture();
        $id = $this->release($case, 'Synthetic resolution');
        $ref = DB::table('cases')->where('id', $case)->value('reference');
        $url = '/api/v1/cases/'.$ref.'/customer';
        $payload = ['validation' => $id, 'reason' => 'No confirmation received'];
        $this->signIn(User::factory()->create());
        $this->postJson($url.'/close', $payload)->assertNotFound();
        $this->getJson($url.'/evidence/'.$id)->assertNotFound();
        $this->signIn(User::factory()->create(['is_administrator' => true]));
        $this->postJson($url.'/close', $payload)->assertConflict();
        for ($i = 0; $i < 2; $i++) {
            DB::table('customer_validations')->where('id', $id)->update(['next_action_at' => now()->subMinute()]);
            app(CustomerValidation::class)->tick();
        }
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'validation.attempts')->assertJsonPath('validation.can_close', false);
        DB::table('customer_validations')->where('id', $id)->update(['next_action_at' => now()->subMinute()]);
        $this->postJson($url.'/close', $payload)->assertOk();
        $this->assertDatabaseHas('customer_validations', ['id' => $id, 'state' => 'unverified_closed']);
        $this->postJson($url.'/close', $payload)->assertConflict();
    }

    private function signIn(User $user): void
    {
        $user->forceFill(['two_factor_secret' => encrypt('synthetic'), 'two_factor_confirmed_at' => now()])->save();
        config(['sanctum.stateful' => ['localhost']]);
        app('auth')->forgetGuards();
        $this->actingAs($user, 'web')->withHeader('Origin', 'http://localhost')
            ->withSession(['staff.mfa_fingerprint' => $user->mfaFingerprint()]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('X-Requested-With', 'XMLHttpRequest')->withCredentials();
    }
}
