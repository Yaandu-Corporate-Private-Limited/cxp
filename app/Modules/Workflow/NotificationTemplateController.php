<?php

namespace App\Modules\Workflow;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationTemplateController
{
    public function index(NotificationTemplates $templates): JsonResponse
    {
        return response()->json(['data' => $templates->all()]);
    }

    public function publish(Request $request, NotificationTemplates $templates, string $template): JsonResponse
    {
        abort_unless(array_key_exists($template, config('workflow.templates')), 404);
        $values = $request->validate([
            'revision' => ['required', 'integer', 'min:0', 'max:2147483646'],
            'operation' => ['required', 'in:save,reset'],
            'message' => ['required_if:operation,save', 'prohibited_if:operation,reset', 'nullable', 'string', 'min:3', 'max:140', 'not_regex:/[\\x00-\\x1f\\x7f]/'],
        ]);

        return response()->json(['data' => $templates->publish(
            $template, (int) $values['revision'], $values['message'] ?? null, $request->user()->id,
        )]);
    }
}
