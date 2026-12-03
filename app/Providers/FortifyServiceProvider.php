<?php

namespace App\Providers;

use App\Modules\Identity\ResetStaffPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Fortify::resetUserPasswordsUsing(ResetStaffPassword::class);

        Event::listen(ValidTwoFactorAuthenticationCodeProvided::class, function ($event): void {
            request()->session()->forget('sso.factor');
            request()->session()->put('staff.mfa_fingerprint', $event->user->mfaFingerprint());
        });

        RateLimiter::for('login', function (Request $request) {
            $account = hash('sha256', strtolower((string) $request->input('email')));

            return [
                Limit::perMinute(30)->by('ip:'.$request->ip()),
                Limit::perMinute(5)->by('account:'.$account),
            ];
        });

        RateLimiter::for('two-factor', fn (Request $request) => [
            Limit::perMinute(20)->by('ip:'.$request->ip()),
            Limit::perMinute(5)->by('challenge:'.$request->session()->get('login.id')),
        ]);
    }
}
