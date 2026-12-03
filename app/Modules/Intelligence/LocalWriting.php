<?php

namespace App\Modules\Intelligence;

use Illuminate\Support\Facades\Http;
use Throwable;

class LocalWriting
{
    public function __construct(private FeedbackAnalysis $analysis, private LanguageRules $rules) {}

    public function available(): bool
    {
        return (bool) config('feedback_ai.local_writing_enabled');
    }

    public function canTranslate(object $feedback): bool
    {
        return $feedback->contact_email === null && $feedback->consent_version !== null
            && in_array($feedback->source, ['direct', 'qr', 'widget'], true);
    }

    public function transform(string $task, string $locale, string $text): string
    {
        [, $sensitive] = $this->analysis->redact($text);
        $flags = $this->rules->flags(['text' => $text, 'sensitive_redacted' => $sensitive]);
        abort_if($flags !== [], 422, 'This text requires manual handling.');

        try {
            $response = Http::asJson()->acceptJson()->connectTimeout(2)->timeout(12)
                ->withoutRedirecting()->withOptions(['proxy' => ''])
                ->withHeader('X-Yaandu-Rule-Version', $this->rules->version())
                ->post('http://ai:8000/v1/write', compact('task', 'locale', 'text'));
        } catch (Throwable) {
            abort(503, 'Local model writing is unavailable.');
        }

        abort_unless($response->successful() && $this->rules->matchesServiceVersion($response->header('X-Yaandu-Rule-Version'))
            && strlen($response->body()) <= 24000, 503, 'Local model writing is unavailable.');
        $payload = $response->json();
        $output = is_array($payload) && array_keys($payload) === ['text'] && is_string($payload['text']) ? trim($payload['text']) : '';
        abort_if($output === '' || mb_strlen($output) > 4000, 503, 'Local model writing is unavailable.');
        [, $sensitiveOutput] = $this->analysis->redact($output);
        abort_if($sensitiveOutput, 422, 'The generated text requires manual handling.');

        return $output;
    }
}
