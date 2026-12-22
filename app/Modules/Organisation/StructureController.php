<?php

namespace App\Modules\Organisation;

use App\Modules\Access\StaffAccess;
use DateTimeZone;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StructureController
{
    public function __construct(private StaffAccess $access) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if (in_array($request->query('options'), ['branches', 'departments', 'categories'], true)) {
            $options = $request->query('options');
            $data = ['branches' => $this->access->scope($user, DB::table('branches'), 'id', null, 'structure.view')
                ->orderBy('name')->get(['id', 'name', 'active'])];
            if ($options !== 'branches') {
                $data['departments'] = $this->access->scope($user, DB::table('departments'), 'branch_id', 'id', 'structure.view')
                    ->orderBy('name')->get(['id', 'branch_id', 'name', 'active']);
            }
            if ($options === 'categories') {
                $data['categories'] = $this->access->scope($user, DB::table('service_categories'), 'branch_id', 'department_id', 'structure.view')
                    ->orderBy('service')->orderBy('category')->get(['id', 'branch_id', 'department_id', 'service', 'category']);
            }

            return response()->json($data);
        }

        return response()->json([
            'editable_branches' => $this->access->scope($user, DB::table('branches'), 'id', departmentColumn: null, permission: 'branch.edit')->pluck('id'),
            'timezones' => DateTimeZone::listIdentifiers(),
            'can_export' => $this->access->verified($user) && (
                $this->access->allows($user, 'structure.export')
                || $this->access->scope($user, DB::table('branches'), 'id', departmentColumn: null, permission: 'structure.export')->exists()
            ),
            'branches' => $this->access->scope($user, DB::table('branches'), 'id', null, 'structure.view')->orderBy('name')->get()->map($this->format(...)),
            'departments' => $this->access->scope($user, DB::table('departments'), 'branch_id', 'id', 'structure.view')->orderBy('name')->get()->map($this->format(...)),
            'categories' => $this->access->scope($user, DB::table('service_categories'), 'branch_id', 'department_id', 'structure.view')->orderBy('service')->orderBy('category')->get(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $user = $request->user();
        $branches = $this->access->scope($user, DB::table('branches'), 'id', departmentColumn: null, permission: 'structure.export');
        abort_unless($this->access->allows($user, 'structure.export') || (clone $branches)->exists(), 403);
        $departments = $this->access->scope($user, DB::table('departments'), 'branch_id', 'id', 'structure.export');
        $this->audit($request, 'organisation.structure.exported', 1, []);

        return response()->streamDownload(function () use ($branches, $departments): void {
            $stream = fopen('php://output', 'wb');
            fputcsv($stream, ['Type', 'Branch ID', 'Code', 'Name'], escape: '');
            foreach ($branches->orderBy('id')->cursor() as $branch) {
                fputcsv($stream, ['Branch', $branch->id, $this->csvCell($branch->code), $this->csvCell($branch->name)], escape: '');
            }
            foreach ($departments->orderBy('id')->cursor() as $department) {
                fputcsv($stream, ['Department', $department->branch_id, $this->csvCell($department->code), $this->csvCell($department->name)], escape: '');
            }
            fclose($stream);
        }, 'organisation-structure.csv', ['Content-Type' => 'text/csv']);
    }

    private function csvCell(string $value): string
    {
        return preg_match('/^[\s\x{FEFF}]*[=+@-]|^[\t\r\n]/u', $value) ? "'".$value : $value;
    }

    public function showBranch(Request $request, int $id): JsonResponse
    {
        $branch = $this->access->scope($request->user(), DB::table('branches'), 'id', null, 'structure.view')->where('id', $id)->firstOrFail();

        return response()->json(['data' => $this->format($branch)]);
    }

    public function showDepartment(Request $request, int $id): JsonResponse
    {
        $department = $this->access->scope($request->user(), DB::table('departments'), 'branch_id', 'id', 'structure.view')->where('id', $id)->firstOrFail();

        return response()->json(['data' => $this->format($department)]);
    }

    public function saveBranch(Request $request, ?int $id = null): JsonResponse
    {
        abort_unless($this->access->allows($request->user(), 'branch.edit', $id), 403);
        $manager = $this->access->allows($request->user(), 'organisation.manage');

        $record = DB::transaction(function () use ($request, $id, $manager): object {
            $this->lockStructure();
            $existing = $id === null ? null : DB::table('branches')->where('id', $id)->firstOrFail();
            $values = $request->validate([
                'name' => ['required', 'string', 'max:120'],
                'code' => ['required', 'alpha_dash:ascii', 'max:32', Rule::unique('branches')->ignore($id)],
                'timezone' => ['required', 'timezone'],
                'address' => ['nullable', 'string', 'max:500'],
                'parent_id' => ['nullable', 'integer', Rule::exists('branches', 'id')],
                'active' => ['required', 'boolean'],
                'holidays' => ['nullable', 'array', 'list', 'max:366'],
                'holidays.*' => ['required', 'date_format:Y-m-d', 'distinct'],
                ...$this->hoursRules(),
            ]);
            abort_unless($manager || (bool) $existing->active === (bool) $values['active'], 403);
            abort_unless($manager || (int) $existing->parent_id === (int) ($values['parent_id'] ?? null), 403);
            $this->ensureAcyclic(DB::table('branches'), $id, $values['parent_id'] ?? null);

            return $this->save(DB::table('branches'), $request, 'branch', $id, $values, ['hours', 'holidays']);
        });

        return response()->json(['data' => $record], $id === null ? 201 : 200);
    }

    public function saveDepartment(Request $request, int $branch, ?int $id = null): JsonResponse
    {
        abort_unless($this->access->allows($request->user(), 'department.edit', $branch, $id), 403);
        $record = DB::transaction(function () use ($request, $branch, $id): object {
            $this->lockStructure();
            DB::table('branches')->where('id', $branch)->firstOrFail();
            $query = DB::table('departments')->where('branch_id', $branch);
            if ($id !== null) {
                (clone $query)->where('id', $id)->firstOrFail();
            }
            $values = $request->validate([
                'name' => ['required', 'string', 'max:120'],
                'code' => ['required', 'alpha_dash:ascii', 'max:32', Rule::unique('departments')->where('branch_id', $branch)->ignore($id)],
                'parent_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('branch_id', $branch)],
                'active' => ['required', 'boolean'],
                ...$this->hoursRules(),
            ]);
            $this->ensureAcyclic($query, $id, $values['parent_id'] ?? null);

            return $this->save($query, $request, 'department', $id, [...$values, 'branch_id' => $branch], ['hours']);
        });

        return response()->json(['data' => $record], $id === null ? 201 : 200);
    }

    public function saveCategory(Request $request, int $branch, ?int $id = null): JsonResponse
    {
        abort_unless($this->access->allows($request->user(), 'department.edit', $branch), 403);
        $record = DB::transaction(function () use ($request, $branch, $id): object {
            $this->lockStructure();
            $query = DB::table('service_categories')->where('branch_id', $branch);
            if ($id !== null) {
                (clone $query)->where('id', $id)->firstOrFail();
            }
            $values = $request->validate([
                'department_id' => ['required', 'integer', Rule::exists('departments', 'id')->where('branch_id', $branch)],
                'service' => ['required', 'string', 'max:120'],
                'category' => ['required', 'string', 'max:120', Rule::unique('service_categories')
                    ->where('branch_id', $branch)->where('service', is_string($request->input('service')) ? $request->input('service') : '')->ignore($id)],
            ]);

            return $this->save($query, $request, 'service-category', $id, [...$values, 'branch_id' => $branch]);
        });

        return response()->json(['data' => $record], $id === null ? 201 : 200);
    }

    public function templates(): JsonResponse
    {
        $templates = config('industry_templates');

        return response()->json([
            'templates' => array_keys($templates),
            'previews' => array_map(static fn (array $departments): array => array_values(array_map(
                static fn (array $department): array => [
                    'name' => $department['name'],
                    'categories' => $department['categories'],
                ],
                $departments,
            )), $templates),
        ]);
    }

    public function applyTemplate(Request $request, int $branch): JsonResponse
    {
        $template = $request->validate(['template' => ['required', Rule::in(array_keys(config('industry_templates')))]])['template'];
        DB::transaction(function () use ($request, $branch, $template): void {
            $this->lockStructure();
            DB::table('branches')->where('id', $branch)->firstOrFail();
            foreach (config('industry_templates')[$template] as $code => $definition) {
                $department = DB::table('departments')->where('branch_id', $branch)->where('code', $code)->value('id');
                if ($department === null) {
                    $department = DB::table('departments')->insertGetId([
                        'branch_id' => $branch, 'code' => $code, 'name' => $definition['name'],
                    ]);
                }
                foreach ($definition['categories'] as $category) {
                    DB::table('service_categories')->insertOrIgnore([
                        'branch_id' => $branch, 'department_id' => $department,
                        'service' => $definition['name'], 'category' => $category,
                    ]);
                }
            }
            $this->audit($request, 'branch.template.applied', $branch, ['template']);
        });

        return response()->json(['message' => 'Template applied.']);
    }

    private function hoursRules(): array
    {
        return [
            'hours' => ['nullable', 'array:mon,tue,wed,thu,fri,sat,sun'],
            'hours.*' => ['required', 'array:opens,closes'],
            'hours.*.opens' => ['required', 'date_format:H:i'],
            'hours.*.closes' => ['required', 'date_format:H:i', 'after:hours.*.opens'],
        ];
    }

    private function ensureAcyclic(Builder $query, ?int $id, ?int $parent): void
    {
        while ($parent !== null) {
            if ($parent === $id) {
                throw ValidationException::withMessages(['parent_id' => 'The hierarchy cannot contain a cycle.']);
            }
            $value = (clone $query)->where('id', $parent)->value('parent_id');
            $parent = $value === null ? null : (int) $value;
        }
    }

    private function lockStructure(): void
    {
        DB::table('organisation_settings')->where('id', 1)->lockForUpdate()->firstOrFail();
    }

    private function save(Builder $query, Request $request, string $type, ?int $id, array $values, array $json = []): object
    {
        foreach ($json as $field) {
            if (isset($values[$field])) {
                $values[$field] = json_encode($values[$field], JSON_THROW_ON_ERROR);
            }
        }
        $creating = $id === null;
        if ($creating) {
            $id = $query->insertGetId($values);
        } else {
            (clone $query)->where('id', $id)->update($values);
        }
        $this->audit($request, $type.($creating ? '.created' : '.updated'), $id, array_keys($values));

        return $this->format($query->where('id', $id)->firstOrFail());
    }

    private function format(object $record): object
    {
        foreach (['hours', 'holidays'] as $field) {
            if (isset($record->{$field})) {
                $record->{$field} = json_decode($record->{$field}, true, flags: JSON_THROW_ON_ERROR);
            }
        }

        return $record;
    }

    private function audit(Request $request, string $action, int $resource, array $fields): void
    {
        DB::table('audit_events')->insert([
            'actor_id' => $request->user()->id, 'action' => $action, 'resource_id' => (string) $resource,
            'changed_fields' => json_encode($fields, JSON_THROW_ON_ERROR), 'occurred_at' => now(),
        ]);
    }
}
