<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Cases\CaseActivity;
use App\Modules\Cases\EvidenceScanner;
use App\Modules\Feedback\FeedbackIntake;
use App\Modules\Feedback\FirstPartyFeedbackSource;
use App\Modules\Intelligence\AnalyzeFeedback;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CaseworkTest extends TestCase
{
    use RefreshDatabase;

    public function test_case_cannot_close_until_required_tickets_and_dependencies_are_resolved(): void
    {
        [$branch, $billing, $insurance] = $this->organisation();
        $admin = User::factory()->create(['is_administrator' => true]);
        $this->signIn($admin);
        $case = $this->createCase($branch, [$this->ticket($billing), $this->ticket($insurance)]);
        $detail = $this->getJson('/api/v1/cases/'.$case)->assertOk()->assertJsonCount(2, 'data.tickets')->json('data');
        $first = $detail['tickets'][0]['reference'];
        $second = $detail['tickets'][1]['reference'];
        $caseUrl = '/api/v1/cases/'.$case;
        $close = ['status' => 'closed', 'owner_id' => $admin->id, 'reason' => 'Operations work complete'];
        $this->putJson($caseUrl, $close)->assertConflict();
        $this->postJson("/api/v1/tickets/$second/dependencies", ['depends_on' => $first])->assertOk();
        $this->postJson("/api/v1/tickets/$first/dependencies", ['depends_on' => $second])->assertConflict();

        $this->submitForVerification($second);
        $this->transition($second, 'resolved')->assertConflict();
        $this->submitForVerification($first);
        $this->transition($first, 'resolved')->assertOk();
        $this->putJson($caseUrl, $close)->assertConflict();
        $this->transition($second, 'resolved')->assertOk();
        $this->putJson($caseUrl, $close)->assertOk();
        $this->getJson($caseUrl)->assertJsonPath('data.status', 'closed');

        $this->transition($first, 'in_progress', ['reason' => 'Repeat verification'])->assertConflict();
        $this->transition($second, 'in_progress', ['reason' => 'Repeat verification'])->assertOk();
        $this->getJson($caseUrl)->assertJsonPath('data.status', 'open');
    }

    public function test_high_risk_verification_requires_an_independent_reviewer(): void
    {
        [$branch, $billing] = $this->organisation();
        $admin = User::factory()->create(['is_administrator' => true]);
        $reviewer = User::factory()->create();
        $this->grant($reviewer, 'quality_assurance_manager', $branch, $billing);
        $this->signIn($admin);
        $case = $this->createCase($branch, [[...$this->ticket($billing), 'priority' => 'urgent']]);
        $ticket = $this->getJson('/api/v1/cases/'.$case)->json('data.tickets.0.reference');
        $this->submitForVerification($ticket);
        $this->transition($ticket, 'resolved')->assertForbidden();
        $this->signIn($reviewer);
        $this->transition($ticket, 'resolved')->assertOk();
    }

    public function test_a02_department_staff_cannot_see_siblings_or_transfer_outside_departments(): void
    {
        [$branch, $billing, $insurance] = $this->organisation();
        $this->signIn(User::factory()->create(['is_administrator' => true]));
        $case = $this->createCase($branch, [$this->ticket($billing), $this->ticket($insurance)]);
        $tickets = $this->getJson('/api/v1/cases/'.$case)->json('data.tickets');
        $worker = User::factory()->create();
        $this->grant($worker, 'department_head', $branch, $billing);
        $this->signIn($worker);

        $this->getJson('/api/v1/cases/'.$case)->assertNotFound();
        $this->getJson('/api/v1/cases?mine=1&status=open')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/tickets?active=1')->assertJsonCount(1, 'data')->assertJsonPath('data.0.reference', $tickets[0]['reference']);
        $this->getJson('/api/v1/tickets')->assertJsonCount(1, 'data');
        $executive = User::factory()->create();
        $this->grant($executive, 'department_executive', $branch, $billing);
        DB::table('tickets')->where('reference', $tickets[0]['reference'])->update(['assignee_id' => $executive->id]);
        $this->signIn($executive);
        $this->getJson('/api/v1/tickets')->assertJsonCount(1, 'data')->assertDontSee($tickets[1]['reference']);
        $response = $this->putJson('/api/v1/tickets/'.$tickets[1]['reference'].'/investigation', ['investigation' => 'Synthetic cross-department attempt'])
            ->assertNotFound()->assertDontSee($tickets[1]['reference'])->assertHeaderMissing('Content-Disposition');
        $this->assertSame($response->json(), $this->putJson('/api/v1/tickets/'.Str::ulid().'/investigation',
            ['investigation' => 'Synthetic cross-department attempt'])->assertNotFound()->json());
        $this->signIn($worker);
        $this->getJson('/api/v1/tickets/'.$tickets[1]['reference'])->assertNotFound();
        $this->getJson('/api/v1/tickets/'.$tickets[0]['reference'])->assertJsonPath('data.can_view_case', false);
        $this->putJson('/api/v1/tickets/'.$tickets[0]['reference'].'/assignment', [
            'department_id' => $insurance, 'assignment' => 'manual', 'assignee_id' => $worker->id, 'reason' => 'Synthetic transfer',
        ])->assertForbidden();
    }

    public function test_a02_case_view_does_not_grant_ticket_activity_or_recognition_scope(): void
    {
        [$branch, $billing] = $this->organisation();
        $admin = User::factory()->create(['is_administrator' => true]);
        $this->signIn($admin);
        $reference = $this->createCase($branch, [$this->ticket($billing)]);
        $case = DB::table('cases')->where('reference', $reference)->value('id');
        $ticket = DB::table('tickets')->where('case_id', $case)->value('reference');
        app(CaseActivity::class)->record($case, null, $admin->id, 'ticket_routing_rejected', ['ticket_reference' => $ticket]);
        DB::table('case_recognition_recommendations')->insert([
            'case_id' => $case, 'department_id' => $billing, 'topic' => 'Synthetic excluded recognition', 'created_at' => now(),
        ]);
        $key = 'custom_'.strtolower((string) Str::ulid());
        DB::table('custom_staff_roles')->insert([
            'key' => $key, 'name' => 'Synthetic case-only viewer', 'scope' => 'branch',
            'permissions' => json_encode(['case.view'], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $viewer = User::factory()->create();
        $this->grant($viewer, $key, $branch);
        $this->signIn($viewer);
        $this->getJson('/api/v1/cases/'.$reference)->assertOk()
            ->assertJsonCount(0, 'data.tickets')->assertJsonCount(0, 'data.recognition')
            ->assertDontSee($ticket)->assertDontSee('Synthetic excluded recognition');
    }

    public function test_assignment_uses_round_robin_then_default_and_backup(): void
    {
        [$branch, $billing] = $this->organisation();
        $admin = User::factory()->create(['is_administrator' => true]);
        $first = User::factory()->create();
        $second = User::factory()->create();
        $this->grant($first, 'department_executive', $branch, $billing);
        $this->grant($second, 'department_executive', $branch, $billing);
        $this->signIn($admin);
        $rules = '/api/v1/ticket-assignment/'.$billing;
        $this->putJson($rules, ['strategy' => 'round_robin', 'default_user_id' => null, 'backup_user_id' => null])->assertOk();
        $firstCase = $this->createCase($branch, [$this->ticket($billing), $this->ticket($billing)]);
        $ids = DB::table('tickets')->join('cases', 'cases.id', '=', 'tickets.case_id')->where('cases.reference', $firstCase)
            ->orderBy('tickets.id')->pluck('assignee_id')->all();
        $this->assertSame([$first->id, $second->id], $ids);
        $this->putJson($rules, ['strategy' => 'workload', 'default_user_id' => $first->id, 'backup_user_id' => $second->id])->assertOk();
        $first->forceFill(['active' => false])->save();
        $secondCase = $this->createCase($branch, [$this->ticket($billing)]);
        $reference = $this->getJson('/api/v1/cases/'.$secondCase)->json('data.tickets.0.reference');
        $this->assertDatabaseHas('tickets', ['reference' => $reference, 'assignee_id' => $second->id]);
        $this->signIn($second);
        $this->getJson('/api/v1/tickets')->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/tickets/'.DB::table('tickets')->where('assignee_id', $first->id)->value('reference'))->assertNotFound();
        $this->postJson('/api/v1/tickets/'.$reference.'/assignment/reject', ['reason' => 'Synthetic availability conflict'])->assertOk();
        $this->assertDatabaseHas('tickets', ['reference' => $reference, 'assignee_id' => null]);
        $this->getJson('/api/v1/tickets/'.$reference)->assertNotFound();
    }

    public function test_reviewed_aspects_can_create_two_tickets_and_one_recognition(): void
    {
        [$branch, $billing, $insurance] = $this->organisation();
        $registration = DB::table('departments')->insertGetId(['branch_id' => $branch, 'name' => 'Outpatient', 'code' => 'outpatient']);
        DB::table('service_categories')->insert(['branch_id' => $branch, 'department_id' => $registration, 'service' => 'Consultation', 'category' => 'Doctor communication']);
        config(['feedback_ai.use_service' => false]);
        $feedback = app(FeedbackIntake::class)->store(new FirstPartyFeedbackSource('manual', 'casework-test'), [
            'branch_id' => $branch, 'language' => 'en', 'message' => 'The doctor was helpful. Billing was delayed. Insurance was delayed.',
        ], (string) Str::uuid())['reference'];
        app()->call([new AnalyzeFeedback(DB::table('feedback_analyses')->value('id')), 'handle']);

        $this->signIn(User::factory()->create(['is_administrator' => true]));
        $record = $this->getJson('/api/v1/feedback-analysis/'.$feedback)->assertOk()->json('data');
        $result = $record['recommendation'];
        $this->assertCount(3, $result['aspects']);
        $this->putJson('/api/v1/feedback-analysis/'.$feedback.'/review', [
            'revision' => 0, 'decision' => 'accepted', 'sentiment' => $result['sentiment'],
            'priority' => $result['priority'], 'aspects' => $result['aspects'],
        ])->assertOk();
        $response = $this->getJson('/api/v1/cases/suggestions/'.$feedback)
            ->assertJsonCount(2, 'tickets')->assertJsonPath('recognition_count', 1)->json();
        $reviewId = DB::table('feedback_analysis_reviews')->value('id');
        $this->assertSame($reviewId, $response['source_review_id']);
        $this->assertEqualsCanonicalizing([$billing, $insurance], array_column($response['tickets'], 'department_id'));
        $tickets = array_map(fn (array $aspect): array => [
            ...$this->ticket($aspect['department_id']), 'source_aspect_index' => $aspect['source_aspect_index'],
        ], $response['tickets']);
        $input = [
            'feedback_reference' => $feedback, 'include_recognition' => true, 'source_review_id' => $reviewId,
        ];
        $this->postJson('/api/v1/cases', [
            ...$input, 'source_review_id' => $reviewId + 1, 'branch_id' => $branch,
            'title' => 'Synthetic stale draft', 'priority' => 'normal', 'tickets' => $tickets,
        ])->assertConflict();
        $this->postJson('/api/v1/cases', [
            ...$input, 'branch_id' => $branch, 'title' => 'Synthetic invalid draft', 'priority' => 'normal',
            'tickets' => [[...$tickets[0], 'source_aspect_index' => 0]],
        ])->assertUnprocessable();
        $this->assertDatabaseCount('cases', 0);

        $case = $this->createCase($branch, $tickets, $input);
        foreach ($tickets as $ticket) {
            $this->assertDatabaseHas('tickets', [
                'department_id' => $ticket['department_id'], 'source_review_id' => $reviewId,
                'source_aspect_index' => $ticket['source_aspect_index'],
            ]);
        }
        $this->assertDatabaseHas('case_recognition_recommendations', [
            'source_review_id' => $reviewId, 'source_aspect_index' => 0,
        ]);
        $this->putJson('/api/v1/feedback-analysis/'.$feedback.'/review', [
            'revision' => 1, 'decision' => 'accepted', 'sentiment' => $result['sentiment'],
            'priority' => $result['priority'], 'aspects' => $result['aspects'],
        ])->assertOk();
        $this->assertSame(2, DB::table('tickets')->where('source_review_id', $reviewId)->count());
        $duplicate = ['branch_id' => $branch, 'title' => 'Another case', 'priority' => 'normal', 'tickets' => [], 'feedback_reference' => $feedback];
        $this->postJson('/api/v1/cases', $duplicate)->assertConflict();
        $this->getJson('/api/v1/cases/'.$case)->assertJsonCount(2, 'data.tickets')->assertJsonCount(1, 'data.recognition');
        DB::table('feedback')->where('reference', $feedback)->update(['expires_at' => now()->subMinute()]);
        $this->artisan('feedback:purge-expired')->assertSuccessful();
        $this->assertDatabaseCount('feedback_analysis_reviews', 0);
        $this->assertSame(2, DB::table('tickets')->whereNull('source_review_id')->count());
        $this->assertDatabaseHas('case_recognition_recommendations', ['source_review_id' => null]);
    }

    public function test_a02_evidence_requires_a_current_recipient_bound_signature_and_scope(): void
    {
        [$branch, $billing, $insurance] = $this->organisation();
        $this->signIn(User::factory()->create(['is_administrator' => true]));
        $case = $this->createCase($branch, [$this->ticket($billing)]);
        $ticket = $this->getJson('/api/v1/cases/'.$case)->json('data.tickets.0.reference');
        $url = '/api/v1/tickets/'.$ticket.'/attachments';
        Storage::fake('case_evidence');
        config(['casework.evidence_scanner_enabled' => true]);

        $scanner = new class implements EvidenceScanner
        {
            public bool $result = false;

            public function clean(string $contents): bool
            {
                return $this->result;
            }
        };
        $this->app->instance(EvidenceScanner::class, $scanner);
        $file = fn () => UploadedFile::fake()->createWithContent('evidence.txt', 'Synthetic private evidence');
        $this->post($url, ['file' => $file()], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonPath('message', 'The file did not pass the security scan.');
        $this->assertDatabaseCount('ticket_attachments', 0);

        $scanner->result = true;
        $this->post($url, ['file' => $file()], ['Accept' => 'application/json'])->assertCreated();
        $row = DB::table('ticket_attachments')->first();
        $this->assertStringNotContainsString('Synthetic private evidence', Storage::disk('case_evidence')->get($row->storage_path));
        $this->getJson($url.'/'.$row->reference.'/download')->assertForbidden();
        $link = $this->getJson($url.'/'.$row->reference.'/link')->assertOk()->json('url');
        $this->assertSame('Synthetic private evidence', $this->get($link)->assertOk()->streamedContent());

        $other = User::factory()->create();
        $this->grant($other, 'department_head', $branch, $insurance);
        $this->signIn($other);
        $this->getJson($link)->assertNotFound();

        $this->grant($other, 'department_head', $branch, $billing);
        $this->getJson($link)->assertNotFound()->assertHeaderMissing('Content-Disposition')->assertDontSee('evidence.txt');
        $ownLink = $this->getJson($url.'/'.$row->reference.'/link')->assertOk()->json('url');
        $this->getJson($ownLink)->assertOk();
        $this->getJson($ownLink.'&tampered=1')->assertForbidden()->assertHeaderMissing('Content-Disposition');
        $this->travel(6)->minutes();
        $this->getJson($ownLink)->assertForbidden()->assertHeaderMissing('Content-Disposition');
        $this->travelBack();
        DB::table('staff_grants')->where('user_id', $other->id)->where('department_id', $billing)
            ->update(['revoked_at' => now()]);
        $this->getJson($ownLink)->assertNotFound();
        $this->getJson('/api/v1/tickets/'.$ticket)->assertNotFound();
        $this->transition($ticket, 'in_progress')->assertNotFound();
    }

    public function test_batch_is_atomic_and_escalations_are_scoped_before_paging(): void
    {
        [$branch, $one, $two] = $this->organisation();
        $admin = User::factory()->create(['is_administrator' => true]);
        $this->signIn($admin);
        $case = $this->createCase($branch, [$this->ticket($one), $this->ticket($two)]);
        $tickets = DB::table('tickets')->orderBy('id')->get();
        $target = User::factory()->create();
        $this->grant($target, 'department_executive', $branch, $one);
        $data = ['references' => $tickets->pluck('reference')->all(), 'department_id' => $one,
            'assignee_id' => $target->id, 'reason' => 'Coverage'];
        $this->putJson('/api/v1/tickets/bulk-assignment', $data)->assertConflict();
        $this->assertDatabaseMissing('tickets', ['assignee_id' => $target->id]);
        $data['references'] = [$tickets[0]->reference];
        $this->putJson('/api/v1/tickets/bulk-assignment', $data)->assertOk()->assertJsonPath('assigned', 1);
        $this->assertDatabaseHas('tickets', ['id' => $tickets[0]->id, 'assignee_id' => $target->id]);
        DB::table('ticket_sla_timers')->update(['due_at' => now()->addDay()]);
        $timer = DB::table('ticket_sla_timers')->where('ticket_id', $tickets[0]->id)->firstOrFail();
        DB::table('ticket_sla_timers')->where('id', $timer->id)->update(['due_at' => now()->addHour()]);
        $this->getJson('/api/v1/tickets?escalations=1&per_page=1')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.reference', $tickets[0]->reference);
        $route = '/api/v1/tickets/'.$tickets[0]->reference.'/escalate';
        User::factory()->create(['is_administrator' => true]);
        $this->postJson($route, ['reason' => 'Review needed'])->assertOk();
        $this->postJson($route, ['reason' => 'Review needed'])->assertConflict();
        $this->signIn($target);
        $this->postJson($route, ['reason' => 'Out of scope'])->assertForbidden();
        $this->putJson('/api/v1/tickets/bulk-assignment', $data)->assertForbidden();
    }

    private function organisation(): array
    {
        $branch = DB::table('branches')->insertGetId(['name' => 'North', 'code' => 'north', 'timezone' => 'UTC']);
        $billing = DB::table('departments')->insertGetId(['branch_id' => $branch, 'name' => 'Billing', 'code' => 'billing']);
        $insurance = DB::table('departments')->insertGetId(['branch_id' => $branch, 'name' => 'Insurance', 'code' => 'insurance']);

        return [$branch, $billing, $insurance];
    }

    private function ticket(int $department): array
    {
        return ['title' => 'Synthetic ticket '.$department, 'department_id' => $department, 'priority' => 'normal', 'mandatory' => true, 'assignment' => 'automatic'];
    }

    private function createCase(int $branch, array $tickets, array $extra = []): string
    {
        return $this->postJson('/api/v1/cases', [
            'branch_id' => $branch, 'title' => 'Synthetic case', 'priority' => 'normal', 'tickets' => $tickets, ...$extra,
        ])->assertCreated()->json('reference');
    }

    private function submitForVerification(string $reference): void
    {
        $this->transition($reference, 'in_progress')->assertOk();
        $this->transition($reference, 'pending_verification', ['resolution_summary' => 'Synthetic action carried out'])->assertOk();
    }

    private function transition(string $reference, string $status, array $extra = [])
    {
        return $this->postJson('/api/v1/tickets/'.$reference.'/transition', ['status' => $status, ...$extra]);
    }

    private function grant(User $user, string $role, int $branch, ?int $department = null): void
    {
        DB::table('staff_grants')->insert([
            'user_id' => $user->id, 'role' => $role, 'branch_id' => $branch, 'department_id' => $department,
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
