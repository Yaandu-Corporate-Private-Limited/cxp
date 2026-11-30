<?php

namespace App\Modules\Operations;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Throwable;

class OperationsConsoleController
{
    public function status(OperationalHealth $health, MasterSupervisorRepository $supervisors, ProductEdition $edition): JsonResponse
    {
        $checks = $health->checks();

        return response()->json([
            'database' => $checks['database'],
            'queue' => $checks['queue'],
            'worker' => $this->workerStatus($supervisors, $checks['queue']),
            'edition' => $edition->name(),
            'release' => config('app.version'),
            'classification' => [
                'enabled' => (bool) config('feedback_ai.enabled'),
                'service_enabled' => (bool) config('feedback_ai.use_service'),
                'confidence_threshold' => (float) config('feedback_ai.confidence_threshold'),
            ],
        ]);
    }

    public function audit(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'before' => ['sometimes', 'integer', 'min:1'],
            'action' => ['sometimes', 'string', 'max:80', 'regex:/^[a-zA-Z0-9_.-]+$/D'],
        ]);
        $rows = DB::table('audit_events')
            ->when(isset($filters['before']), fn ($query) => $query->where('id', '<', $filters['before']))
            ->when(isset($filters['action']), fn ($query) => $query->where('action', $filters['action']))
            ->orderByDesc('id')->limit(26)->get(['id', 'actor_id', 'action', 'resource_id', 'occurred_at']);
        $page = $rows->take(25)->map(fn (object $row): array => [
            'id' => $row->id,
            'actor_id' => $row->actor_id,
            'action' => $row->action,
            'resource_id' => $row->resource_id,
            'occurred_at' => Carbon::parse($row->occurred_at, 'UTC')->toISOString(),
        ]);

        return response()->json(['data' => $page, 'next_before' => $rows->count() > 25 ? $page->last()['id'] : null]);
    }

    public function retention(FeedbackRetention $retention): JsonResponse
    {
        $runs = DB::table('retention_runs')->where('scope', 'feedback')->orderByDesc('id')->limit(10)
            ->get(['id', 'cutoff', 'deleted', 'deferred', 'completed_at'])
            ->map(fn (object $run): array => [
                'id' => $run->id,
                'cutoff' => Carbon::parse($run->cutoff, 'UTC')->toISOString(),
                'deleted' => $run->deleted,
                'deferred' => $run->deferred,
                'completed_at' => $run->completed_at === null ? null : Carbon::parse($run->completed_at, 'UTC')->toISOString(),
            ]);

        return response()->json(['preview' => $retention->preview(), 'runs' => $runs]);
    }

    private function workerStatus(MasterSupervisorRepository $supervisors, bool $queueReachable): string
    {
        if (config('queue.default') !== 'redis') {
            return 'not_configured';
        }
        if (! $queueReachable) {
            return 'unavailable';
        }

        try {
            $masters = $supervisors->all();
        } catch (Throwable) {
            return 'unavailable';
        }

        if (! $masters) {
            return 'inactive';
        }

        return collect($masters)->contains(fn (object $master): bool => $master->status === 'paused') ? 'paused' : 'running';
    }
}
