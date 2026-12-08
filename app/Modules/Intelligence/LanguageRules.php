<?php

namespace App\Modules\Intelligence;

use Illuminate\Support\Str;
use RuntimeException;

class LanguageRules
{
    private array $rules;

    public function __construct()
    {
        $document = json_decode(file_get_contents(resource_path('ai/rules.json')), true, flags: JSON_THROW_ON_ERROR);
        $profile = $document['profiles'][config('feedback_ai.rule_profile')] ?? throw new RuntimeException('Unknown feedback rule profile.');
        $shared = $document['shared'];
        $this->rules = [
            ...$shared,
            ...$profile,
            'critical' => [...$shared['critical'], ...$profile['critical']],
            'topics' => array_replace($shared['topics'], $profile['topics']),
        ];
    }

    public function version(): string
    {
        return $this->rules['version'];
    }

    public function matchesServiceVersion(?string $version): bool
    {
        return $version === $this->version() || (($version === null || $version === '') && $this->version() === 'rules-3');
    }

    public function topics(): array
    {
        return [...array_keys($this->rules['topics']), 'general'];
    }

    public function isCritical(string $text): bool
    {
        $text = Str::lower($text);
        if ($this->contains($text, $this->rules['critical'])) {
            return true;
        }

        foreach ($this->rules['critical_patterns'] as $pattern) {
            if (preg_match('~'.$pattern.'~u', $text) === 1) {
                return true;
            }
        }

        return false;
    }

    public function isSuggestion(string $text): bool
    {
        return $this->contains(Str::lower($text), $this->rules['suggestion']);
    }

    public function flags(array $body): array
    {
        $flags = $body['sensitive_redacted'] ? ['sensitive_redacted'] : [];
        if ($this->isCritical($body['text'])) {
            $flags[] = 'critical_safety';
        }
        if ($this->contains(Str::lower($body['text']), $this->rules['instructions'])) {
            $flags[] = 'untrusted_instructions';
        }

        return $flags;
    }

