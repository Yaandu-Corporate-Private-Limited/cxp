<?php

namespace App\Modules\Workflow;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WorkflowPolicyController
{
    public function index(): JsonResponse
    {
        return response()->json([
            'policies' => DB::table('workflow_versions')->orderByDesc('id')->limit(100)->get()
                ->map(fn (object $row) => [...(array) $row, 'definition' => json_decode($row->definition, true, flags: JSON_THROW_ON_ERROR)]),
            'edges' => config('workflow.edges'), 'milestones' => config('workflow.milestones'),
        ]);
    }

    public function publish(Request $request): JsonResponse
    {
        $values = $this->validatedDraft($request);

        $department = $values['department_id'] ?? null;
        $priority = $values['priority'] ?? null;
        $scope = ($department ?? '*').':'.($priority ?? '*');
        $id = DB::transaction(function () use ($request, $values, $department, $priority, $scope): int {
            DB::table('organisation_settings')->where('id', 1)->lockForUpdate()->firstOrFail();
            $version = (int) DB::table('workflow_versions')->where('scope_key', $scope)->max('version') + 1;
            $definition = array_intersect_key($values, array_flip(['transitions', 'sla_minutes', 'reminder_minutes', 'escalation_minutes']));

            return DB::table('workflow_versions')->insertGetId([
                'scope_key' => $scope, 'department_id' => $department, 'priority' => $priority,
                'version' => $version, 'name' => $values['name'], 'definition' => json_encode($definition, JSON_THROW_ON_ERROR),
                'published_by' => $request->user()->id, 'published_at' => now(),
            ]);
        });

        return response()->json(['id' => $id, 'message' => 'Workflow version published.'], 201);
    }

    public function validateDraft(Request $request): JsonResponse
    {
        $this->validatedDraft($request);

        return response()->json(['message' => 'Workflow draft is valid.']);
    }

    private function validatedDraft(Request $request): array
    {
        $edges = config('workflow.edges');
        $milestones = array_keys(config('workflow.milestones'));
        $values = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('active', true)],
            'priority' => ['nullable', Rule::in(config('casework.priorities'))],
            'transitions' => ['required', 'array:'.implode(',', array_keys($edges))],
            'transitions.*' => ['required', 'array:permission,reason_required'],
            'transitions.*.permission' => ['required', Rule::in(['work', 'verify', 'manage'])],
            'transitions.*.reason_required' => ['required', 'boolean'],
            'sla_minutes' => ['required', 'array:'.implode(',', $milestones), 'required_array_keys:'.implode(',', $milestones)],
            'sla_minutes.*' => ['required', 'integer', 'between:1,10080'],
            'reminder_minutes' => ['required', 'integer', 'between:0,10080'],
            'escalation_minutes' => ['required', 'integer', 'between:1,10080'],
        ]);
        foreach ($values['transitions'] as $edge => $rule) {
            if ($edges[$edge] === 'verify' && $rule['permission'] !== 'verify') {
                throw ValidationException::withMessages(['transitions' => 'Verification and reopening paths must remain restricted to verifiers.']);
            }
        }
        $transition = $values['transitions'];
        $acknowledge = isset($transition['open:acknowledged']);
        $correctiveAction = isset($transition['in_progress:action_in_progress']);
        if ((! $acknowledge && ! isset($transition['open:in_progress']))
            || ($acknowledge && ! isset($transition['acknowledged:in_progress']))
            || (! $correctiveAction && ! isset($transition['in_progress:pending_verification']))
            || ($correctiveAction && ! isset($transition['action_in_progress:pending_verification']))
            || ! isset($transition['pending_verification:resolved'])) {
            throw ValidationException::withMessages(['transitions' => 'Every enabled work path must lead through investigation and independent verification.']);
        }

        return $values;
    }
}
