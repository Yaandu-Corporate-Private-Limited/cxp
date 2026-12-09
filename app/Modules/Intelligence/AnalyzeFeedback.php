<?php

namespace App\Modules\Intelligence;

use App\Modules\Cases\FeedbackCaseRouting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class AnalyzeFeedback implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 25;

    public int $tries = 1;

    public int $uniqueFor = 120;

    public function __construct(public int $analysisId) {}

    public function uniqueId(): string
    {
        return (string) $this->analysisId;
    }

    public function handle(FeedbackAnalysis $feedbackAnalysis, PrivateClassifier $classifier, FeedbackCaseRouting $caseRouting, LanguageRules $rules): void
    {
        if (! config('feedback_ai.enabled')) {
            return;
        }

        $lease = (string) Str::uuid();
        $analysis = DB::transaction(function () use ($lease): ?object {
            $row = DB::table('feedback_analyses')->where('id', $this->analysisId)->lockForUpdate()->first();
            if ($row === null || ! in_array($row->state, ['pending', 'processing'], true)
                || ($row->state === 'processing' && $row->claimed_at !== null && Carbon::parse($row->claimed_at, 'UTC')->gt(now()->subMinutes(2)))) {
                return null;
            }

            if ($row->attempts >= 3) {
                DB::table('feedback_analyses')->where('id', $row->id)->update([
                    'state' => 'failed', 'lease' => null, 'claimed_at' => null, 'updated_at' => now(),
                ]);

                return null;
            }

            DB::table('feedback_analyses')->where('id', $row->id)->update([
                'state' => 'processing', 'attempts' => $row->attempts + 1,
                'lease' => $lease, 'claimed_at' => now(), 'updated_at' => now(),
            ]);

            return $row;
        });

        if ($analysis === null) {
            return;
        }

        $record = DB::table('feedback')->where('id', $analysis->feedback_id)
            ->whereIn('source', config('feedback_ai.sources'))->where('expires_at', '>', now())->first();
        if ($record === null) {
            $this->finish($lease, ['state' => 'failed']);

            return;
        }

        $started = hrtime(true);
        try {
            $body = $feedbackAnalysis->servicePayload($record, Crypt::decryptString($record->message));
            $result = $classifier->classify($body);
            $suggestion = ! in_array('untrusted_instructions', $result['flags'], true) && $rules->isSuggestion($body['text']);
            DB::transaction(function () use ($lease, $record, $result, $started, $suggestion, $caseRouting): void {
                $feedback = DB::table('feedback')->where('id', $record->id)->where('expires_at', '>', now())->lockForUpdate()->first();
                if ($feedback === null) {
                    $this->finish($lease, ['state' => 'failed']);

                    return;
                }
                $result['priority'] = FeedbackAnalysis::recommendedPriority(
                    $result['sentiment'], $result['priority'], $feedback->rating === null ? null : (int) $feedback->rating,
                );
                $completed = $this->finish($lease, [
                    'state' => 'ready',
                    'critical_hint' => in_array('critical_safety', $result['flags'], true),
                    'requires_review' => $result['requires_review'],
                    'provider' => $result['provider'],
                    'provider_version' => $result['provider_version'],
                    'schema_version' => $result['schema_version'],
                    'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
                    'recommendation' => Crypt::encryptString(json_encode($result, JSON_THROW_ON_ERROR)),
                ]);
                if ($completed) {
                    $caseRouting->open($feedback, $result, $suggestion);
                }
            }, attempts: 3);
        } catch (Throwable) {
            // Queue payloads and error storage contain no customer feedback.
            $this->finish($lease, ['state' => $analysis->attempts >= 2 ? 'failed' : 'pending']);
        }
    }

    private function finish(string $lease, array $values): int
    {
        return DB::table('feedback_analyses')->where('id', $this->analysisId)->where('lease', $lease)
            ->update([...$values, 'lease' => null, 'claimed_at' => null, 'updated_at' => now()]);
    }
}
