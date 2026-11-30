<?php

namespace App\Modules\Operations;

use Illuminate\Support\Facades\DB;

class IntegrationDeliveryHistory
{
    public const DAYS = 30;

    public function record(int $connection, string $outcome): void
    {
        $day = now('UTC')->toDateString();
        $key = ['integration_connection_id' => $connection, 'day' => $day];

        DB::table('integration_delivery_days')->insertOrIgnore($key);
        DB::table('integration_delivery_days')->where($key)->increment($outcome);
    }

    public function recent(int $connection): array
    {
        return DB::table('integration_delivery_days')->where('integration_connection_id', $connection)
            ->where('day', '>=', $this->firstDay())->orderByDesc('day')->get([
                'day', 'received', 'replayed', 'rejected', 'conflicts',
            ])->all();
    }

    public function prune(): void
    {
        DB::table('integration_delivery_days')->where('day', '<', $this->firstDay())->delete();
    }

    private function firstDay(): string
    {
        return now('UTC')->subDays(self::DAYS - 1)->toDateString();
    }
}
