<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Feedback\FeedbackIntake;
use App\Modules\Feedback\FirstPartyFeedbackSource;
use App\Modules\Intelligence\LanguageRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class ResolutionTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_rework_preserves_versions_and_requires_independent_privacy_review(): void
    {
        [$author, $reviewer, $case] = $this->setupCase();
        $this->draft($case, 'public', 'Patient ID 12345678')->assertCreated();
        $unsafe = $this->responseId($case, 'public');
        $this->advance($case, $unsafe, 'submit')->assertUnprocessable();
        $this->draft($case, 'public', 'Thank you for bringing the delay to our attention.', 1)->assertCreated();
        $first = $this->responseId($case, 'public');
        $this->draft($case, 'public', 'Stale edit', 1)->assertConflict();
        $this->advance($case, $first, 'submit')->assertOk();
        $this->advance($case, $first, 'approve', ['privacy_confirmed' => true])->assertForbidden();
        $this->getJson('/api/v1/cases?response_review=1')->assertJsonCount(0, 'data');
        $this->signIn($reviewer);
        $this->getJson('/api/v1/cases?response_review=1')->assertJsonPath('data.0.reference', basename($case));
        $this->advance($case, $first, 'approve')->assertUnprocessable();
        $this->advance($case, $first, 'return', ['reason' => 'Address the service step.'])->assertOk();
        $this->signIn($author);
        $this->draft($case, 'public', 'We reviewed the service process and updated our handover.', 2)->assertCreated();
        $last = $this->responseId($case, 'public');
        $this->advance($case, $first, 'submit')->assertConflict();
        $this->advance($case, $last, 'submit')->assertOk();
        $this->putJson($case, ['status' => 'closed', 'owner_id' => $author->id, 'reason' => 'Case completed'])->assertConflict();
        $this->signIn($reviewer);
        $this->advance($case, $last, 'approve', ['privacy_confirmed' => true])->assertOk();
        $this->advance($case, $last, 'publish')->assertOk();
        $this->advance($case, $last, 'publish')->assertConflict();
        $this->getJson($case.'/resolution-preview')->assertExactJson(['messages' => []]);
        $this->getJson($case.'/responses')->assertJsonPath('versions.0.state', 'release_ready')->assertJsonPath('versions.1.history.2.reason', 'Address the service step.');
        $body = DB::table('case_responses')->find($last)->body;
        $this->assertSame('We reviewed the service process and updated our handover.', Crypt::decryptString($body));
        $this->assertStringNotContainsString('handover', $body);
    }

    public function test_bilingual_draft_starters_use_only_authorised_reviewed_topics_and_never_persist(): void
    {
        [, , $path] = $this->setupCase();
        $case = DB::table('cases')->where('reference', basename($path))->first();
        $result = app(FeedbackIntake::class)->store(new FirstPartyFeedbackSource('manual', 'draft-test'), [
            'branch_id' => $case->branch_id, 'message' => 'Synthetic private canary detail', 'language' => 'ta',
        ], (string) Str::uuid());
        $feedback = DB::table('feedback')->where('reference', $result['reference'])->value('id');
        DB::table('cases')->where('id', $case->id)->update(['feedback_id' => $feedback]);
        $review = [
            'decision' => 'accepted',
            'aspects' => [['topic' => 'billing', 'sentiment' => 'negative'], ['topic' => 'safety', 'sentiment' => 'negative']],
            'reason' => 'Synthetic reviewer-only canary',
        ];
        DB::table('feedback_analyses')->where('feedback_id', $feedback)
            ->update(['state' => 'reviewed', 'review' => Crypt::encryptString(json_encode($review, JSON_THROW_ON_ERROR))]);
        $suggest = $path.'/response-suggestion';
        $this->getJson($suggest.'?audience=private&locale=ta')->assertOk()->assertExactJson([
            'body' => config('response_drafting.acknowledgements.billing.ta'), 'basis' => 'reviewed_feedback',
        ])->assertDontSee('canary');
        $this->getJson($suggest.'?audience=public&locale=en')->assertOk()->assertExactJson([
            'body' => config('response_drafting.greeting.en'), 'basis' => 'generic',
        ]);
        $this->getJson($suggest.'?audience=private&locale=invalid')->assertUnprocessable();
        DB::table('feedback_analyses')->where('feedback_id', $feedback)
            ->update(['review' => Crypt::encryptString(json_encode([...$review, 'decision' => 'dismissed'], JSON_THROW_ON_ERROR))]);
        $this->getJson($suggest.'?audience=private&locale=en')->assertOk()->assertJsonPath('basis', 'generic');
        config(['feedback_ai.local_writing_enabled' => true]);
        Http::fake(['http://ai:8000/v1/write' => Http::response(['text' => 'Thank you for taking the time to share feedback.'], 200, ['X-Yaandu-Rule-Version' => app(LanguageRules::class)->version()])]);
        $this->getJson($suggest.'?audience=public&locale=en&mode=model')->assertOk()
            ->assertJsonPath('basis', 'local_model');
        Http::assertSent(fn ($request) => $request->data() === [
            'task' => 'draft', 'locale' => 'en', 'text' => config('response_drafting.greeting.en'),
        ]);
        $this->assertDatabaseCount('case_responses', 0);
        $this->assertDatabaseCount('case_response_events', 0);

        $this->signIn(User::factory()->create());
        $this->getJson($suggest.'?audience=private&locale=en')->assertNotFound();
    }

    public function test_private_projection_requires_release_and_excludes_internal_data(): void
    {
        [$author, $reviewer, $case, $ticket] = $this->setupCase('urgent');
        $this->draft($case, 'private', 'Your request was reviewed.')->assertCreated();
        $private = $this->responseId($case, 'private');
        $this->advance($case, $private, 'submit')->assertOk();
        $this->postJson($ticket.'/comments', ['comment' => 'Synthetic internal note'])->assertCreated();
        $this->postJson($ticket.'/transition', ['status' => 'in_progress'])->assertOk();
        $this->submitTicket($ticket, [(string) Str::ulid()])->assertUnprocessable();
        $this->submitTicket($ticket)->assertOk();
        $this->postJson($ticket.'/transition', ['status' => 'resolved'])->assertForbidden();
        $this->signIn($reviewer);
        $this->advance($case, $private, 'approve')->assertOk();
        $this->getJson($case.'/resolution-preview')->assertExactJson(['messages' => []]);
        $this->advance($case, $private, 'publish')->assertConflict();
        $this->postJson($ticket.'/transition', ['status' => 'resolved'])->assertOk();
        $this->advance($case, $private, 'publish')->assertConflict();

        $ticketId = DB::table('tickets')->where('reference', basename($ticket))->value('id');
        $attachment = strtoupper((string) Str::ulid());
        DB::table('ticket_attachments')->insert([
            'ticket_id' => $ticketId, 'uploaded_by' => $author->id, 'reference' => $attachment,
            'storage_path' => 'synthetic-evidence', 'name' => encrypt('evidence.txt'), 'bytes' => 20, 'scanned_at' => now(),
        ]);
        $this->postJson($ticket.'/transition', ['status' => 'in_progress', 'reason' => 'Review corrective evidence'])->assertOk();
        $this->signIn($author);
        $this->submitTicket($ticket, [$attachment])->assertOk();
        $this->signIn($reviewer);
        $this->getJson($ticket)->assertJsonPath('data.verification_evidence.0', $attachment);
        $this->postJson($ticket.'/transition', ['status' => 'resolved'])->assertOk();
        $this->advance($case, $private, 'publish')->assertOk();
        $this->getJson($case.'/resolution-preview')->assertJsonStructure(['messages' => [['message', 'version', 'published_at']]])
            ->assertJsonPath('messages.0.message', 'Your request was reviewed.')->assertDontSee('Synthetic internal note')->assertDontSee($attachment);
        $this->draft($case, 'private', 'Unreleased follow-up.', 1)->assertCreated();
        $this->getJson($case.'/resolution-preview')->assertJsonCount(1, 'messages')->assertDontSee('Unreleased follow-up');

        $outsider = User::factory()->create();
        $otherBranch = DB::table('branches')->insertGetId(['name' => 'West', 'code' => 'west', 'timezone' => 'UTC']);
        DB::table('staff_grants')->insert(['user_id' => $outsider->id, 'role' => 'branch_manager', 'branch_id' => $otherBranch]);
        $this->signIn($outsider);
        $this->getJson($case.'/resolution-preview')->assertNotFound();
        $this->getJson($case.'/responses')->assertNotFound();
        $this->getJson('/api/v1/cases?response_review=1')->assertJsonCount(0, 'data');
        $this->advance($case, $private, 'publish')->assertNotFound();
    }

    private function setupCase(?string $priority = null): array
    {
        $branch = DB::table('branches')->insertGetId(['name' => 'North', 'code' => 'north', 'timezone' => 'UTC']);
        $department = DB::table('departments')->insertGetId(['branch_id' => $branch, 'name' => 'Billing', 'code' => 'billing']);
        $author = User::factory()->create(['is_administrator' => true]);
        $reviewer = User::factory()->create();
        DB::table('staff_grants')->insert(['user_id' => $reviewer->id, 'role' => 'branch_manager', 'branch_id' => $branch]);
        $this->signIn($author);
        $tickets = $priority === null ? [] : [[
            'title' => 'Synthetic corrective action', 'department_id' => $department, 'priority' => $priority, 'mandatory' => true, 'assignment' => 'unassigned',
        ]];
        $reference = $this->postJson('/api/v1/cases', [
            'branch_id' => $branch, 'title' => 'Synthetic resolution', 'priority' => $priority ?? 'normal', 'tickets' => $tickets,
        ])->assertCreated()->json('reference');
        $case = '/api/v1/cases/'.$reference;
        $ticket = $priority === null ? null : '/api/v1/tickets/'.$this->getJson($case)->assertOk()->json('data.tickets.0.reference');

        return [$author, $reviewer, $case, $ticket];
    }

    private function draft(string $case, string $audience, string $body, int $base = 0)
    {
        return $this->postJson($case.'/responses', ['audience' => $audience, 'body' => $body, 'base_version' => $base]);
    }

    private function responseId(string $case, string $audience): int
    {
        return collect($this->getJson($case.'/responses')->assertOk()->json('versions'))->firstWhere('audience', $audience)['id'];
    }

    private function advance(string $case, int $response, string $action, array $extra = [])
    {
        return $this->putJson($case.'/responses/'.$response, ['action' => $action, ...$extra]);
    }

    private function submitTicket(string $ticket, array $evidence = [])
    {
        return $this->postJson($ticket.'/transition', ['status' => 'pending_verification', 'resolution_summary' => 'Synthetic corrective measure', 'evidence' => $evidence]);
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
