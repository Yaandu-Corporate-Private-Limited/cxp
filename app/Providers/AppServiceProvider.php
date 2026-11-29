<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::define('manage-organisation', fn (User $user): bool => (bool) $user->is_administrator
            && $user->hasEnabledTwoFactorAuthentication()
            && request()->hasSession()
            && hash_equals($user->mfaFingerprint(), (string) request()->session()->get('staff.mfa_fingerprint'))
        );
    }
}
