<?php

use App\Modules\Feedback\IntakeController;
use Illuminate\Support\Facades\Route;

Route::get('/login', fn () => view('staff'))->name('login');
Route::get('/forgot-password', fn () => view('staff'));
Route::get('/reset-password/{token}', fn () => view('staff', ['hideReferrer' => true]))
    ->name('password.reset');
Route::get('/track', fn () => view('staff', ['hideReferrer' => true]));
Route::get('/feedback', fn () => view('staff'));
Route::get('/feedback/channel/{key}', fn () => view('staff'))->where('key', '[0-9A-Z]{26}');
Route::get('/feedback/widget/{key}', [IntakeController::class, 'widget'])->where('key', '[0-9A-Z]{26}');
Route::get('/{path?}', fn () => view('staff'))->where('path', 'settings|account|organisation|staff|accept-invitation|feedback-inbox|feedback-channels|feedback-analysis|casework|workflow-policies|workflow-notices|reports|improvement|recognition|scheduled-reports|management-assistant|integration-connections');
