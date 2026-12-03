<?php

use App\Modules\Operations\OperationalHealth;
use Illuminate\Support\Facades\Route;

Route::get('/health/live', fn () => response()->json(['status' => 'ok']));
Route::get('/health/ready', function (OperationalHealth $health) {
    $ready = ! in_array(false, $health->checks(), true);

    return response()->json(['status' => $ready ? 'ok' : 'unavailable'], $ready ? 200 : 503)
        ->header('Cache-Control', 'no-store');
});
