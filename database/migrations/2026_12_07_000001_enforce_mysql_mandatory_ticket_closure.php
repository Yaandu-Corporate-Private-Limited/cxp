<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        if (DB::table('cases')->join('tickets', 'tickets.case_id', '=', 'cases.id')
            ->where('cases.status', 'closed')->where('tickets.mandatory', true)->where('tickets.status', '<>', 'resolved')->exists()) {
            throw new RuntimeException('Reconcile closed cases with unresolved mandatory tickets before upgrading.');
        }

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER case_closure_guard_update BEFORE UPDATE ON cases FOR EACH ROW
            BEGIN
                DECLARE blocking_ticket BIGINT UNSIGNED DEFAULT NULL;
                IF NEW.status = 'closed' AND OLD.status <> 'closed' THEN
                    SELECT id INTO blocking_ticket FROM tickets
                    WHERE case_id = NEW.id AND mandatory AND status <> 'resolved'
                    LIMIT 1 FOR UPDATE;
                    IF blocking_ticket IS NOT NULL THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Resolve all mandatory tickets before closing this case';
                    END IF;
                END IF;
            END
            SQL);

        foreach (['insert', 'update'] as $event) {
            DB::unprepared(<<<SQL
                CREATE TRIGGER mandatory_ticket_parent_guard_$event BEFORE $event ON tickets FOR EACH ROW
                BEGIN
                    DECLARE parent_status VARCHAR(255);
                    IF NEW.mandatory AND NEW.status <> 'resolved' THEN
                        SELECT status INTO parent_status FROM cases WHERE id = NEW.case_id FOR UPDATE;
                        IF parent_status = 'closed' THEN
                            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Reopen the case before adding or reopening mandatory work';
                        END IF;
                    END IF;
                END
                SQL);
        }
    }

    public function down(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS mandatory_ticket_parent_guard_update');
        DB::unprepared('DROP TRIGGER IF EXISTS mandatory_ticket_parent_guard_insert');
        DB::unprepared('DROP TRIGGER IF EXISTS case_closure_guard_update');
    }
};
