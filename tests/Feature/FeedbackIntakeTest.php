<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Cases\EvidenceScanner;
use App\Modules\Feedback\FeedbackIntake;
use App\Modules\Feedback\SendIntakeCode;
use App\Modules\Feedback\SyntheticGoogleSource;
use App\Modules\Intelligence\LanguageRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use LogicException;
use ReflectionProperty;
use Tests\TestCase;

class FeedbackIntakeTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_submission_requires_consent_encrypts_fields_and_replays_safely(): void
    {
        $branch = $this->branch('north');
        $payload = $this->payload($branch) + ['contact_email' => 'synthetic@example.test'];
        $this->postJson('/api/v1/public/feedback', [...$payload, 'consent' => false], $this->key())
            ->assertUnprocessable()->assertJsonValidationErrors('consent');
        $key = $this->key();
        $reference = $this->postJson('/api/v1/public/feedback', $payload, $key)->assertCreated()->json('reference');
        $this->postJson('/api/v1/public/feedback', $payload, $key)->assertOk()->assertExactJson(['reference' => $reference]);
        $this->postJson('/api/v1/public/feedback', [...$payload, 'message' => 'Different feedback text'], $key)->assertConflict();

        $row = DB::table('feedback')->where('reference', $reference)->first();
        $this->assertSame('feedback-v1', $row->consent_version);
        $this->assertNotSame($payload['message'], $row->message);
        $this->assertSame($payload['message'], Crypt::decryptString($row->message));
        $this->assertSame($payload['contact_email'], Crypt::decryptString($row->contact_email));
        $this->assertDatabaseCount('feedback_events', 1);
        $this->getJson('/api/v1/feedback/'.$reference)->assertUnauthorized();
    }

    public function test_intake_email_verification_binds_email_and_submission_without_restricting_anonymous_feedback(): void
    {
        Bus::fake([SendIntakeCode::class]);
        $branch = $this->branch('north');
        $other = $this->branch('south');
        $route = '/api/v1/public/feedback';
        $headers = ['X-Requested-With' => 'XMLHttpRequest'];
        $email = ['contact_email' => 'Synthetic@Example.test'];
        $this->postJson($route.'/email-code', $email, $headers)->assertNotFound();
        config(['feedback.intake_otp_enabled' => true, 'mail.default' => 'array']);
        $this->getJson($route)->assertJsonPath('email_verification', true);
        $this->postJson($route.'/email-code', $email, [...$headers, 'Sec-Fetch-Site' => 'cross-site'])->assertForbidden();
        $challenge = $this->postJson($route.'/email-code', $email, $headers)->assertAccepted()->json('challenge');
        $job = Bus::dispatched(SendIntakeCode::class)->sole();
        $code = (new ReflectionProperty($job, 'code'))->getValue($job);
        $job->handle();
        $mail = app('mailer')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertSame('synthetic@example.test', $mail->getTo()[0]->getAddress());
        $this->assertStringContainsString($code, $mail->getTextBody());
        $this->assertNotSame($code, DB::table('feedback_email_challenges')->where('reference', $challenge)->value('code_digest'));
        $payload = [...$this->payload($branch), ...$email];
        $this->postJson($route, $payload, $this->key())->assertUnprocessable()->assertJsonValidationErrors('email_code');
        $verified = [...$payload, 'email_challenge' => $challenge, 'email_code' => $code];
        $key = $this->key();
        $this->postJson($route, [...$verified, 'contact_email' => 'other@example.test'], $key)
            ->assertUnprocessable()->assertJsonValidationErrors('email_code');
        $reference = $this->postJson($route, $verified, $key)->assertCreated()->json('reference');
        $this->postJson($route, $verified, $key)->assertOk()->assertJsonPath('reference', $reference);
        $this->postJson($route, [...$verified, 'branch_id' => $other], $key)->assertUnprocessable();
        $this->postJson($route, $verified, $this->key())->assertUnprocessable();
        $row = DB::table('feedback')->where('reference', $reference)->first();
        $this->assertNotNull($row->contact_verified_at);
        $job->handle();
        $this->assertCount(1, app('mailer')->getSymfonyTransport()->messages());
        $this->assertSame('synthetic@example.test', Crypt::decryptString($row->contact_email));
        $anonymous = $this->postJson($route, $this->payload($branch), $this->key())->assertCreated();
        $this->assertNotEmpty($anonymous->json('tracking_code'));
        $this->signIn(User::factory()->create(['is_administrator' => true]));
        $this->getJson('/api/v1/feedback/'.$reference)->assertJsonPath('data.contact_verified', true);
    }

    public function test_intake_codes_expire_and_stop_after_five_wrong_attempts(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['feedback.intake_otp_enabled' => true]);
        Bus::fake([SendIntakeCode::class]);
        $branch = $this->branch('north');
        $route = '/api/v1/public/feedback';
        $email = ['contact_email' => 'limit@example.test'];
        $headers = ['X-Requested-With' => 'XMLHttpRequest'];
        $challenge = $this->postJson($route.'/email-code', $email, $headers)->assertAccepted()->json('challenge');
        $code = (new ReflectionProperty(SendIntakeCode::class, 'code'))->getValue(Bus::dispatched(SendIntakeCode::class)->sole());
        $payload = [...$this->payload($branch), ...$email, 'email_challenge' => $challenge, 'email_code' => $code];
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson($route, [...$payload, 'email_code' => '000000'], $this->key())->assertUnprocessable();
        }
        $this->postJson($route, $payload, $this->key())->assertUnprocessable();
        $next = $this->postJson($route.'/email-code', $email, $headers)->assertAccepted()->json('challenge');
        $nextCode = (new ReflectionProperty(SendIntakeCode::class, 'code'))->getValue(Bus::dispatched(SendIntakeCode::class)->last());
        $this->postJson($route.'/email-code', $email, $headers)->assertAccepted();
        $this->postJson($route.'/email-code', $email, $headers)->assertTooManyRequests();
        $this->travel(11)->minutes();
        $this->postJson($route, [...$payload, 'email_challenge' => $next, 'email_code' => $nextCode], $this->key())
            ->assertUnprocessable();
        $this->assertDatabaseCount('feedback', 0);
    }

    public function test_customer_attachments_are_scanned_encrypted_scoped_and_purged_with_feedback(): void
    {
        $branch = $this->branch('north');
        $other = $this->branch('south');
        $route = '/api/v1/public/feedback';
        $contents = "%PDF-1.4\nSynthetic attachment content";
        $makeUpload = fn () => UploadedFile::fake()->createWithContent('synthetic.pdf', $contents);
        $payload = $this->payload($branch);
        $this->getJson($route)->assertJsonPath('attachments_enabled', false);
        $this->post($route, [...$payload, 'attachment' => $makeUpload()], [...$this->key(), 'Accept' => 'application/json'])
            ->assertServiceUnavailable();
        config(['feedback.attachments_enabled' => true, 'casework.evidence_scanner_enabled' => true]);
        $this->getJson($route)->assertJsonPath('attachments_enabled', true);
        $scanner = $this->mock(EvidenceScanner::class);
        $scanner->shouldReceive('clean')->once()->with($contents)->andReturn(false);
        $this->post($route, [...$payload, 'attachment' => $makeUpload()], [...$this->key(), 'Accept' => 'application/json'])
            ->assertUnprocessable();
        $this->assertDatabaseCount('feedback', 0);

        $scanner->shouldReceive('clean')->once()->with($contents)->andReturn(true);
        $headers = [...$this->key(), 'Accept' => 'application/json'];
        $reference = $this->post($route, [...$payload, 'attachment' => $makeUpload()], $headers)->assertCreated()->json('reference');
        $this->post($route, [...$payload, 'attachment' => $makeUpload()], $headers)->assertOk()->assertJsonPath('reference', $reference);
        $stored = DB::table('feedback_attachments')->firstOrFail();
        $this->assertNotSame('synthetic.pdf', $stored->name);
        $this->assertSame(base64_encode($contents), Crypt::decryptString($stored->contents));

        $path = '/api/v1/feedback/'.$reference;
        $admin = User::factory()->create(['is_administrator' => true]);
        $this->signIn($admin);
        $this->getJson($path)->assertOk()->assertJsonPath('data.attachment.name', 'synthetic.pdf');
        $link = $this->getJson($path.'/attachment/link')->assertOk()->json('url');
        $this->getJson($path.'/attachment/download')->assertForbidden();
        $this->assertSame($contents, $this->get($link)->assertOk()->streamedContent());
        $this->assertDatabaseHas('audit_events', ['action' => 'feedback.attachment.downloaded', 'resource_id' => $reference]);
        $this->getJson($link.'&tampered=1')->assertForbidden()->assertHeaderMissing('Content-Disposition');
        $this->signIn(User::factory()->create(['is_administrator' => true]));
        $this->getJson($link)->assertNotFound()->assertHeaderMissing('Content-Disposition')->assertDontSee('synthetic.pdf');
        $this->signIn($admin);
        $this->travel(6)->minutes();
        $this->getJson($link)->assertForbidden()->assertHeaderMissing('Content-Disposition');
        $this->travelBack();

        $staff = User::factory()->create();
        DB::table('staff_grants')->insert(['user_id' => $staff->id, 'role' => 'branch_manager', 'branch_id' => $other]);
        $this->signIn($staff);
        $this->getJson($path.'/attachment/link')->assertNotFound()->assertHeaderMissing('Content-Disposition');
        $this->get($link)->assertNotFound();
        $this->signIn($admin);
        DB::table('feedback')->where('reference', $reference)->update(['expires_at' => now()->subMinute()]);
        $this->get($link)->assertNotFound();
        $this->artisan('feedback:purge-expired')->assertSuccessful();
        $this->assertDatabaseCount('feedback_attachments', 0);
    }

    public function test_local_translation_requires_approval_and_rejects_flagged_feedback_before_model_access(): void
    {
        $branch = $this->branch('north');
        $public = '/api/v1/public/feedback';
        $reference = $this->postJson($public, $this->payload($branch), $this->key())->assertCreated()->json('reference');
        $flaggedReference = $this->postJson($public, [...$this->payload($branch), 'message' => 'Wrong medication synthetic test'], $this->key())
            ->assertCreated()->json('reference');
        $path = '/api/v1/feedback/'.$reference.'/translation';
        $this->signIn(User::factory()->create(['is_administrator' => true]));
        $payload = ['locale' => 'ta', 'safe_to_process' => true];
        $this->postJson($path, $payload)->assertNotFound();
        config(['feedback_ai.local_writing_enabled' => true]);
        Http::fake(['http://ai:8000/v1/write' => Http::response(['text' => 'செயற்கை மொழிபெயர்ப்பு'], 200, ['X-Yaandu-Rule-Version' => app(LanguageRules::class)->version()])]);
        $this->postJson($path, ['locale' => 'ta'])->assertUnprocessable();
        $this->postJson('/api/v1/feedback/'.$flaggedReference.'/translation', $payload)->assertUnprocessable();
        Http::assertNothingSent();
        $this->postJson($path, $payload)->assertOk()->assertExactJson(['text' => 'செயற்கை மொழிபெயர்ப்பு', 'locale' => 'ta']);
        Http::assertSentCount(1);

        $this->signIn(User::factory()->create());
        $this->postJson($path, $payload)->assertNotFound();
        Http::assertSentCount(1);
    }

    public function test_configured_questions_are_localised_validated_and_retained_with_feedback(): void
    {
        $branch = $this->branch('north');
        $question = [
            'id' => 'arrival',
            'required' => true,
            'label' => ['en' => 'Was arrival straightforward?', 'ta' => 'வருகை எளிதாக இருந்ததா?'],
            'options' => ['yes' => ['en' => 'Yes', 'ta' => 'ஆம்'], 'no' => ['en' => 'No', 'ta' => 'இல்லை']],
        ];
        config(['feedback.questions' => [$question]]);
        $route = '/api/v1/public/feedback';
        $version = $this->getJson($route)->assertOk()->assertJsonPath('questions.0.label.ta', $question['label']['ta'])
            ->json('questions_version');
        $payload = [...$this->payload($branch), 'language' => 'ta', 'questions_version' => $version];
        $this->postJson($route, $payload, $this->key())->assertUnprocessable()->assertJsonValidationErrors('answers.arrival');
        $this->postJson($route, [...$payload, 'answers' => ['arrival' => 'unknown']], $this->key())
            ->assertUnprocessable()->assertJsonValidationErrors('answers.arrival');
        $this->postJson($route, [...$payload, 'answers' => ['arrival' => 'yes', 'unknown' => 'x']], $this->key())
            ->assertUnprocessable()->assertJsonValidationErrors('answers');

        $key = $this->key();
        $payload['answers'] = ['arrival' => 'yes'];
        $reference = $this->postJson($route, $payload, $key)->assertCreated()->json('reference');
        $this->postJson($route, $payload, $key)->assertOk()->assertJsonPath('reference', $reference);
        $this->postJson($route, [...$payload, 'answers' => ['arrival' => 'no']], $key)->assertConflict();
        $stored = DB::table('feedback')->where('reference', $reference)->value('question_answers');
        $this->assertStringNotContainsString($question['label']['ta'], $stored);

        config(['feedback.questions' => [[...$question, 'label' => ['en' => 'New label', 'ta' => 'புதிய கேள்வி']]]]);
        $this->postJson($route, $payload, $this->key())->assertUnprocessable()->assertJsonValidationErrors('questions_version');
        $this->signIn(User::factory()->create(['is_administrator' => true]));
        $this->getJson('/api/v1/feedback/'.$reference)->assertOk()->assertJsonPath('data.question_answers.0', [
            'id' => 'arrival', 'question' => $question['label']['ta'], 'answer' => 'ஆம்', 'choice' => 'yes',
        ]);
        $this->getJson('/api/v1/feedback')->assertOk()->assertJsonMissingPath('data.0.question_answers');

        DB::table('feedback')->where('reference', $reference)->update(['expires_at' => now()->subHour()]);
        $this->artisan('feedback:purge-expired')->assertSuccessful();
        $this->assertDatabaseMissing('feedback', ['reference' => $reference]);
    }

    public function test_staff_without_channel_permission_cannot_create_a_channel(): void
    {
        $branch = $this->branch('north');
        $staff = User::factory()->create();
        DB::table('staff_grants')->insert([
            'user_id' => $staff->id, 'role' => 'department_head',
            'branch_id' => $branch, 'department_id' => $this->department($branch, 'Billing'),
        ]);
        $this->signIn($staff);
        $this->postJson('/api/v1/feedback-channels', [
            'branch_id' => $branch, 'name' => 'Branch QR', 'kind' => 'qr', 'retention_days' => 30,
        ])->assertForbidden();
        $this->assertDatabaseMissing('feedback_channels', ['branch_id' => $branch]);
    }

    public function test_qr_and_widget_use_configured_scope_and_widget_frames_are_restricted(): void
    {
        $this->signIn(User::factory()->create(['is_administrator' => true]));
        $branch = $this->branch('north');
        $other = $this->branch('south');
        $department = $this->department($branch, 'Billing');
        $channel = [
            'branch_id' => $branch, 'department_id' => $department,
            'name' => 'Reception QR', 'kind' => 'qr', 'retention_days' => 30,
        ];
        $qr = $this->postJson('/api/v1/feedback-channels', $channel)->assertCreated()->json('channel');
        $form = '/api/v1/public/feedback/'.$qr['public_key'];
        $this->getJson($form)->assertJsonCount(1, 'branches')->assertJsonPath('branches.0.id', $branch);
        $this->postJson($form, $this->payload($other), $this->key())->assertCreated();
        $this->assertDatabaseHas('feedback', ['source' => 'qr', 'branch_id' => $branch, 'department_id' => $department]);
        $this->putJson('/api/v1/feedback-channels/'.$qr['id'], ['active' => false, 'retention_days' => 30])->assertOk();
        $this->getJson($form)->assertNotFound();

        $widget = [...$channel, 'kind' => 'widget', 'name' => 'Website'];
        $this->postJson('/api/v1/feedback-channels', [...$widget, 'website_origin' => 'https://example.test; frame-ancestors *'])
            ->assertUnprocessable()->assertJsonValidationErrors('website_origin');
        $saved = $this->postJson('/api/v1/feedback-channels', [...$widget, 'website_origin' => 'https://example.test'])
            ->assertCreated()->json('channel.public_key');
        $this->withoutVite()->get('/feedback/widget/'.$saved)->assertOk()
            ->assertHeader('Content-Security-Policy', 'frame-ancestors https://example.test');
        $this->postJson('/api/v1/public/feedback/'.$saved, $this->payload($branch), $this->key())->assertCreated();
        $this->assertDatabaseHas('feedback', ['source' => 'widget', 'branch_id' => $branch]);
    }

    public function test_inbox_is_scoped_and_bulk_actions_are_atomic(): void
    {
        $north = $this->branch('north');
        $south = $this->branch('south');
        $allowed = $this->department($north, 'Allowed');
        $sibling = $this->department($north, 'Sibling');
        $user = User::factory()->create();
        DB::table('staff_grants')->insert([
            'user_id' => $user->id, 'role' => 'department_head',
            'branch_id' => $north, 'department_id' => $allowed,
        ]);
        $this->signIn(User::factory()->create(['is_administrator' => true]));
        $first = $this->staffFeedback($north, $allowed);
        $duplicate = $this->staffFeedback($north, $allowed);
        $hidden = $this->staffFeedback($north, $sibling);
        $elsewhere = $this->staffFeedback($south, null);
        $this->signIn($user);

        $this->getJson('/api/v1/feedback?q=registration')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/feedback/'.$first)->assertJsonCount(1, 'data.duplicates')->assertJsonPath('data.duplicates.0.reference', $duplicate);
        $this->getJson('/api/v1/feedback/'.$hidden)->assertNotFound();
        $this->getJson('/api/v1/feedback/'.$elsewhere)->assertNotFound();
        $this->putJson('/api/v1/feedback/bulk', ['references' => [$first, $hidden], 'status' => 'reviewed'])->assertNotFound();
        $this->assertDatabaseHas('feedback', ['reference' => $first, 'status' => 'new']);
        $this->putJson('/api/v1/feedback/'.$first.'/triage', [
            'status' => 'reviewed', 'priority' => 'high', 'sentiment' => 'negative', 'department_id' => $sibling, 'service_category_id' => null,
        ])->assertForbidden();

        $this->postJson('/api/v1/feedback/'.$first.'/notes', ['note' => 'Synthetic internal note'])->assertCreated();
        $this->getJson('/api/v1/feedback/'.$first)->assertJsonPath('data.events.0.note', 'Synthetic internal note');
        $this->assertNotSame('Synthetic internal note', DB::table('feedback_events')->where('action', 'note')->value('note'));
        $this->putJson('/api/v1/feedback/bulk', ['references' => [$first, $duplicate], 'status' => 'reviewed'])->assertOk();
        $this->getJson('/api/v1/feedback?status=reviewed')->assertJsonCount(2, 'data');
    }

    public function test_retention_removes_expired_feedback_and_derived_records(): void
    {
        $branch = $this->branch('north');
        config(['feedback.retention_days.direct' => 1]);
        $reference = $this->postJson('/api/v1/public/feedback', $this->payload($branch), $this->key())->assertCreated()->json('reference');
        $this->assertGreaterThan(0, DB::table('feedback_search_terms')->count());
        $this->travel(2)->days();
        $this->signIn(User::factory()->create(['is_administrator' => true]));
        $this->getJson('/api/v1/feedback/'.$reference)->assertNotFound();
        $this->artisan('feedback:purge-expired')->assertExitCode(0);
        $this->assertDatabaseCount('feedback', 0);
        $this->assertDatabaseCount('feedback_events', 0);
        $this->assertDatabaseCount('feedback_search_terms', 0);
        $this->assertDatabaseCount('feedback_analyses', 0);
    }

    public function test_synthetic_reviews_are_disabled_by_default_and_never_use_external_data(): void
    {
        try {
            new SyntheticGoogleSource;
            $this->fail('Synthetic adapter must start disabled.');
        } catch (LogicException $failure) {
            $this->assertSame('Synthetic review adapter is disabled.', $failure->getMessage());
        }

        config(['feedback.synthetic_google_enabled' => true]);
        $adapter = new SyntheticGoogleSource;
        $result = app(FeedbackIntake::class)->store($adapter, $adapter->fixture($this->branch('north')), (string) Str::uuid());
        $this->assertTrue($result['created']);
        $this->assertDatabaseHas('feedback', ['source' => 'google_fixture', 'reference' => $result['reference']]);
        $this->assertDatabaseCount('feedback_analyses', 0);
    }

    public function test_staff_intake_can_create_one_case_with_multiple_department_tickets(): void
    {
        $branch = $this->branch('staff-follow-up');
        $first = $this->department($branch, 'First department');
        $second = $this->department($branch, 'Second department');
        $outside = $this->department($this->branch('out-of-scope'), 'Other department');
        $this->signIn(User::factory()->create(['is_administrator' => true]));
        $payload = [
            'branch_id' => $branch, 'department_id' => $first, 'source' => 'telephone',
            'language' => 'en', 'message' => 'Synthetic follow-up across departments.', 'rating' => 2,
        ];
        $path = '/api/v1/feedback/staff';
        $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson($path, $payload)->assertCreated();
        $this->assertDatabaseCount('cases', 0);
        $this->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson($path, [...$payload, 'create_case' => true, 'follow_up_department_ids' => [$outside]])
            ->assertUnprocessable();
        $this->assertDatabaseCount('feedback', 1);

        $this->withHeader('Idempotency-Key', (string) Str::uuid());
        $request = [...$payload, 'create_case' => true, 'follow_up_department_ids' => [$first, $second]];
        $reference = $this->postJson($path, $request)->assertCreated()->json('reference');
        $this->postJson($path, $request)->assertOk()->assertJsonPath('reference', $reference);
        $case = DB::table('cases')->first();
        $this->assertDatabaseCount('cases', 1);
        $this->assertDatabaseHas('feedback', ['reference' => $reference, 'priority' => 'high']);
        $this->assertSame('high', $case->priority);
        $this->assertSame(['high'], DB::table('tickets')->where('case_id', $case->id)->distinct()->pluck('priority')->all());
        $this->assertEqualsCanonicalizing([$first, $second], DB::table('tickets')->where('case_id', $case->id)->pluck('department_id')->all());
    }

    public function test_staff_mobile_number_is_optional_encrypted_and_contact_scoped(): void
    {
        $branch = $this->branch('mobile-contact');
        $department = $this->department($branch, 'Service desk');
        $this->signIn(User::factory()->create(['is_administrator' => true]));
        $payload = [
            'branch_id' => $branch, 'department_id' => $department, 'source' => 'manual',
            'language' => 'en', 'message' => 'Synthetic contact preference.',
        ];
        $path = '/api/v1/feedback/staff';
        $this->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson($path, [...$payload, 'contact_mobile' => 'invalid'])->assertUnprocessable();
        $reference = $this->postJson($path, [...$payload, 'contact_mobile' => '+1 (202) 555-0100'])
            ->assertCreated()->assertJsonMissingPath('contact_mobile')->json('reference');
        $detail = '/api/v1/feedback/'.$reference;
        $encrypted = DB::table('feedback')->where('reference', $reference)->value('contact_mobile');
        $this->assertSame('+12025550100', Crypt::decryptString($encrypted));
        $this->getJson($detail)->assertOk()->assertJsonPath('data.contact_mobile', '+12025550100');

        $staff = User::factory()->create();
        DB::table('staff_grants')->insert([
            'user_id' => $staff->id, 'branch_id' => $branch, 'department_id' => $department, 'role' => 'department_head',
        ]);
        $this->signIn($staff);
        $this->getJson($detail)->assertOk()->assertJsonPath('data.contact_mobile', null);
    }

    private function signIn(User $staff): void
    {
        $staff->forceFill(['two_factor_secret' => encrypt('synthetic'), 'two_factor_confirmed_at' => now()])->save();
        config(['sanctum.stateful' => ['localhost']]);
        app('auth')->forgetGuards();
        $this->actingAs($staff, 'web')->withHeader('Origin', 'http://localhost')
            ->withSession(['staff.mfa_fingerprint' => $staff->mfaFingerprint()]);
    }

    private function branch(string $code): int
    {
        return DB::table('branches')->insertGetId(['name' => ucfirst($code), 'code' => $code, 'timezone' => 'UTC']);
    }

    private function department(int $branch, string $name): int
    {
        return DB::table('departments')->insertGetId(['branch_id' => $branch, 'name' => $name, 'code' => Str::lower($name)]);
    }

    private function payload(int $branch): array
    {
        return [
            'branch_id' => $branch, 'message' => 'Synthetic feedback about registration delays.', 'language' => 'en',
            'rating' => 2, 'consent' => true, 'consent_version' => 'feedback-v1',
        ];
    }

    private function key(): array
    {
        return ['Idempotency-Key' => (string) Str::uuid()];
    }

    private function staffFeedback(int $branch, ?int $department): string
    {
        return $this->postJson('/api/v1/feedback/staff', [
            ...$this->payload($branch), 'source' => 'telephone', 'department_id' => $department,
        ], $this->key())->assertCreated()->json('reference');
    }
}