    public function analyze(array $body): array
    {
        $flags = $this->flags($body);
        $critical = in_array('critical_safety', $flags, true);
        $aspects = [];
        if (! in_array('untrusted_instructions', $flags, true)) {
            $document = Str::lower($body['text']);
            $clauses = preg_split('/[.!?;\n,]+|\b(?:but|however|and)\b|ஆனால்|மற்றும்/u', $document);
            foreach ($clauses ?: [] as $clause) {
                if (trim($clause) === '') {
                    continue;
                }

                $topics = $this->isCritical($clause)
                    ? ['safety']
                    : array_keys(array_filter($this->rules['topics'], fn (array $entry): bool => $this->contains($clause, $entry['keywords'])));
                foreach ($this->rules['topics'] as $topic => $rule) {
                    if (isset($rule['context_replaces']) && in_array($rule['context_replaces'], $topics, true)
                        && $this->contains($document, $rule['keywords'])
                        && ! $this->contains($document, $rule['context_exceptions'] ?? [])) {
                        $topics[] = $topic;
                    }
                }
                $replaced = [];
                foreach ($topics as $topic) {
                    $replaced = [...$replaced, ...($this->rules['topics'][$topic]['replaces'] ?? [])];
                }
                $topics = array_values(array_unique(array_diff($topics, $replaced)));
                $sentiment = $this->sentiment($clause);
                if ($topics === [] && $sentiment === 'neutral') {
                    continue;
                }
                foreach ($topics ?: ['general'] as $topic) {
                    $aspect = $this->aspect($topic, $sentiment, $body['targets']);
                    if (! in_array($aspect, $aspects, true)) {
                        $aspects[] = $aspect;
                    }
                }
            }
        }

        $polarised = array_column(array_filter($aspects, fn (array $aspect): bool => $aspect['sentiment'] !== 'neutral'), 'topic');
        $aspects = array_values(array_filter($aspects, fn (array $aspect): bool => $aspect['sentiment'] !== 'neutral'
            || ! in_array($aspect['topic'], $polarised, true)));
        $aspects = array_slice($aspects, 0, 8);

        if ($aspects === [] && trim($body['text']) !== '' && ! in_array('untrusted_instructions', $flags, true)) {
            $aspects[] = $this->aspect('general', 'neutral', $body['targets']);
        }
        if ($critical) {
            $aspects = array_slice([
                $this->aspect('safety', 'negative', $body['targets']),
                ...array_values(array_filter($aspects, fn (array $aspect): bool => $aspect['topic'] !== 'safety')),
            ], 0, 8);
        }

        $text = str_replace(['[EMAIL]', '[PHONE]', '[IDENTIFIER]'], '', $body['text']);
        $tamil = preg_match('/[\x{0B80}-\x{0BFF}]/u', $text) === 1;
        $latin = preg_match('/[a-zA-Z]{2,}/', $text) === 1;
        $language = $tamil ? ($latin ? 'mixed' : 'ta') : ($latin ? 'en' : $body['language_hint']);
        $sentiments = array_column($aspects, 'sentiment');
        $positive = in_array('positive', $sentiments, true);
        $negative = in_array('negative', $sentiments, true);
        $overall = match (true) {
            in_array('mixed', $sentiments, true) || ($positive && $negative) => 'mixed',
            $negative => 'negative',
            $positive => 'positive',
            $aspects === [] => 'unclassified',
            default => 'neutral',
        };
        $incomplete = array_filter($aspects, fn (array $aspect): bool => $aspect['topic'] === 'general' || $aspect['department_id'] === null);

        $negativeTopics = array_unique(array_column(array_filter($aspects,
            fn (array $aspect): bool => $aspect['topic'] !== 'general' && in_array($aspect['sentiment'], ['negative', 'mixed'], true)), 'topic'));

        return [
            'schema_version' => '1',
            'provider' => 'rules_fallback',
            'provider_version' => $this->version(),
            'sentiment' => $overall,
            'language' => $language,
            'confidence' => $aspects === [] ? 0.0 : ($incomplete === [] ? 0.78 : 0.52),
            'priority' => $critical ? 'urgent' : (count($negativeTopics) >= 3 ? 'high' : 'normal'),
            'aspects' => $aspects,
            'flags' => $flags,
            'requires_review' => true,
        ];
    }

    public function allowedTarget(array $aspect, array $targets): bool
    {
        if ($aspect['department_id'] === null) {
            return $aspect['category_id'] === null;
        }

        foreach ($targets as $target) {
            if ($target['department_id'] === $aspect['department_id']
                && ($aspect['category_id'] === null || $target['category_id'] === $aspect['category_id'])) {
                return true;
            }
        }

        return false;
    }

    private function aspect(string $topic, string $sentiment, array $targets): array
    {
        foreach ($this->rules['topics'][$topic]['routing'] ?? [] as $term) {
            foreach (['category', 'department'] as $field) {
                $matches = array_values(array_filter($targets, fn (array $target): bool => Str::contains(Str::lower($target[$field] ?? ''), $term)));
                if (count($matches) === 1 || ($field === 'department' && count(array_unique(array_column($matches, 'department_id'))) === 1)) {
                    return [
                        'topic' => $topic,
                        'sentiment' => $sentiment,
                        'department_id' => $matches[0]['department_id'],
                        'category_id' => $field === 'category' ? $matches[0]['category_id'] : null,
                    ];
                }
            }
        }

        return ['topic' => $topic, 'sentiment' => $sentiment, 'department_id' => null, 'category_id' => null];
    }

    private function sentiment(string $clause): string
    {
        $positive = $this->contains($clause, $this->rules['positive']);
        $negative = $this->contains($clause, $this->rules['negative']);
        $negated = $this->contains($clause, $this->rules['negation']);

        return match (true) {
            $positive && $negative => 'mixed',
            $positive => $negated ? 'negative' : 'positive',
            $negative => $negated ? 'neutral' : 'negative',
            default => 'neutral',
        };
    }

    private function contains(string $text, array $terms): bool
    {
        return Str::contains($text, $terms);
    }
}
