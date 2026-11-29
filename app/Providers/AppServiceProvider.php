<?php

namespace App\Providers;

use App\Models\User;
use App\Modules\Access\ActiveStaffProvider;
use App\Modules\Access\StaffAccess;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Auth::provider('active-staff', fn ($app, array $configuration) => new ActiveStaffProvider($app['hash'], $configuration['model']));

        Gate::define('manage-organisation', fn (User $user): bool => app(StaffAccess::class)->allows($user, 'organisation.manage'));
    }
}
