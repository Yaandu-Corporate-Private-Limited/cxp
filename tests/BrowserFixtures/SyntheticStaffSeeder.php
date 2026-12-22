<?php

namespace Tests\BrowserFixtures;

use App\Models\User;
use App\Modules\Feedback\FeedbackIntake;
use App\Modules\Feedback\FirstPartyFeedbackSource;
use App\Modules\Intelligence\AnalyzeFeedback;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

class SyntheticStaffSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('testing')) {
            throw new LogicException('The browser fixtures require testing mode.');
        }

        $isolatedPostgres = config('database.default') === 'pgsql'
            && DB::connection()->getDatabaseName() === 'cxqa'
            && preg_match('#^/tmp/yaandu-qa\.[a-zA-Z0-9]+$#D', config('database.connections.pgsql.host'))
            && is_dir(config('database.connections.pgsql.host').'/data')
            && realpath(DB::selectOne("select current_setting('data_directory') as directory")->directory)
                === realpath(config('database.connections.pgsql.host').'/data');

        if (config('database.default') !== 'sqlite' && ! $isolatedPostgres) {
            throw new LogicException('The browser fixtures require an isolated test database.');
        }

        config(['feedback_ai.use_service' => false]);
        $viewports = ['desktop', 'tablet', 'mobile'];
        if (getenv('YAANDU_PILOT_VIEWPORTS') === '1') {
            $viewports = [...$viewports, 'wide', 'compact'];
        }

        foreach ($viewports as $viewport) {
            $user = new User([
                'name' => 'Synthetic Administrator',
                'email' => "browser-{$viewport}@example.test",
                'password' => 'synthetic-browser-password',
            ]);
            $user->forceFill([
                'is_administrator' => true,
                'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
                'two_factor_recovery_codes' => encrypt(json_encode(['synthetic-browser-recovery', 'synthetic-isolation-recovery'], JSON_THROW_ON_ERROR)),
                'two_factor_confirmed_at' => now(),
            ])->save();

            $reviewer = new User([
                'name' => 'Synthetic Response Reviewer',
                'email' => "reviewer-{$viewport}@example.test",
                'password' => 'synthetic-browser-password',
            ]);
            $reviewer->forceFill([
                'is_administrator' => true,
                'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
                'two_factor_recovery_codes' => encrypt(json_encode(['synthetic-browser-recovery'], JSON_THROW_ON_ERROR)),
                'two_factor_confirmed_at' => now(),
            ])->save();

            $visual = new User([
                'name' => 'Synthetic Visual Auditor',
                'email' => "visual-{$viewport}@example.test",
                'password' => 'synthetic-browser-password',
            ]);
            $visual->forceFill([
                'is_administrator' => true,
                'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
                'two_factor_recovery_codes' => encrypt(json_encode(['synthetic-browser-recovery', 'synthetic-visual-recovery', 'synthetic-setup-recovery', 'synthetic-report-recovery', 'synthetic-bulk-recovery'], JSON_THROW_ON_ERROR)),
                'two_factor_confirmed_at' => now(),
            ])->save();

            $branch = DB::table('branches')->insertGetId([
                'name' => 'Synthetic analysis '.$viewport, 'code' => 'analysis-'.$viewport, 'timezone' => 'UTC',
            ]);
            $department = DB::table('departments')->insertGetId([
                'branch_id' => $branch, 'name' => 'Billing', 'code' => 'billing',
            ]);
            $reference = app(FeedbackIntake::class)->store(new FirstPartyFeedbackSource('manual', 'browser'), [
                'branch_id' => $branch, 'message' => 'Synthetic billing delay for '.$viewport.'.', 'language' => 'en',
            ], (string) Str::uuid())['reference'];
            $feedback = DB::table('feedback')->where('reference', $reference)->value('id');
            $analysis = DB::table('feedback_analyses')->where('feedback_id', $feedback)->value('id');
            app()->call([new AnalyzeFeedback($analysis), 'handle']);

            if (getenv('YAANDU_ROUTING_FIXTURE') === '1') {
                $automatic = app(FeedbackIntake::class)->store(new FirstPartyFeedbackSource('direct', 'browser-routing'), [
                    'branch_id' => $branch, 'message' => 'Billing delay blocked our visit.', 'language' => 'en', 'rating' => 2,
                ], (string) Str::uuid())['reference'];
                $feedbackId = DB::table('feedback')->where('reference', $automatic)->value('id');
                app()->call([new AnalyzeFeedback(DB::table('feedback_analyses')->where('feedback_id', $feedbackId)->value('id')), 'handle']);
            }

            $analysisEnabled = config('feedback_ai.enabled');
            config(['feedback_ai.enabled' => false]);
            $praise = app(FeedbackIntake::class)->store(new FirstPartyFeedbackSource('manual', 'browser-recognition'), [
                'branch_id' => $branch, 'department_id' => $department, 'message' => 'Synthetic praise for helpful billing staff.', 'language' => 'en',
            ], (string) Str::uuid())['reference'];
            app(FeedbackIntake::class)->store(new FirstPartyFeedbackSource('manual', 'browser-tamil'), [
                'branch_id' => $branch, 'department_id' => $department, 'message' => 'சோதனை கருத்து: சேவை நன்றாக இருந்தது.', 'language' => 'ta',
            ], (string) Str::uuid());
            config(['feedback_ai.enabled' => $analysisEnabled]);
            $case = DB::table('cases')->insertGetId([
                'reference' => (string) Str::ulid(), 'branch_id' => $branch, 'owner_id' => $user->id,
                'title' => 'Synthetic recognition source '.$viewport, 'feedback_id' => DB::table('feedback')->where('reference', $praise)->value('id'),
            ]);
            DB::table('case_recognition_recommendations')->insert([
                'case_id' => $case, 'department_id' => $department, 'topic' => 'staff', 'created_at' => now(),
            ]);
            DB::table('staff_grants')->insert([
                'user_id' => $user->id, 'role' => 'department_executive', 'branch_id' => $branch, 'department_id' => $department,
            ]);
            if (getenv('YAANDU_SCOPE_FIXTURE') === '1') {
                $worker = new User([
                    'name' => 'Synthetic Department Worker',
                    'email' => "department-{$viewport}@example.test",
                    'password' => 'synthetic-browser-password',
                ]);
                $worker->forceFill([
                    'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
                    'two_factor_recovery_codes' => encrypt(json_encode(['synthetic-browser-recovery'], JSON_THROW_ON_ERROR)),
                    'two_factor_confirmed_at' => now(),
                ])->save();
                DB::table('staff_grants')->insert([
                    'user_id' => $worker->id, 'role' => 'department_executive', 'branch_id' => $branch, 'department_id' => $department,
                ]);
                $otherDepartment = DB::table('departments')->insertGetId([
                    'branch_id' => $branch, 'name' => 'Synthetic sibling department', 'code' => 'sibling',
                ]);
                foreach ([$department => 'Synthetic in-scope', $otherDepartment => 'Synthetic out-of-scope'] as $scope => $label) {
                    $ticket = DB::table('tickets')->insertGetId([
                        'reference' => (string) Str::ulid(), 'case_id' => $case, 'branch_id' => $branch,
                        'department_id' => $scope, 'assignee_id' => $worker->id, 'title' => $label.' ticket',
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    DB::table('workflow_notices')->insert([
                        'user_id' => $worker->id, 'ticket_id' => $ticket, 'event_key' => 'scope-'.$ticket,
                        'template' => 'sla_reminder', 'message' => $label.' notice', 'created_at' => now(),
                    ]);
                }
            }
        }
    }
}
