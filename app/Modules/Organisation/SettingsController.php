<?php

namespace App\Modules\Organisation;

use DateTimeZone;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
            'address' => ['nullable', 'string', 'max:500'],
            'website' => ['nullable', 'string', 'max:255', 'url:http,https'],
            'contact_email' => ['nullable', 'email', 'max:254'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'font' => ['nullable', Rule::in(['montserrat', 'system', 'serif'])],
            'logo' => ['nullable', 'string', 'max:350000'],
            'locale' => ['required', Rule::in(['en', 'ta'])],
        ]);

        if (isset($values['logo'])) {
            $this->validateLogo($values['logo']);
        }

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

    private function validateLogo(string $logo): void
    {
        [$header, $encoded] = array_pad(explode(',', $logo, 2), 2, '');
        $data = base64_decode($encoded, true);
        $image = $data !== false && strlen($data) <= 262144 ? @getimagesizefromstring($data) : false;
        if (! $image || ! in_array($image['mime'], ['image/png', 'image/jpeg', 'image/webp'], true)
            || $header !== 'data:'.$image['mime'].';base64' || max($image[0], $image[1]) > 2048) {
            throw ValidationException::withMessages(['logo' => 'Choose a PNG, JPEG or WebP up to 256 KB and 2048 pixels on each side.']);
        }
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
