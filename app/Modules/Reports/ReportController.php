<?php

namespace App\Modules\Reports;

use App\Modules\Access\StaffAccess;
use App\Modules\Intelligence\LanguageRules;
use App\Modules\Operations\ProductEdition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController
{
    public function __construct(private ReportQueries $reports, private StaffAccess $access) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $this->filters($request);
        if ($request->boolean('workspace')) {
            $metrics = [];
            foreach (['feedback_new', 'tickets_overdue', 'tickets_unassigned', 'cases_open', 'tickets_open'] as $key) {
                $label = config('reporting.metrics')[$key][0];
                $count = $this->reports->rows($request, $filters, $key)->count();
                $metrics[] = compact('key', 'label', 'count');
            }

            return $this->json(compact('filters', 'metrics'));
        }
        $metrics = [];
        $sentimentMetrics = config('reporting.sentiment_metrics');
        $sentimentCounts = $this->reports->sentimentCounts($request, $filters);
        $validation = $this->reports->validationSummary($request, $filters);
        $counts = $validation['counts'] + ['feedback_received' => (int) array_sum($sentimentCounts)];
        $extra = [];
        if ($request->boolean('include_previous') && app(ProductEdition::class)->includes('report_comparisons')) {
            $extra['previous_feedback_count'] = $this->reports->rows($request, $this->previousRange($filters), 'feedback_received')->count();
        }
        foreach (config('reporting.metrics') as $key => [$label, $kind, $definition]) {
            $metrics[$key] = [
                'key' => $key, 'label' => $label, 'kind' => $kind, 'definition' => $definition,
                'count' => isset($sentimentMetrics[$key])
                    ? (int) ($sentimentCounts[$sentimentMetrics[$key]] ?? 0)
                    : ($counts[$key] ?? $this->reports->rows($request, $filters, $key)->count()),
            ];
        }
        $eligible = $metrics['validation_eligible']['count'];
        $decided = $metrics['validation_decided']['count'];
        $rated = $metrics['validation_rated']['count'];
        $average = $validation['average'];
        $user = $request->user();

        return $this->json([
            ...$extra,
            'filters' => $filters, 'metrics' => array_values($metrics), 'actions' => config('reporting.actions'),
            'sentiment_distribution' => [
                'total' => array_sum($sentimentCounts), 'metrics' => array_keys($sentimentMetrics),
            ],
            'response_coverage' => ['decided' => $decided, 'eligible' => $eligible, 'percentage' => $eligible === 0 ? null : round(100 * $decided / $eligible, 1)],
            'outcomes' => $this->outcomes($request, $filters, $metrics),
            'satisfaction' => ['rated' => $rated, 'average' => $average, 'scale' => 5],
            'can_export' => $this->reports->allowed($request, 'report.export'),
            'branches' => $this->access->scope($user, DB::table('branches'), 'id', departmentColumn: null, permission: 'report.view')->orderBy('name')->get(['id', 'name']),
            'departments' => $this->access->scope($user, DB::table('departments'), 'branch_id', 'id', 'report.view')->orderBy('name')->get(['id', 'name', 'branch_id']),
        ]);
    }

    private function outcomes(Request $request, array $filters, array $metrics): array
    {
        $outcomes = [];
        foreach ([
            ['Business response rate', 'cases_responded', 'cases_received'],
            ['First-resolution SLA compliance', 'tickets_sla_met', 'tickets_sla_completed'],
            ['Customer-confirmed resolution rate', 'validation_confirmed', 'validation_eligible'],
        ] as [$label, $metric, $base]) {
            $numerator = $metrics[$metric]['count'];
            $denominator = $metrics[$base]['count'];
            $value = $denominator === 0 ? null : round(100 * $numerator / $denominator, 1);
            $unit = 'percent';
            $outcomes[] = compact('label', 'metric', 'base', 'value', 'unit', 'numerator', 'denominator');
        }

        foreach ([
            ['Average time to first acknowledgement', 'tickets_acknowledged', 'acknowledgement'],
            ['Average time to first resolution', 'tickets_sla_completed', 'internal_resolution'],
        ] as [$label, $metric, $milestone]) {
            $count = $metrics[$metric]['count'];
            $value = $count === 0 ? null : $this->reports->completionMinutes($request, $filters, $metric, $milestone);
            $unit = 'minutes';
            $outcomes[] = compact('label', 'metric', 'value', 'unit', 'count');
        }

        $count = $metrics['feedback_rated']['count'];
        $average = $count === 0 ? null : round((float) $this->reports->rows($request, $filters, 'feedback_rated')->avg('feedback.rating'), 2);
        $outcomes[] = ['label' => 'Average feedback rating', 'metric' => 'feedback_rated', 'value' => $average, 'unit' => 'rating', 'count' => $count];

        return $outcomes;
    }

    public function chart(Request $request, ReportCharts $charts, string $chart): JsonResponse
    {
        return $this->json($charts->build($request, $this->filters($request), $chart));
    }

    private function previousRange(array $filters): array
    {
        $start = Carbon::parse($filters['from'], 'UTC');
        $end = Carbon::parse($filters['to'], 'UTC');
        $days = (int) $start->diffInDays($end) + 1;

        return [
            ...$filters,
            'from' => $start->copy()->subDays($days)->toDateString(),
            'to' => $start->copy()->subDay()->toDateString(),
        ];
    }

    public function comparison(Request $request, string $metric): JsonResponse
    {
        $filters = $this->filters($request);
        $prior = $this->previousRange($filters);
        $period = function (array $range) use ($request, $metric): array {
            $rows = $this->reports->rows($request, $range, $metric);
            $counts = DB::query()->fromSub($rows, 'records')
                ->selectRaw('date(event_time) as cohort_day, count(*) as total')
                ->groupByRaw('date(event_time)')->pluck('total', 'cohort_day');
            $daily = [];
            for ($date = Carbon::parse($range['from'], 'UTC'); $date->toDateString() <= $range['to']; $date->addDay()) {
                $day = $date->toDateString();
                $daily[] = ['date' => $day, 'count' => (int) ($counts[$day] ?? 0)];
            }

            return ['filters' => $range, 'count' => (int) $counts->sum(), 'daily' => $daily];
        };
        $current = $period($filters);
        $previous = $period($prior);
        $difference = $current['count'] - $previous['count'];

        return $this->json([
            'current' => $current, 'previous' => $previous, 'difference' => $difference,
            'change_percent' => $previous['count'] === 0 ? null : round(100 * $difference / $previous['count'], 1),
        ]);
    }

    public function detail(Request $request, string $metric): JsonResponse
    {
        $filters = $this->filters($request);
        $page = $this->reports->rows($request, $filters, $metric)->orderByDesc('event_time')->orderByDesc('record_id')->paginate(25);
        [, $kind] = config('reporting.metrics')[$metric];
        [$allowed, $path, $parameter] = $this->reports->destinations($request, $kind, collect($page->items())->pluck('record_id')->all());
        $rows = collect($page->items())->map(function (object $row) use ($allowed, $path, $parameter): array {
            $destination = isset($allowed[$row->record_id]) ? ['path' => $path, 'query' => [$parameter => $row->reference]] : null;

            return [...$this->projection($row), 'destination' => $destination];
        });

        $exportable = $this->reports->allowed($request, 'report.export')
            ? $this->reports->rows($request, $filters, $metric, export: true)->count() : 0;

        return $this->json([
            'data' => $rows, 'total' => $page->total(), 'page' => $page->currentPage(),
            'has_more' => $page->hasMorePages(), 'exportable_count' => $exportable,
        ]);
    }

    public function export(Request $request, string $metric): StreamedResponse
    {
        $filters = $this->filters($request);
        abort_unless($this->reports->allowed($request, 'report.export'), 403);
        if (isset($filters['branch_id']) || isset($filters['department_id'])) {
            $department = $filters['department_id'] ?? null;
            $scope = $department === null
                ? $this->access->scope($request->user(), DB::table('branches'), 'id', departmentColumn: null, permission: 'report.export')
                : $this->access->scope($request->user(), DB::table('departments')->where('id', $department), 'branch_id', 'id', 'report.export');
            if (isset($filters['branch_id'])) {
                $scope->where($department === null ? 'id' : 'branch_id', $filters['branch_id']);
            }
            abort_unless($scope->exists(), 403);
        }
        $query = $this->reports->rows($request, $filters, $metric, export: true)->orderByDesc('event_time')->orderByDesc('record_id');
        $limit = config('reporting.export_limit');
        abort_if((clone $query)->count() > $limit, 422, 'Narrow the report period or scope before exporting.');
        DB::table('audit_events')->insert([
            'actor_id' => $request->user()->id, 'action' => 'report.exported', 'resource_id' => $metric,
            'changed_fields' => json_encode($filters, JSON_THROW_ON_ERROR), 'occurred_at' => now(),
        ]);

        return response()->streamDownload(function () use ($query, $limit): void {
            $stream = fopen('php://output', 'wb');
            fputcsv($stream, ['Reference', 'Branch', 'Department', 'Status', 'Cohort date (UTC)', 'Rating'], escape: '');
            foreach ($query->limit($limit)->cursor() as $row) {
                $safe = array_map(function ($value) {
                    return is_string($value) && preg_match('/^(?:[\pZ\x00-\x20]*[=+\-@]|[\t\r\n])/u', $value) ? "'".$value : $value;
                }, $this->projection($row));
                fputcsv($stream, $safe, escape: '');
            }
            fclose($stream);
        }, 'yaandu-'.$metric.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    private function projection(object $row): array
    {
        return [
            'reference' => $row->reference, 'branch' => $row->branch, 'department' => $row->department,
            'status' => $row->status, 'event_time' => Carbon::parse($row->event_time, 'UTC')->toISOString(), 'rating' => $row->rating,
        ];
    }

    private function filters(Request $request): array
    {
        abort_unless($this->reports->allowed($request), 403);
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'department_id' => ['nullable', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'aspect_topic' => ['nullable', 'string', Rule::in(app(LanguageRules::class)->topics())],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);
        unset($filters['page']);

        return $this->reports->period($filters);
    }

    private function json(array $payload): JsonResponse
    {
        return response()->json($payload)->header('Cache-Control', 'no-store');
    }
}
