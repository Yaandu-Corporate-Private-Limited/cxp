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
        if (! app()->environment('testing') || config('database.default') !== 'sqlite') {
            throw new LogicException('The browser fixtures require a testing SQLite database.');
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
                'two_factor_recovery_codes' => encrypt(json_encode(['synthetic-browser-recovery'], JSON_THROW_ON_ERROR)),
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

            $branch = DB::table('branches')->insertGetId([
                'name' => 'Synthetic analysis '.$viewport, 'code' => 'analysis-'.$viewport, 'timezone' => 'UTC',
            ]);
            DB::table('departments')->insert([
                'branch_id' => $branch, 'name' => 'Billing', 'code' => 'billing',
            ]);
            $reference = app(FeedbackIntake::class)->store(new FirstPartyFeedbackSource('manual', 'browser'), [
                'branch_id' => $branch, 'message' => 'Synthetic billing delay for '.$viewport.'.', 'language' => 'en',
            ], (string) Str::uuid())['reference'];
            $feedback = DB::table('feedback')->where('reference', $reference)->value('id');
            $analysis = DB::table('feedback_analyses')->where('feedback_id', $feedback)->value('id');
            app()->call([new AnalyzeFeedback($analysis), 'handle']);
        }
    }
}
