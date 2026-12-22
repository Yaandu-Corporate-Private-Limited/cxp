<?php

namespace App\Modules\Reports;

use App\Modules\Access\StaffAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RoleDashboardController
{
    public function __invoke(Request $request, StaffAccess $access, ReportQueries $reports): JsonResponse
    {
        abort_unless($reports->allowed($request), 403);
        $input = $request->validate([
            'role' => ['sometimes', 'string', 'max:48'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $user = $request->user();
        $layouts = config('dashboards');
        if (! $access->allows($user, 'organisation.manage')) {
            $layouts = array_intersect_key($layouts, array_fill_keys($access->rolesFor($user, 'report.view'), true));
        }
        $role = $input['role'] ?? array_key_first($layouts);
        abort_if($role !== null && ! isset($layouts[$role]), 404);

        $choices = [];
        foreach ($layouts as $key => [$label]) {
            $choices[] = compact('key', 'label');
        }

        $filters = $reports->period(array_intersect_key($input, ['branch_id' => true]));
        $navigation = $request->boolean('navigation');
        $metrics = [];
        foreach ($layouts[$role][1] ?? [] as $key) {
            if ($navigation && ! in_array($key, ['feedback_new', 'cases_open', 'tickets_overdue'], true)) {
                continue;
            }
            [$label, , $definition] = config('reporting.metrics')[$key];
            $count = $reports->rows($request, $filters, $key)->count();
            $metrics[] = compact('key', 'label', 'definition', 'count');
        }

        $decisions = ! $navigation && in_array('validation_confirmed', $layouts[$role][1] ?? [], true)
            ? $reports->rows($request, $filters, 'validation_decided')->count()
            : null;

        return response()->json(['decision_count' => $decisions, 'roles' => $choices, 'selected' => $role, 'filters' => $filters, 'metrics' => $metrics])
            ->header('Cache-Control', 'no-store');
    }
}
