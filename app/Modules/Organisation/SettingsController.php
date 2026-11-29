<?php

namespace App\Modules\Organisation;

use DateTimeZone;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SettingsController
{
    public function show(): JsonResponse
    {
        $settings = $this->settings()->firstOrFail();

        return response()->json([
            'data' => $settings,
            'options' => $this->options($settings),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $options = $this->options($this->settings()->firstOrFail());
        $values = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'industry' => ['required', 'string', 'max:80', Rule::in($options['industries'])],
            'timezone' => ['required', 'string', Rule::in($options['timezones'])],
            'display_name' => ['nullable', 'string', 'max:120'],
            'accent_colour' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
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

    private function options(object $settings): array
    {
        // Preserve an existing industry even if it predates the configuration.
        $industries = array_values(array_unique([...config('organisation.industries'), $settings->industry]));
        $timezones = DateTimeZone::listIdentifiers();
        $allowedTimezones = config('organisation.timezones');
        if ($allowedTimezones !== null) {
            $timezones = array_values(array_intersect($timezones, $allowedTimezones));
        }
        if (in_array($settings->timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)
            && ! in_array($settings->timezone, $timezones, true)) {
            $timezones[] = $settings->timezone;
        }

        return ['industries' => $industries, 'timezones' => $timezones];
    }

    private function settings(): Builder
    {
        return DB::table('organisation_settings')->where('id', 1);
    }
}
