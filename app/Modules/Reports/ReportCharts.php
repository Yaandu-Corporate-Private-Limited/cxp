<?php

namespace App\Modules\Reports;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ReportCharts
{
    public function __construct(private ReportQueries $reports) {}

    public function build(Request $request, array $filters, string $chart): array
    {
        if (in_array($chart, ['positive_aspects', 'negative_aspects'], true)) {
            return $this->aspects($request, $filters, $chart === 'positive_aspects' ? 'positive' : 'negative');
        }

        [$metric, $dimension, $unit, $base] = match ($chart) {
            'feedback_trend' => ['feedback_received', 'date', 'count', null],
            'branch_performance' => ['cases_responded', 'branch', 'percent', 'cases_received'],
            'department_performance' => ['tickets_sla_met', 'department', 'percent', 'tickets_sla_completed'],
            'complaint_categories' => ['actionable_grievances', 'category', 'count', null],
            'sla_trend' => ['tickets_sla_met', 'date', 'percent', 'tickets_sla_completed'],
            'resolution_trend' => ['tickets_sla_completed', 'date', 'count', null],
            'satisfaction_trend' => ['validation_rated', 'date', 'rating', null],
            'escalation_trend' => ['tickets_escalated', 'date', 'count', null],
            'department_workload' => ['tickets_open', 'department', 'count', null],
            'recurrence_trend' => ['recurring_complaints', 'date', 'count', null],
            default => abort(404),
        };
        $start = Carbon::parse($filters['from'], 'UTC');
        $end = Carbon::parse($filters['to'], 'UTC');
        $monthly = $start->diffInDays($end) >= 31;
        $counts = ($chart === 'recurrence_trend'
            ? $this->recurrenceBuckets($request, $filters, $monthly)
            : $this->buckets($this->reports->rows($request, $filters, $metric), $dimension, $monthly, $unit))->keyBy('bucket');
        $denominators = $base === null ? $counts : $this->buckets($this->reports->rows($request, $filters, $base), $dimension, $monthly, 'count')->keyBy('bucket');
        $entries = [];

        if ($dimension === 'date') {
            for ($date = $start->copy(); $date->lte($end);) {
                $last = $monthly ? $date->copy()->endOfMonth()->min($end) : $date->copy();
                $key = $date->format($monthly ? 'Y-m' : 'Y-m-d');
                $entries[] = $this->entry($key, $counts->get($key), $denominators->get($key), $unit, [
                    'from' => $date->toDateString(), 'to' => $last->toDateString(),
                ]);
                $date = $last->copy()->startOfDay()->addDay();
            }
        } else {
            $filterKey = match ($dimension) {
                'branch' => 'branch_id',
                'department' => 'department_id',
                'category' => 'category_id',
            };
            foreach ($denominators->take(20) as $key => $denominator) {
                $entries[] = $this->entry($denominator->label, $counts->get($key), $denominator, $unit, [$filterKey => (int) $key]);
            }
        }

        return ['metric' => $metric, 'base_metric' => $base, 'unit' => $unit, 'entries' => $entries];
    }

    private function aspects(Request $request, array $filters, string $sentiment): array
    {
        $records = $this->reports->rows($request, $filters, 'feedback_received');
        $results = DB::query()->fromSub($records, 'report_feedback')
            ->join('feedback_analyses as analysis', 'analysis.feedback_id', '=', 'report_feedback.record_id')
            ->join('feedback_reviewed_aspects as reviewed', 'reviewed.analysis_id', '=', 'analysis.id')
            ->where('reviewed.sentiment', $sentiment)->select('reviewed.topic')->selectRaw('count(*) as total')
            ->groupBy('reviewed.topic')->orderByDesc('total')->orderBy('reviewed.topic')->limit(20)->get();
        $entries = $results->map(fn (object $row): array => $this->entry(
            ucfirst($row->topic), $row, $row, 'count', ['aspect_topic' => $row->topic],
        ))->all();

        return ['metric' => 'feedback_'.$sentiment.'_aspect', 'base_metric' => null, 'unit' => 'count', 'entries' => $entries];
    }

    private function buckets(Builder $records, string $dimension, bool $monthly, string $unit)
    {
        if ($dimension === 'date') {
            $bucket = $monthly ? $this->monthBucket('event_time') : 'date(event_time)';

            return DB::query()->fromSub($records, 'chart_records')
                ->selectRaw($bucket.' as bucket, count(*) as total'.($unit === 'rating' ? ', avg(rating) as mean' : ''))
                ->groupByRaw($bucket)->get();
        }
        [$id, $label] = match ($dimension) {
            'branch' => ['cases.branch_id', 'report_branch.name'],
            'department' => ['ticket.department_id', 'report_department.name'],
            'category' => ['feedback.service_category_id', 'chart_category.category'],
        };
        if ($dimension === 'category') {
            $records->join('service_categories as chart_category', 'chart_category.id', '=', 'feedback.service_category_id');
        }

        return $records->select([])->selectRaw($id.' as bucket, '.$label.' as label, count(*) as total')
            ->whereNotNull($id)->groupBy($id, $label)->orderByDesc('total')->orderBy($label)->orderBy($id)->get();
    }

    private function recurrenceBuckets(Request $request, array $filters, bool $monthly)
    {
        $bucket = $monthly ? $this->monthBucket('feedback.created_at') : 'date(feedback.created_at)';
        $repeated = $this->reports->rows($request, $filters, 'actionable_grievances')
            ->whereIn('feedback.sentiment', ['negative', 'mixed'])->whereNotNull('feedback.service_category_id')
            ->select([])->selectRaw($bucket.' as bucket, count(*) as total')
            ->groupBy('feedback.branch_id', 'feedback.service_category_id')->groupByRaw($bucket)
            ->havingRaw('count(*) >= 2');

        return DB::query()->fromSub($repeated, 'repeat_groups')
            ->selectRaw('bucket, sum(total) as total')->groupBy('bucket')->get();
    }

    private function entry(string $label, ?object $count, ?object $base, string $unit, array $filters): array
    {
        $records = (int) ($count->total ?? 0);
        $eligible = (int) ($base->total ?? 0);
        $value = match ($unit) {
            'rating' => $records === 0 ? null : round((float) $count->mean, 2),
            'percent' => $eligible === 0 ? null : round($records * 100 / $eligible, 1),
            default => $records,
        };

        return compact('label', 'value', 'records', 'eligible', 'filters');
    }

    private function monthBucket(string $column): string
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)
            ? "date_format($column, '%Y-%m')"
            : "substr(cast(date($column) as varchar), 1, 7)";
    }
}
