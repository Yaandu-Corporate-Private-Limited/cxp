<?php

namespace App\Modules\Operations;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class FeedbackRetention
{
    public function preview(): array
    {
        $cutoff = now();
        $expired = DB::table('feedback')->where('expires_at', '<=', $cutoff);
        $eligible = (clone $expired)->whereNotExists($this->evidence());

        return [
            'cutoff' => $cutoff->toISOString(),
            'eligible' => (clone $eligible)->count(),
            'deferred_evidence' => $expired->whereExists($this->evidence())->count(),
            'case_links_detached' => $eligible->whereExists(
                fn (Builder $query) => $query->from('cases')->whereColumn('cases.feedback_id', 'feedback.id')
            )->count(),
        ];
    }

    public function run(): array
    {
        $cutoff = now();
        $expired = DB::table('feedback')->where('expires_at', '<=', $cutoff);
        $evidence = $this->evidence();
        $deferred = (clone $expired)->whereExists($evidence)->count();
        $run = DB::table('retention_runs')->insertGetId(['scope' => 'feedback', 'cutoff' => $cutoff, 'deferred' => $deferred]);
        $eligible = $expired->whereNotExists($evidence);
        $deleted = 0;
        (clone $eligible)->select('id')->chunkById(200, function ($rows) use ($eligible, $run, &$deleted): void {
            $deleted += DB::transaction(function () use ($rows, $eligible, $run): int {
                $count = (clone $eligible)->whereIn('id', $rows->pluck('id'))->delete();
                DB::table('retention_runs')->where('id', $run)->increment('deleted', $count);

                return $count;
            });
        });
        DB::table('retention_runs')->where('id', $run)->update(['completed_at' => now()]);

        return compact('deleted', 'deferred');
    }

    private function evidence(): \Closure
    {
        return fn (Builder $query) => $query->from('feedback_evidence')->whereColumn('feedback_evidence.feedback_id', 'feedback.id');
    }
}
