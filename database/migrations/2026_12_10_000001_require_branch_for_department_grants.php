<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->rejectMalformedGrants();
        if (DB::getDriverName() === 'sqlite') {
            foreach (['INSERT', 'UPDATE'] as $operation) {
                $trigger = 'staff_grants_department_branch_'.strtolower($operation);
                DB::unprepared("CREATE TRIGGER {$trigger} BEFORE {$operation} ON staff_grants
                    WHEN NEW.department_id IS NOT NULL AND NEW.branch_id IS NULL
                    BEGIN SELECT RAISE(ABORT, 'Department grants require a branch'); END");
            }

            return;
        }

        DB::statement('ALTER TABLE staff_grants ADD CONSTRAINT staff_grants_department_requires_branch CHECK (department_id IS NULL OR branch_id IS NOT NULL)');
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER staff_grants_department_branch_update');
            DB::unprepared('DROP TRIGGER staff_grants_department_branch_insert');

            return;
        }

        $drop = DB::getDriverName() === 'mysql' ? 'DROP CHECK' : 'DROP CONSTRAINT';
        DB::statement("ALTER TABLE staff_grants {$drop} staff_grants_department_requires_branch");
    }

    private function rejectMalformedGrants(): void
    {
        if (DB::table('staff_grants')->whereNotNull('department_id')->whereNull('branch_id')->exists()) {
            throw new RuntimeException('Department grants without a branch require review before upgrading.');
        }
    }
};
