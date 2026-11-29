<?php

use Illuminate\Support\Facades\Route;

Route::get('/login', fn () => view('staff'))->name('login');
Route::get('/forgot-password', fn () => view('staff'));
Route::get('/reset-password/{token}', fn () => view('staff', ['hideReferrer' => true]))
    ->name('password.reset');
Route::get('/{path?}', fn () => view('staff'))->where('path', 'settings|account|organisation|staff|accept-invitation');
