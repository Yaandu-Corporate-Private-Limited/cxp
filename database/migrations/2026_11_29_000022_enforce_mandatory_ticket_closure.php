<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            LOCK TABLE cases, tickets IN SHARE ROW EXCLUSIVE MODE;

            DO $$
            BEGIN
                IF EXISTS (
                    SELECT 1 FROM cases JOIN tickets ON tickets.case_id = cases.id
                    WHERE cases.status = 'closed' AND tickets.mandatory AND tickets.status <> 'resolved'
                ) THEN
                    RAISE EXCEPTION 'Reconcile closed cases with unresolved mandatory tickets before upgrading'
                        USING ERRCODE = '23514';
                END IF;
            END;
            $$;

            CREATE OR REPLACE FUNCTION enforce_case_closure() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.status = 'closed' AND EXISTS (
                    SELECT 1 FROM tickets WHERE case_id = NEW.id AND mandatory AND status <> 'resolved'
                ) THEN
                    RAISE EXCEPTION 'Resolve all mandatory tickets before closing this case'
                        USING ERRCODE = '23514', CONSTRAINT = 'mandatory_ticket_closure';
                END IF;
                RETURN NEW;
            END;
            $$;

            CREATE OR REPLACE FUNCTION enforce_mandatory_ticket_parent() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.mandatory AND NEW.status <> 'resolved' THEN
                    -- Create a parent row version so stale snapshots cannot close the case.
                    UPDATE cases SET updated_at = updated_at WHERE id = NEW.case_id AND status <> 'closed';
                    IF NOT FOUND AND EXISTS (SELECT 1 FROM cases WHERE id = NEW.case_id AND status = 'closed') THEN
                        RAISE EXCEPTION 'Reopen the case before adding or reopening mandatory work'
                            USING ERRCODE = '23514', CONSTRAINT = 'mandatory_ticket_closure';
                    END IF;
                END IF;
                RETURN NEW;
            END;
            $$;

            CREATE TRIGGER case_closure_guard BEFORE INSERT OR UPDATE OF status ON cases
                FOR EACH ROW EXECUTE FUNCTION enforce_case_closure();
            CREATE TRIGGER mandatory_ticket_parent_guard BEFORE INSERT OR UPDATE OF case_id, status, mandatory ON tickets
                FOR EACH ROW EXECUTE FUNCTION enforce_mandatory_ticket_parent();
            SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                DROP TRIGGER mandatory_ticket_parent_guard ON tickets;
                DROP TRIGGER case_closure_guard ON cases;
                DROP FUNCTION enforce_mandatory_ticket_parent();
                DROP FUNCTION enforce_case_closure();
                SQL);
        }
    }
};
