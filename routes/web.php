<?php

use App\Http\Middleware\RequireEditionFeature;
use App\Modules\Feedback\IntakeController;
use App\Modules\Identity\EnterpriseSso;
use App\Modules\Identity\EnterpriseSsoController;
use Illuminate\Support\Facades\Route;

Route::get('/login', fn (EnterpriseSso $sso) => view('staff', ['enterpriseSso' => $sso->configuration() !== null]))->name('login');
Route::get('/sso/start', [EnterpriseSsoController::class, 'start'])->middleware('throttle:20,1');
Route::get('/sso/callback', [EnterpriseSsoController::class, 'callback'])->middleware('throttle:30,1');
Route::get('/sso/challenge', fn () => session()->has('sso.factor') ? view('staff', ['hideReferrer' => true]) : redirect('/login'))->middleware(RequireEditionFeature::class.':enterprise_sso');
Route::get('/forgot-password', fn () => view('staff'));
Route::get('/reset-password/{token}', fn () => view('staff', ['hideReferrer' => true]))
    ->name('password.reset');
Route::get('/track', fn () => view('staff', ['hideReferrer' => true]));
Route::get('/feedback', fn () => view('staff'));
Route::get('/feedback/channel/{key}', fn () => view('staff'))->where('key', '[0-9A-Z]{26}');
Route::get('/feedback/widget/{key}', [IntakeController::class, 'widget'])->where('key', '[0-9A-Z]{26}');
Route::get('/{path?}', fn () => view('staff'))->where('path', 'settings|account|organisation|staff|accept-invitation|feedback-inbox|feedback-channels|feedback-analysis|casework|workflow-policies|workflow-notices|reports|improvement|recognition|scheduled-reports|management-assistant|integration-connections|operations|setup|notification-templates|report-builder|dashboards');
