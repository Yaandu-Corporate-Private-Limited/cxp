<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

Artisan::command('yaandu:bootstrap-admin', function (): int {
    $email = strtolower(trim((string) $this->ask('Administrator email')));
    $name = $this->ask('Administrator name');
    $password = $this->secret('Password');

    Validator::make(compact('email', 'name', 'password'), [
        'email' => ['required', 'email', 'max:255'],
        'name' => ['required', 'string', 'max:255'],
        'password' => ['required', Password::min(12)],
    ])->validate();

    $created = DB::transaction(function () use ($email, $name, $password): bool {
        DB::table('organisation_settings')->where('id', 1)->lockForUpdate()->firstOrFail();
        if (User::exists()) {
            return false;
        }

        $user = new User(compact('email', 'name', 'password'));
        $user->forceFill(['is_administrator' => true])->save();

        return true;
    });

    if (! $created) {
        $this->error('Initial account setup has already been completed.');

        return 1;
    }

    $this->info('Administrator created. Sign in to enrol in multi-factor authentication.');

    return 0;
})->purpose('Create the first installation administrator interactively');

Artisan::command('feedback:purge-expired', function (): void {
    $purged = 0;
    DB::table('feedback')->where('expires_at', '<=', now())
        ->whereNotExists(fn ($evidence) => $evidence->from('feedback_evidence')->whereColumn('feedback_evidence.feedback_id', 'feedback.id'))
        ->select('id')->chunkById(200, function ($rows) use (&$purged): void {
            $purged += DB::table('feedback')->whereIn('id', $rows->pluck('id'))->where('expires_at', '<=', now())
                ->whereNotExists(fn ($evidence) => $evidence->from('feedback_evidence')->whereColumn('feedback_evidence.feedback_id', 'feedback.id'))
                ->delete();
        });
    $this->info("Expired feedback records purged: $purged");
})->purpose('Purge expired feedback and derived data when no private object is attached');

Schedule::command('feedback:purge-expired')->daily()->withoutOverlapping();
