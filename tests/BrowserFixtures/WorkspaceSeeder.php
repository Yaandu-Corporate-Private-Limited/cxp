<?php

namespace Tests\BrowserFixtures;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

class WorkspaceSeeder extends Seeder
{
    public function run(): void
    {
        $db = DB::connection();
        $host = $db->getConfig('host');
        if (! app()->environment('testing') || $db->getDriverName() !== 'pgsql'
            || $db->getDatabaseName() !== 'cxqa' || ! preg_match('#^/tmp/yaandu-qa\.[a-zA-Z0-9]+$#D', $host)
            || ! is_dir($host.'/data') || realpath($db->selectOne("select current_setting('data_directory') as directory")->directory) !== realpath($host.'/data')) {
            throw new LogicException('Workspace fixtures require the disposable preview.');
        }

        foreach (['desktop', 'tablet', 'mobile'] as $device) {
            $case = DB::table('cases')->where('title', 'Synthetic recognition source '.$device)->firstOrFail();
            $viewer = DB::table('users')->where('email', 'visual-'.$device.'@example.test')->firstOrFail();
            $department = DB::table('departments')->where('branch_id', $case->branch_id)->where('code', 'billing')->value('id');
            foreach (['Communication review', 'Waiting review'] as $title) {
                $ticket = DB::table('tickets')->insertGetId([
                    'case_id' => $case->id, 'reference' => (string) Str::ulid(), 'title' => $title,
                    'branch_id' => $case->branch_id, 'department_id' => $department, 'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('ticket_workflows')->insert([
                    'ticket_id' => $ticket, 'workflow_version_id' => DB::table('workflow_versions')->where('scope_key', '*:*')->value('id'),
                    'calendar' => json_encode(['timezone' => 'UTC', 'hours' => [], 'holidays' => []], JSON_THROW_ON_ERROR),
                ]);
                foreach (['acknowledgement', 'first_response'] as $position => $milestone) {
                    $timer = DB::table('ticket_sla_timers')->insertGetId([
                        'ticket_id' => $ticket, 'cycle' => 1, 'milestone' => $milestone,
                        'state' => 'running', 'due_at' => now()->subHour(), 'escalation_level' => 2,
                    ]);
                    foreach ([0, 1, 2] as $level) {
                        $event = DB::table('ticket_sla_events')->insertGetId([
                            'timer_id' => $timer, 'kind' => $level ? 'breach' : 'reminder',
                            'level' => $level, 'created_at' => now()->subMinutes(60 - $level),
                        ]);
                        DB::table('workflow_notices')->insert([
                            'user_id' => $viewer->id, 'ticket_id' => $ticket, 'event_key' => 'sla-'.$event,
                            'template' => $level ? 'sla_breached' : 'sla_reminder',
                            'message' => $level ? 'Deadline breached' : 'Deadline approaching',
                            'created_at' => now()->subMinutes(60 - $level),
                            'read_at' => ! $position && ! $level ? now() : null,
                        ]);
                    }
                }
            }
        }
    }
}
