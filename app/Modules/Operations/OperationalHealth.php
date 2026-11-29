<?php

namespace App\Modules\Operations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class OperationalHealth
{
    public function checks(): array
    {
        return [
            'database' => $this->passes(function (): void {
                DB::table('organisation_settings')->where('id', 1)->firstOrFail();
                DB::table('retention_runs')->limit(1)->get(['id']);
            }),
            'queue' => config('queue.default') !== 'redis' || $this->passes(
                fn () => Redis::connection(config('queue.connections.redis.connection'))->ping()
            ),
        ];
    }

    private function passes(callable $check): bool
    {
        try {
            $check();

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
