<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CaseClosureConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    protected function beforeRefreshingDatabase(): void
    {
        if (! in_array(DB::getDriverName(), ['pgsql', 'mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Case closure concurrency requires PostgreSQL or MySQL.');
        }
    }

    public function test_close_serializes_against_mandatory_ticket_creation_and_reopening(): void
    {
        $owner = User::factory()->create();
        $branch = DB::table('branches')->insertGetId(['name' => 'North', 'code' => 'north', 'timezone' => 'UTC']);
        $department = DB::table('departments')->insertGetId(['branch_id' => $branch, 'name' => 'Service', 'code' => 'service']);
        $case = DB::table('cases')->insertGetId([
            'reference' => (string) Str::ulid(), 'branch_id' => $branch, 'owner_id' => $owner->id, 'title' => 'Synthetic case',
        ]);
        $mandatory = [
            'reference' => (string) Str::ulid(), 'case_id' => $case, 'branch_id' => $branch,
            'department_id' => $department, 'title' => 'Synthetic child', 'mandatory' => true,
        ];
        $close = fn (Connection $db) => $db->table('cases')->where('id', $case)->update(['status' => 'closed']);
        $add = fn (Connection $db) => $db->table('tickets')->insertGetId($mandatory);

        $primary = DB::connection();
        $other = DB::build([...$primary->getConfig(), 'name' => 'case_closure_contender']);
        $postgres = $primary->getDriverName() === 'pgsql';
        $other->statement($postgres ? "SET lock_timeout = '250ms'" : 'SET SESSION innodb_lock_wait_timeout = 1');
        $lockState = $postgres ? '55P03' : 'HY000';
        $constraintState = $postgres ? '23514' : '45000';
        try {
            $primary->beginTransaction();
            $close($primary);
            $this->assertSqlState($lockState, fn () => $add($other));
            $primary->commit();
            $this->assertSqlState($constraintState, fn () => $add($other));

            $primary->table('cases')->where('id', $case)->update(['status' => 'open']);
            $primary->beginTransaction();
            $ticket = $add($primary);
            $this->assertSqlState($lockState, fn () => $close($other));
            $primary->commit();
            $this->assertSqlState($constraintState, fn () => $close($other));

            $primary->table('tickets')->where('id', $ticket)->update(['status' => 'resolved']);
            $reopen = fn (Connection $db) => $db->table('tickets')->where('id', $ticket)->update(['status' => 'in_progress']);
            $primary->beginTransaction();
            $close($primary);
            $this->assertSqlState($lockState, fn () => $reopen($other));
            $primary->commit();
            $this->assertSqlState($constraintState, fn () => $reopen($other));

            $primary->transaction(function () use ($primary, $other, $case, $close, $reopen, $lockState): void {
                $primary->table('cases')->where('id', $case)->update(['status' => 'open']);
                $reopen($primary);
                $this->assertSqlState($lockState, fn () => $close($other));
            });
            $this->assertSqlState($constraintState, fn () => $close($other));
            $this->assertDatabaseHas('cases', ['id' => $case, 'status' => 'open']);
            $this->assertDatabaseHas('tickets', ['id' => $ticket, 'status' => 'in_progress']);
        } finally {
            $primary->rollBack(0);
            $other->disconnect();
        }
    }

    public function test_a01_dependency_writes_serialize_at_case_scope_and_reject_cycles_and_unsafe_closure(): void
    {
        $owner = User::factory()->create(['is_administrator' => true]);
        $owner->forceFill(['two_factor_secret' => encrypt('synthetic'), 'two_factor_confirmed_at' => now()])->save();
        config(['sanctum.stateful' => ['localhost']]);
        $this->actingAs($owner, 'web')->withHeader('Origin', 'http://localhost')
            ->withSession(['staff.mfa_fingerprint' => $owner->mfaFingerprint()]);
        $branch = DB::table('branches')->insertGetId(['name' => 'Synthetic branch', 'code' => 'scope-r11', 'timezone' => 'UTC']);
        $department = DB::table('departments')->insertGetId(['branch_id' => $branch, 'name' => 'Synthetic department', 'code' => 'r11']);
        $reference = (string) Str::ulid();
        $case = DB::table('cases')->insertGetId([
            'reference' => $reference, 'branch_id' => $branch, 'owner_id' => $owner->id, 'title' => 'Synthetic parent',
        ]);
        [$first, $second] = [(string) Str::ulid(), (string) Str::ulid()];
        foreach ([$first, $second] as $ticket) {
            DB::table('tickets')->insert([
                'reference' => $ticket, 'case_id' => $case, 'branch_id' => $branch, 'department_id' => $department,
                'title' => 'Synthetic child', 'mandatory' => true,
            ]);
        }

        $url = "/api/v1/tickets/{$first}/dependencies";
        $add = fn () => $this->postJson($url, ['depends_on' => $second]);
        $remove = fn () => $this->deleteJson($url.'/'.$second);
        $primary = DB::connection();
        $contender = DB::build([...$primary->getConfig(), 'name' => 'dependency_contender']);
        $postgres = $primary->getDriverName() === 'pgsql';
        $primary->statement($postgres ? "SET lock_timeout = '250ms'" : 'SET SESSION innodb_lock_wait_timeout = 1');
        try {
            foreach ([[$add, 0], [$remove, 1]] as [$operation, $expectedEdges]) {
                $contender->beginTransaction();
                $contender->table('cases')->where('id', $case)->lockForUpdate()->first();
                $this->withoutExceptionHandling();
                $this->assertSqlState($postgres ? '55P03' : 'HY000', $operation);
                $this->withExceptionHandling();
                $this->assertDatabaseCount('ticket_dependencies', $expectedEdges);
                $contender->commit();
                $operation()->assertOk();
            }
            $add()->assertOk();
            $this->postJson("/api/v1/tickets/{$second}/dependencies", ['depends_on' => $first])->assertConflict();
            $this->assertDatabaseCount('ticket_dependencies', 1);
            $this->putJson('/api/v1/cases/'.$reference, ['status' => 'closed', 'owner_id' => $owner->id, 'reason' => 'Synthetic closure'])
                ->assertConflict();
            $this->assertDatabaseHas('cases', ['id' => $case, 'status' => 'open']);
        } finally {
            $this->withExceptionHandling();
            $contender->rollBack(0);
            $contender->disconnect();
            $primary->statement($postgres ? 'RESET lock_timeout' : 'SET SESSION innodb_lock_wait_timeout = DEFAULT');
        }
    }

    private function assertSqlState(string $expected, callable $operation): void
    {
        try {
            $operation();
            $this->fail('Expected the database write to fail.');
        } catch (QueryException $exception) {
            $this->assertSame($expected, $exception->getCode(), $exception->getMessage());
        }
    }
}
