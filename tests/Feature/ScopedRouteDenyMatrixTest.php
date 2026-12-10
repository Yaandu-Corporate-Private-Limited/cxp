<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    #[DataProvider('scopedRoutes')]
    public function test_staff_cannot_access_seeded_out_of_scope_resources(string $method, string $template): void
    {
        $entry = self::resourceFixtures()[$method.' '.$template] ?? null;
        if ($entry === null) {
            $this->markTestSkipped('This route needs its own valid state/payload or a scoped collection assertion. See route-exceptions.md.');
        }

        [$branch, $department] = $this->location('target');
        [$otherBranch, $otherDepartment] = $this->location('other');
        $owner = User::factory()->create();
        $caseReference = (string) Str::ulid();
        $ticketReference = (string) Str::ulid();
        $case = DB::table('cases')->insertGetId([
            'branch_id' => $branch, 'owner_id' => $owner->id, 'reference' => $caseReference, 'title' => 'Synthetic protected case',
        ]);
        DB::table('tickets')->insert([
            'case_id' => $case, 'branch_id' => $branch, 'department_id' => $department,
            'reference' => $ticketReference, 'title' => 'Synthetic protected ticket',
        ]);

        $values = ['case' => $caseReference, 'ticket' => $ticketReference, 'branch' => (string) $branch, 'department' => (string) $department];
        [$resource, $payload] = $entry;
        $payload = array_replace($payload, array_intersect_key([
            'owner_id' => $owner->id, 'department_id' => $department, 'depends_on' => $ticketReference,
        ], $payload));
        $url = self::path($template, $values[$resource]);
        foreach ([null, 'branch_manager', 'department_executive'] as $role) {
            $actor = User::factory()->create();
            if ($role !== null) {
                DB::table('staff_grants')->insert([
                    'user_id' => $actor->id, 'role' => $role, 'branch_id' => $otherBranch,
                    'department_id' => $role === 'department_executive' ? $otherDepartment : null,
                ]);
            }
            $actor->forceFill(['two_factor_secret' => encrypt('synthetic'), 'two_factor_confirmed_at' => now()])->save();
            config(['sanctum.stateful' => ['localhost']]);
            app('auth')->forgetGuards();
            $this->actingAs($actor, 'web')->withHeader('Origin', 'http://localhost')
                ->withSession(['staff.mfa_fingerprint' => $actor->mfaFingerprint()]);
            $result = $this->json($method, $url, $payload);
            $this->assertContains($result->status(), [403, 404]);
            $this->assertDenied($result, $result->status());
            $result->assertDontSee($caseReference)->assertDontSee($ticketReference)->assertDontSee('Synthetic protected');
        }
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

    public static function resourceFixtures(): array
    {
        return [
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
