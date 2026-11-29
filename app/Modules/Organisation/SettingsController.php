<?php

namespace App\Modules\Organisation;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SettingsController
{
    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->settings()->first()]);
    }

    public function update(Request $request): JsonResponse
    {
        $values = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'industry' => ['required', 'string', 'max:80'],
            'timezone' => ['required', 'timezone'],
            'locale' => ['required', Rule::in(['en', 'ta'])],
        ]);

        DB::transaction(function () use ($request, $values): void {
            $current = (array) $this->settings()->lockForUpdate()->first();
            $changed = array_diff_assoc($values, $current);
            if ($changed === []) {
                return;
            }

            $this->settings()->update([...$changed, 'updated_at' => now()]);
            DB::table('audit_events')->insert([
                'actor_id' => $request->user()->id,
                'action' => 'organisation.settings.updated',
                'resource_id' => '1',
                'changed_fields' => json_encode(array_keys($changed), JSON_THROW_ON_ERROR),
                'occurred_at' => now(),
            ]);
        });

        return $this->show();
    }

    private function settings(): Builder
    {
        return DB::table('organisation_settings')->where('id', 1);
    }
}
