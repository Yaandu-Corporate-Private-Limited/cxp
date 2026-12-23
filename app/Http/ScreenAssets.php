<?php

namespace App\Http;

use Illuminate\Support\Facades\Vite;

final class ScreenAssets
{
    // Only preload the current screen's static imports. Dynamic imports remain lazy.
    public static function modules(string $path): array
    {
        $manifest = public_path('build/manifest.json');
        if (Vite::isRunningHot() || ! is_file($manifest)) {
            return [];
        }

        $assets = json_decode(file_get_contents($manifest), true, flags: JSON_THROW_ON_ERROR);
        $screen = match ($path) {
            'login', 'forgot-password', 'sso/challenge', 'reset-password' => 'SignIn',
            'accept-invitation' => 'Invitation',
            'feedback' => 'PublicFeedback',
            'track' => 'CustomerPortal',
            default => 'Workspace',
        };
        $queue = ["resources/js/views/$screen.vue"];
        if ($screen === 'Workspace') {
            $view = match ($path) {
                'dashboards' => 'RoleDashboards',
                'operations' => 'OperationsConsole',
                'improvement' => 'ImprovementPlans',
                'setup' => 'SetupWizard',
                default => str_replace(' ', '', ucwords(str_replace('-', ' ', $path))),
            };
            $queue[] = "resources/js/views/$view.vue";
        }
        $links = [];
        while ($key = array_pop($queue)) {
            if ($key === 'resources/js/main.ts' || isset($links[$key]) || ! isset($assets[$key])) {
                continue;
            }
            $links[$key] = asset('build/'.$assets[$key]['file']);
            array_push($queue, ...($assets[$key]['imports'] ?? []));
        }

        return array_values($links);
    }
}
