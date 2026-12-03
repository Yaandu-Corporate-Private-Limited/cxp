<?php

namespace App\Modules\Workflow;

use Illuminate\Support\Facades\DB;

class NotificationTemplates
{
    public function all(): array
    {
        $defaults = config('workflow.templates');
        $latest = DB::table('notification_template_versions')->select('template')->selectRaw('max(revision) as revision')->groupBy('template');
        $versions = DB::table('notification_template_versions as version')->joinSub($latest, 'latest', function ($join): void {
            $join->on('latest.template', '=', 'version.template')->on('latest.revision', '=', 'version.revision');
        })->whereIn('version.template', array_keys($defaults))
            ->get(['version.template', 'version.revision', 'version.message'])->keyBy('template');

        $templates = [];
        foreach ($defaults as $key => $default) {
            $templates[] = $this->projection($key, $default, $versions->get($key));
        }

        return $templates;
    }

    public function message(string $template): string
    {
        return $this->latest($template)?->message ?? config('workflow.templates.'.$template);
    }

    public function publish(string $template, int $revision, ?string $message, int $actor): array
    {
        return DB::transaction(function () use ($template, $revision, $message, $actor): array {
            DB::table('organisation_settings')->where('id', 1)->lockForUpdate()->firstOrFail();
            $default = config('workflow.templates.'.$template);
            $current = $this->latest($template);
            abort_unless((int) ($current?->revision ?? 0) === $revision, 409, 'This template changed. Reload before editing.');
            if ($current?->message === $message) {
                return $this->projection($template, $default, $current);
            }

            $version = ['template' => $template, 'revision' => $revision + 1, 'message' => $message, 'updated_by' => $actor, 'updated_at' => now()];
            DB::table('notification_template_versions')->insert($version);
            DB::table('audit_events')->insert([
                'actor_id' => $actor, 'action' => $message === null ? 'notification.template.reset' : 'notification.template.updated',
                'resource_id' => $template, 'changed_fields' => '["message"]', 'occurred_at' => now(),
            ]);

            return $this->projection($template, $default, (object) $version);
        });
    }

    private function latest(string $template): ?object
    {
        return DB::table('notification_template_versions')->where('template', $template)
            ->orderByDesc('revision')->first(['revision', 'message']);
    }

    private function projection(string $template, string $default, ?object $version): array
    {
        return [
            'key' => $template, 'default_message' => $default, 'message' => $version?->message ?? $default,
            'customised' => $version?->message !== null, 'revision' => (int) ($version?->revision ?? 0),
        ];
    }
}
