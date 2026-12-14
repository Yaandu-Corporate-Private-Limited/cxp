<?php

namespace App\Modules\Reports;

use App\Modules\Access\StaffAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ReportBuilderController
{
    public function __construct(private ReportQueries $reports, private StaffAccess $access) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:100000']]);
        $page = $this->owned($request)->orderByDesc('id')->simplePaginate(20);
        $choices = [];
        foreach (config('reporting.metrics') as $key => [$label]) {
            $choices[] = compact('key', 'label');
        }

        return $this->json([
            'data' => $page->getCollection()->map($this->projection(...)),
            'page' => $page->currentPage(), 'has_more' => $page->hasMorePages(), 'metrics' => $choices,
            'branches' => $this->access->scope($request->user(), DB::table('branches'), 'id', departmentColumn: null, permission: 'report.view')
                ->orderBy('name')->get(['id', 'name']),
            'departments' => $this->access->scope($request->user(), DB::table('departments'), 'branch_id', 'id', 'report.view')
                ->orderBy('name')->get(['id', 'name', 'branch_id']),
        ]);
    }

    public function save(Request $request, ?string $reference = null): JsonResponse
    {
        $query = $this->owned($request);
        $current = $reference === null ? null : (clone $query)->where('reference', $reference)->firstOrFail();
        $input = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'revision' => $current ? ['required', 'integer', 'min:1'] : ['prohibited'],
        ]);
        $definition = $this->definition($request);
        $values = ['name' => $input['name'], 'definition' => json_encode($definition, JSON_THROW_ON_ERROR), 'updated_at' => now()];

        if ($current === null) {
            $reference = (string) Str::ulid();
            DB::table('saved_reports')->insert([
                ...$values, 'reference' => $reference, 'owner_id' => $request->user()->id,
                'revision' => 1, 'created_at' => now(),
            ]);
        } else {
            $updated = (clone $query)->where('id', $current->id)->where('revision', $input['revision'])
                ->update([...$values, 'revision' => DB::raw('revision + 1')]);
            abort_unless($updated === 1, 409, 'This report changed. Reload before saving.');
        }

        return $this->json(['data' => $this->projection($query->where('reference', $reference)->firstOrFail())], $current ? 200 : 201);
    }

    public function preview(Request $request): JsonResponse
    {
        $definition = $this->definition($request);
        $to = now('UTC')->startOfDay();
        $filters = [
            'from' => $to->copy()->subDays($definition['days'] - 1)->toDateString(),
            'to' => $to->toDateString(),
            'branch_id' => $definition['branch_id'],
            'department_id' => $definition['department_id'],
        ];
        $metrics = [];
        foreach ($definition['metrics'] as $key) {
            [$label, , $description] = config('reporting.metrics')[$key];
            $count = $this->reports->rows($request, $filters, $key)->count();
            $metrics[] = compact('key', 'label', 'description', 'count');
        }

        return $this->json(compact('filters', 'metrics'));
    }

    public function delete(Request $request, string $reference): JsonResponse
    {
        $deleted = $this->owned($request)->where('reference', $reference)->delete();
        abort_unless($deleted === 1, 404);

        return $this->json(['message' => 'Saved report removed.']);
    }

    private function owned(Request $request): Builder
    {
        abort_unless($this->reports->allowed($request), 403);

        return DB::table('saved_reports')->where('owner_id', $request->user()->id);
    }

    private function definition(Request $request): array
    {
        abort_unless($this->reports->allowed($request), 403);
        $input = $request->validate([
            'metrics' => ['required', 'array', 'list', 'max:12'],
            'metrics.*' => ['required', 'string', 'distinct', Rule::in(array_keys(config('reporting.metrics')))],
            'days' => ['required', 'integer', 'between:1,366'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'department_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $branch = isset($input['branch_id']) ? (int) $input['branch_id'] : null;
        $department = isset($input['department_id']) ? (int) $input['department_id'] : null;
        if ($branch !== null) {
            abort_unless($this->access->scope($request->user(), DB::table('branches'), 'id', departmentColumn: null, permission: 'report.view')
                ->where('id', $branch)->exists(), 403);
        }
        if ($department !== null) {
            abort_unless($this->access->scope($request->user(), DB::table('departments'), 'branch_id', 'id', 'report.view')
                ->where('id', $department)->when($branch, fn (Builder $scope) => $scope->where('branch_id', $branch))->exists(), 403);
        }

        return ['metrics' => $input['metrics'], 'days' => (int) $input['days'], 'branch_id' => $branch, 'department_id' => $department];
    }

    private function projection(object $row): array
    {
        return [
            'reference' => $row->reference, 'name' => $row->name, 'revision' => (int) $row->revision,
            'definition' => json_decode($row->definition, true, flags: JSON_THROW_ON_ERROR),
        ];
    }

    private function json(array $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status)->header('Cache-Control', 'no-store');
    }
}
