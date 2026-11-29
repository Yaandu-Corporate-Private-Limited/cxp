<?php

use App\Modules\Organisation\SettingsController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('auth:sanctum')->group(function (): void {
    Route::get('/staff/me', function (Request $request): array {
        $user = $request->user();

        return ['data' => [
            'name' => $user->name, 'email' => $user->email,
            'administrator' => (bool) $user->is_administrator,
            'mfaEnabled' => $user->hasEnabledTwoFactorAuthentication(),
            'canManageOrganisation' => Gate::allows('manage-organisation'),
        ]];
    });

    Route::get('/organisation/settings', [SettingsController::class, 'show'])
        ->can('manage-organisation');
    Route::put('/organisation/settings', [SettingsController::class, 'update'])
        ->can('manage-organisation');

    Route::delete('/staff/other-sessions', function (Request $request) {
        Gate::authorize('manage-organisation');
        DB::table('sessions')
            ->where('user_id', $request->user()->id)
            ->where('id', '<>', $request->session()->getId())
            ->delete();

        return response()->noContent();
    });
});
