<?php

namespace App\Modules\Improvement;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class RecurrenceMeasurement
{
    public function measure(object $plan): array
    {
        $cutover = Carbon::parse($plan->effective_date, 'UTC');
        $end = $cutover->copy()->addDays($plan->window_days);
        abort_if(now('UTC')->lt($end), 409, 'Wait until the monitoring window has ended.');
        $baselineEnd = $cutover->copy()->subDay();
        $before = $this->counts($plan, $baselineEnd->copy()->subDays($plan->window_days), $baselineEnd);
        $after = $this->counts($plan, $cutover, $end);

        $difference = $after['matching'] * $before['total'] <=> $before['matching'] * $after['total'];

        return [
            'before' => $before, 'after' => $after,
            'outcome' => match (true) {
                min($before['total'], $after['total']) < 5 => 'insufficient_volume',
                $difference < 0 => 'lower_recurrence',
                $difference > 0 => 'higher_recurrence',
                default => 'unchanged',
            },
        ];
    }

    private function counts(object $plan, Carbon $from, Carbon $to): array
    {
        $totals = DB::table('tickets')->where('branch_id', $plan->branch_id)->where('department_id', $plan->department_id)
            ->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->selectRaw('count(*) as total, sum(case when category_id = ? then 1 else 0 end) as matching', [$plan->category_id])->first();

        return [
            'from' => $from->toDateString(), 'until' => $to->toDateString(),
            'total' => (int) $totals->total, 'matching' => (int) $totals->matching,
            'percentage' => (int) $totals->total === 0 ? null : round(100 * $totals->matching / $totals->total, 1),
        ];
    }
}
