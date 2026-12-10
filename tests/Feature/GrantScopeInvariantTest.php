<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\StaffAccess;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GrantScopeInvariantTest extends TestCase
{
    use RefreshDatabase;

    public function test_a02_permission_is_a_required_scope_argument(): void
    {
        $last = array_slice((new \ReflectionMethod(StaffAccess::class, 'scope'))->getParameters(), -1)[0];
        $this->assertSame('permission', $last->getName());
        $this->assertFalse($last->isOptional());
    }

    public function test_a02_database_rejects_department_grants_without_a_branch_on_insert_and_update(): void
    {
        $branch = DB::table('branches')->insertGetId(['name' => 'Synthetic branch', 'code' => 'r1-grant', 'timezone' => 'UTC']);
        $department = DB::table('departments')->insertGetId(['branch_id' => $branch, 'name' => 'Synthetic department', 'code' => 'r1']);
        $grant = ['user_id' => User::factory()->create()->id, 'role' => 'department_executive', 'department_id' => $department];
        $valid = DB::table('staff_grants')->insertGetId([...$grant, 'branch_id' => $branch]);
        foreach ([
            fn () => DB::table('staff_grants')->insert($grant),
            fn () => DB::table('staff_grants')->where('id', $valid)->update(['branch_id' => null]),
        ] as $write) {
            try {
                DB::transaction($write);
                $this->fail('A department grant without a branch was accepted.');
            } catch (QueryException $exception) {
                $this->assertMatchesRegularExpression('/Department grants require a branch|staff_grants_department_requires_branch/i', $exception->getMessage());
            }
        }
        $this->assertDatabaseHas('staff_grants', ['id' => $valid, 'branch_id' => $branch]);
    }
}
