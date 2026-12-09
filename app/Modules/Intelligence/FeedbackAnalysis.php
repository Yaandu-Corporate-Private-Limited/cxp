<?php

namespace App\Modules\Intelligence;

use Illuminate\Support\Facades\DB;

class FeedbackAnalysis
{
    public static function recommendedPriority(string $sentiment, string $priority, ?int $rating): string
    {
        return $priority === 'normal' && ($sentiment === 'negative' || ($rating !== null && $rating <= 2))
            ? 'high'
            : $priority;
    }

    public function enqueue(int $feedbackId, string $source, string $text): void
    {
        if (! config('feedback_ai.enabled') || ! in_array($source, config('feedback_ai.sources'), true)) {
            return;
        }

        DB::table('feedback_analyses')->insertOrIgnore([
            'feedback_id' => $feedbackId,
            'critical_hint' => app(LanguageRules::class)->isCritical($text),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function targets(int $branch): array
    {
        return DB::table('departments as dept')
            ->leftJoin('service_categories as service', 'service.department_id', '=', 'dept.id')
            ->where('dept.branch_id', $branch)->where('dept.active', true)
            ->orderBy('dept.id')->orderBy('service.id')->limit(150)
            ->get(['dept.id as department_id', 'dept.name as department', 'service.id as category_id', 'service.category'])
            ->map(fn (object $row): array => [
                'department_id' => (int) $row->department_id,
                'department' => $row->department,
                'category_id' => $row->category_id === null ? null : (int) $row->category_id,
                'category' => $row->category,
            ])->all();
    }

    public function servicePayload(object $feedback, string $text): array
    {
        [$redacted, $sensitive] = $this->redact($text);

        return [
            'text' => $redacted,
            'language_hint' => $feedback->language,
            'sensitive_redacted' => $sensitive || $feedback->contact_email !== null,
            'targets' => $this->targets((int) $feedback->branch_id),
        ];
    }

    public function redact(string $text): array
    {
        $patterns = [
            '/[\p{L}\p{N}._%+\-]+@[\p{L}\p{N}.\-]+\.[\p{L}]{2,}/u' => '[EMAIL]',
            '/(?<![\p{L}\p{N}])\+?\d(?:[\s().-]*\d){7,14}(?!\d)/u' => '[PHONE]',
            '/\b(?:mrn|uhid|aadhaar|patient\s+id|passport)\s*[:#-]?\s*[a-z0-9-]*\d[a-z0-9-]*/iu' => '[IDENTIFIER]',
        ];
        $count = 0;
        foreach ($patterns as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text, -1, $replaced) ?? $text;
            $count += $replaced;
        }

        return [$text, $count > 0];
    }
}
