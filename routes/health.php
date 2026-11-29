<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;

Route::get('/health/live', fn () => response()->json(['status' => 'ok']));
Route::get('/health/ready', function () {
    try {
        DB::table('organisation_settings')->where('id', 1)->firstOrFail();
        if (config('queue.default') === 'redis') {
            Redis::connection(config('queue.connections.redis.connection'))->ping();
        }
    } catch (Throwable) {
        return response()->json(['status' => 'unavailable'], 503);
    }

    return response()->json(['status' => 'ok']);
});
