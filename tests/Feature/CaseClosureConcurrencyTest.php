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
