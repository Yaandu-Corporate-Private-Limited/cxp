<?php

namespace App\Modules\Intelligence;

use App\Modules\Operations\OperationReviews;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;
use Throwable;

class PrivateClassifier
{
    private const SERVICE_URL = 'http://ai:8000/v1/classify';

    public function __construct(private LanguageRules $rules) {}

    public function classify(array $body): array
    {
        $fallback = [...$this->rules->analyze($body), 'rule_version' => $this->rules->version()];
        if (! config('feedback_ai.use_service') || $fallback['flags'] !== [] || Cache::has('feedback-ai:open')) {
            return $fallback;
        }

        try {
            $response = Http::asJson()->acceptJson()->connectTimeout(2)->timeout(12)
                ->withoutRedirecting()->withHeader('X-Yaandu-Rule-Version', $this->rules->version())
                ->post(self::SERVICE_URL, $body);
            $ruleVersion = $response->header('X-Yaandu-Rule-Version');
            if (! $response->successful() || ! $this->rules->matchesServiceVersion($ruleVersion)
                || strlen($response->body()) > 16384) {
                throw new RuntimeException('Classifier unavailable.');
            }
            $result = $this->validated($response->json(), $body['targets']);
            if ($result['provider'] === 'ollama' && ($ruleVersion === null || $ruleVersion === '')) {
                throw new RuntimeException('Model recommendation has no verified rule version.');
            }
            Cache::forget('feedback-ai:failures');

            return [
                ...$result,
                'rule_version' => $ruleVersion ?: $result['provider_version'],
                'requires_review' => $result['confidence'] < OperationReviews::threshold()
                    || $result['flags'] !== [] || $result['provider'] === 'rules_fallback',
            ];
        } catch (Throwable) {
            Cache::add('feedback-ai:failures', 0, 90);
            if (Cache::increment('feedback-ai:failures') >= 3) {
                Cache::put('feedback-ai:open', true, 90);
            }

            return $fallback;
        }
    }

    private function validated(mixed $result, array $targets): array
    {
        $data = Validator::make(['result' => $result], [
            'result' => ['required', 'array:schema_version,provider,provider_version,sentiment,language,confidence,priority,aspects,flags,requires_review'],
            'result.schema_version' => ['required', 'string', Rule::in(['1'])],
            'result.provider' => ['required', 'string', Rule::in(['rules', 'ollama', 'rules_fallback'])],
            'result.provider_version' => ['required', 'string', 'max:100', 'regex:/\A[A-Za-z0-9:._-]+\z/'],
            'result.sentiment' => ['required', Rule::in(config('feedback_ai.sentiments'))],
            'result.language' => ['required', Rule::in(['en', 'ta', 'mixed'])],
            'result.confidence' => ['required', 'numeric', 'between:0,1'],
            'result.priority' => ['required', Rule::in(['normal', 'high'])],
            'result.flags' => ['present', 'array', 'list', 'max:3'],
            'result.flags.*' => ['string', Rule::in(config('feedback_ai.flags'))],
            'result.requires_review' => ['required', 'boolean'],
            ...$this->aspectRules('result.'),
        ])->validate()['result'];

        if ((! is_int($data['confidence']) && ! is_float($data['confidence'])) || ! is_bool($data['requires_review'])) {
            throw new RuntimeException('Invalid response types.');
        }

        foreach ($data['aspects'] as $aspect) {
            if (! $this->rules->allowedTarget($aspect, $targets)) {
                throw new RuntimeException('Unapproved routing target.');
            }
        }

        return $data;
    }

    public function aspectRules(string $prefix = ''): array
    {
        return [
            $prefix.'aspects' => ['present', 'array', 'list', 'max:8'],
            $prefix.'aspects.*' => ['required', 'array:topic,sentiment,department_id,category_id'],
            $prefix.'aspects.*.topic' => ['required', Rule::in($this->rules->topics())],
            $prefix.'aspects.*.sentiment' => ['required', Rule::in(config('feedback_ai.sentiments'))],
            $prefix.'aspects.*.department_id' => ['present', 'nullable', 'integer', 'min:1'],
            $prefix.'aspects.*.category_id' => ['present', 'nullable', 'integer', 'min:1'],
        ];
    }
}
