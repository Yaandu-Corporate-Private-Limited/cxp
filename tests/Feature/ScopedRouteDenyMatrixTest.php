<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ScopedRouteDenyMatrixTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('scopedRoutes')]
    public function test_guest_cannot_dispatch_scoped_registry_route(string $method, string $template): void
    {
        $this->assertDenied($this->json($method, self::path($template)), 401);
    }

    #[DataProvider('authenticatedRoutes')]
    public function test_staff_cannot_access_seeded_out_of_scope_resources(string $method, string $template): void
    {
        $entry = self::resourceFixtures()[$method.' '.$template];

        [$branch, $department] = $this->location('target');
        [$otherBranch, $otherDepartment] = $this->location('other');
        $owner = User::factory()->create();
        DB::table('staff_grants')->insert(['user_id' => $owner->id, 'role' => 'branch_manager', 'branch_id' => $branch]);
        $caseReference = (string) Str::ulid();
        $ticketReference = (string) Str::ulid();
        $feedbackReference = (string) Str::ulid();
        $feedback = DB::table('feedback')->insertGetId([
            'branch_id' => $branch, 'department_id' => $department, 'reference' => $feedbackReference,
            'source' => 'staff', 'language' => 'en', 'message' => encrypt('Synthetic protected feedback', false),
            'duplicate_fingerprint' => str_repeat('a', 64), 'idempotency_scope' => 'matrix',
            'idempotency_hash' => str_repeat('b', 64), 'request_hash' => str_repeat('c', 64), 'expires_at' => now()->addDay(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $case = DB::table('cases')->insertGetId([
            'feedback_id' => $feedback, 'branch_id' => $branch, 'owner_id' => $owner->id, 'reference' => $caseReference, 'title' => 'Synthetic protected case', 'routing_decision' => 'routed',
        ]);
        $ticket = DB::table('tickets')->insertGetId([
            'case_id' => $case, 'branch_id' => $branch, 'department_id' => $department,
            'reference' => $ticketReference, 'title' => 'Synthetic protected ticket',
            'assignee_id' => $owner->id, 'routing_decision' => 'routed',
        ]);

        $attachment = (string) Str::ulid();
        $filename = 'Synthetic protected file.txt';
        DB::table('feedback_attachments')->insert([
            'feedback_id' => $feedback, 'name' => encrypt($filename, false),
            'bytes' => 4, 'contents' => encrypt(base64_encode('test'), false),
        ]);
        DB::table('ticket_attachments')->insert([
            'ticket_id' => $ticket, 'uploaded_by' => $owner->id, 'reference' => $attachment,
            'storage_path' => $attachment.'.encrypted', 'name' => encrypt($filename, false), 'bytes' => 4, 'scanned_at' => now(),
        ]);

        Storage::fake('case_evidence')->put($attachment.'.encrypted', encrypt('test', false));
        config(['casework.evidence_scanner_enabled' => true]);

        $requiredReference = (string) Str::ulid();
        if (str_contains($template, '/dependencies')) {
            $required = DB::table('tickets')->insertGetId([
                'case_id' => $case, 'branch_id' => $branch, 'department_id' => $department,
                'reference' => $requiredReference, 'title' => 'Synthetic prerequisite',
            ]);
            if ($method === 'DELETE') {
                DB::table('ticket_dependencies')->insert(['case_id' => $case, 'ticket_id' => $ticket, 'depends_on_id' => $required]);
            }
        }

        $values = ['collection' => null, 'feedback' => $feedbackReference, 'case' => $caseReference, 'ticket' => $ticketReference, 'branch' => (string) $branch, 'department' => (string) $department];
        [$resource, $payload] = $entry;
        $payload = array_replace($payload, array_intersect_key([
            'references' => [$ticketReference], 'owner_id' => $owner->id, 'department_id' => $department, 'depends_on' => $requiredReference,
        ], $payload));
        $url = self::path(strtr($template, ['{attachment}' => $attachment, '{required}' => $requiredReference]), $values[$resource]);
        $neighbor = DB::table('departments')->insertGetId(['branch_id' => $branch, 'name' => 'Synthetic neighbor', 'code' => 'neighbor']);
        $send = function (User $actor) use ($method, $template, $feedbackReference, $ticketReference, $attachment, $url, $payload): TestResponse {
            $actor->forceFill(['two_factor_secret' => encrypt('synthetic'), 'two_factor_confirmed_at' => now()])->save();
            config(['sanctum.stateful' => ['localhost']]);
            app('auth')->forgetGuards();
            $this->actingAs($actor, 'web')->withHeader('Origin', 'http://localhost')
                ->withSession(['staff.mfa_fingerprint' => $actor->mfaFingerprint()]);
            $requestUrl = match ($template) {
                'api/v1/feedback/{reference}/attachment/download' => URL::temporarySignedRoute(
                    'feedback.attachment.download', now()->addMinutes(5),
                    ['reference' => $feedbackReference, 'recipient' => $actor->id], absolute: false,
                ),
                'api/v1/tickets/{reference}/attachments/{attachment}/download' => URL::temporarySignedRoute(
                    'casework.evidence.download', now()->addMinutes(5),
                    ['reference' => $ticketReference, 'attachment' => $attachment, 'recipient' => $actor->id], absolute: false,
                ),
                default => $url,
            };

            return $this->json($method, $requestUrl, $payload);
        };

        // Restore the exact fixture before exercising the same request as other actors.
        DB::beginTransaction();
        try {
            $control = $send($owner);
            match ("$method $template") {
                'POST api/v1/tickets/{reference}/attachments' => $control->assertUnprocessable()->assertJsonValidationErrors('file'),
                'GET api/v1/cases/{reference}/response-suggestion' => $control->assertUnprocessable()->assertJsonValidationErrors(['audience', 'locale']),
                'POST api/v1/tickets/{reference}/comments' => $control->assertCreated(),
                default => $control->assertOk(),
            };
            match ($template) {
                'api/v1/cases' => $control->assertJsonCount(1, 'data')->assertJsonPath('data.0.reference', $caseReference),
                'api/v1/tickets' => $control->assertJsonCount(1, 'data')->assertJsonPath('data.0.reference', $ticketReference),
                'api/v1/feedback' => $control->assertJsonCount(1, 'data')->assertJsonPath('data.0.reference', $feedbackReference),
                'api/v1/feedback/{reference}/attachment/download',
                'api/v1/tickets/{reference}/attachments/{attachment}/download' => $control->assertDownload($filename),
                default => null,
            };
        } finally {
            DB::rollBack();
        }

        foreach ([
            [null, $otherBranch, null],
            ['branch_manager', $otherBranch, null],
            ['department_executive', $otherBranch, $otherDepartment],
            ['department_executive', $branch, $neighbor],
        ] as [$role, $grantBranch, $grantDepartment]) {
            // Branch directory and case creation options are branch-level projections.
            if ($grantBranch === $branch && $resource === 'branch') {
                continue;
            }
            $actor = User::factory()->create();
            if ($role !== null) {
                DB::table('staff_grants')->insert([
                    'user_id' => $actor->id, 'role' => $role, 'branch_id' => $grantBranch,
                    'department_id' => $grantDepartment,
                ]);
            }
            $result = $send($actor);
            if ($resource === 'collection' && $result->status() === 200) {
                $result->assertJsonCount(0, 'data')->assertJsonPath('has_more', false)->assertJsonMissingPath('total');
            } else {
                $this->assertContains($result->status(), [403, 404], "$method $template ($role)");
                $this->assertDenied($result, $result->status());
            }
            $result->assertDontSee($caseReference)->assertDontSee($ticketReference)->assertDontSee($feedbackReference)->assertDontSee($attachment)->assertDontSee('Synthetic protected');
        }
    }

    public function test_a02_each_scoped_route_has_an_authenticated_fixture_or_a_reviewed_exception(): void
    {
        $expected = array_keys(iterator_to_array(self::scopedRoutes()));
        $covered = array_keys(iterator_to_array(self::authenticatedRoutes()));
        $review = file_get_contents(dirname(__DIR__, 2).'/docs/security/route-exceptions.md');
        [, $exclusions] = explode('## Deny matrix exclusions', $review, 2);
        preg_match_all('/^\| `([^`]+)` \| .+ \|$/m', $exclusions, $matches);
        $excluded = array_map(fn (string $route): string => str_replace('GET/HEAD ', 'GET|HEAD ', $route), $matches[1]);

        $this->assertSame([], array_intersect($covered, $excluded));
        $this->assertEqualsCanonicalizing($expected, [...$covered, ...$excluded]);
    }

    public static function scopedRoutes(): iterable
    {
        $inventory = require dirname(__DIR__, 2).'/config/route_authorization.php';
        foreach ($inventory['staff'] as $rule) {
            if ($rule['scope'] === 'none') {
                continue;
            }
            foreach ($rule['routes'] as $key) {
                [$methods, $template] = explode(' ', $key, 2);
                yield $key => [explode('|', $methods)[0], $template];
            }
        }
    }

    public static function authenticatedRoutes(): iterable
    {
        foreach (self::scopedRoutes() as $key => [$method, $template]) {
            if (isset(self::resourceFixtures()[$method.' '.$template])) {
                yield $key => [$method, $template];
            }
        }
    }

    public static function resourceFixtures(): array
    {
        return [
            'GET api/v1/cases' => ['collection', []],
            'GET api/v1/tickets' => ['collection', []],
            'POST api/v1/tickets/deadline-summary' => ['collection', ['references' => []]],
            'GET api/v1/feedback' => ['collection', []],
            'GET api/v1/feedback/{reference}' => ['feedback', []],
            'GET api/v1/feedback/{reference}/attachment/download' => ['feedback', []],
            'GET api/v1/tickets/{reference}/attachments/{attachment}/download' => ['ticket', []],
            'GET api/v1/tickets/{reference}/attachments/{attachment}/link' => ['ticket', []],
            'POST api/v1/tickets/{reference}/attachments' => ['ticket', []],
            'GET api/v1/feedback/{reference}/attachment/link' => ['feedback', []],
            'GET api/v1/branches/{id}' => ['branch', []],
            'GET api/v1/departments/{id}' => ['department', []],
            'GET api/v1/cases/options/{branch}' => ['branch', []],
            'GET api/v1/cases/{reference}' => ['case', []],
            'GET api/v1/cases/{reference}/customer' => ['case', []],
            'GET api/v1/cases/{reference}/responses' => ['case', []],
            'GET api/v1/cases/{reference}/response-suggestion' => ['case', []],
            'GET api/v1/cases/{reference}/resolution-preview' => ['case', []],
            'PUT api/v1/cases/{reference}' => ['case', ['status' => 'open', 'owner_id' => null]],
            'PUT api/v1/cases/{reference}/routing-decision' => ['case', ['decision' => 'accepted']],
            'GET api/v1/tickets/{reference}' => ['ticket', []],
            'GET api/v1/tickets/{reference}/attachments' => ['ticket', []],
            'GET api/v1/tickets/{reference}/sla' => ['ticket', []],
            'GET api/v1/ticket-assignment/{department}' => ['department', []],
            'PUT api/v1/tickets/{reference}/routing-decision' => ['ticket', ['decision' => 'accepted']],
            'POST api/v1/tickets/{reference}/assignment/reject' => ['ticket', ['reason' => 'Synthetic reason']],
            'PUT api/v1/tickets/{reference}/assignment' => ['ticket', ['department_id' => null, 'assignment' => 'unassigned', 'reason' => 'Synthetic reason']],
            'PUT api/v1/tickets/{reference}/investigation' => ['ticket', ['investigation' => 'Synthetic investigation']],
            'POST api/v1/tickets/{reference}/comments' => ['ticket', ['comment' => 'Synthetic comment']],
            'POST api/v1/tickets/{reference}/transition' => ['ticket', ['status' => 'acknowledged']],
            'POST api/v1/tickets/{reference}/dependencies' => ['ticket', ['depends_on' => null]],
            'DELETE api/v1/tickets/{reference}/dependencies/{required}' => ['ticket', []],
        ];
    }

    private static function path(string $template, ?string $primary = null): string
    {
        return '/'.preg_replace_callback('/\{([^}]+)\}/', function (array $parameter) use (&$primary): string {
            if ($primary !== null) {
                $value = $primary;
                $primary = null;

                return $value;
            }

            return match ($parameter[1]) {
                'reference', 'required', 'attachment' => '01JTEST0000000000000000000',
                'metric' => 'tickets_open',
                'chart' => 'feedback_trend',
                default => '1',
            };
        }, $template);
    }

    private function assertDenied(TestResponse $response, int $status): void
    {
        $response->assertStatus($status)->assertHeaderMissing('Content-Disposition')
            ->assertHeaderMissing('Location')->assertHeaderMissing('X-Total-Count')
            ->assertJsonMissingPath('data')->assertJsonMissingPath('total')
            ->assertJsonMissingPath('url')->assertJsonMissingPath('filename');
    }

    private function location(string $label): array
    {
        $branch = DB::table('branches')->insertGetId(['name' => 'Synthetic '.$label, 'code' => $label, 'timezone' => 'UTC']);
        $department = DB::table('departments')->insertGetId(['branch_id' => $branch, 'name' => 'Synthetic '.$label, 'code' => $label]);

        return [$branch, $department];
    }
}
