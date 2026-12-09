<?php

namespace App\Modules\Feedback;

use App\Modules\Customer\CustomerAccess;
use App\Modules\Intelligence\FeedbackAnalysis;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FeedbackIntake
{
    public function __construct(private FeedbackAttachment $attachments) {}

    public function store(FeedbackSource $source, array $input, string $key): array
    {
        $scope = $source->scope();
        $keyHash = $this->fingerprint('intake-key', $key);
        $requestHash = $this->fingerprint('intake-record', json_encode($input, JSON_THROW_ON_ERROR));
        $now = now();
        $reference = (string) Str::ulid();

        return DB::transaction(function () use ($source, $input, $scope, $keyHash, $requestHash, $now, $reference, $key): array {
            $tracking = $this->trackingCode($source, $input, $key, $reference);
            $created = DB::table('feedback')->insertOrIgnore([
                'reference' => $reference,
                'branch_id' => $input['branch_id'],
                'department_id' => $input['department_id'] ?? null,
                'service_category_id' => $input['service_category_id'] ?? null,
                'channel_id' => $input['channel_id'] ?? null,
                'submitted_by' => $input['submitted_by'] ?? null,
                'source' => $source->kind(),
                'message' => Crypt::encryptString($input['message']),
                'question_answers' => isset($input['question_answers'])
                    ? Crypt::encryptString(json_encode($input['question_answers'], JSON_THROW_ON_ERROR)) : null,
                'contact_verified_at' => ($input['contact_verified'] ?? false) ? $now : null,
                'contact_mobile' => isset($input['contact_mobile']) ? Crypt::encryptString($input['contact_mobile']) : null,
                'contact_email' => isset($input['contact_email']) ? Crypt::encryptString($input['contact_email']) : null,
                'tracking_digest' => $tracking === null ? null : CustomerAccess::digest('customer-tracking-check', $tracking),
                'consent_version' => $input['consent_version'] ?? null,
                'language' => $input['language'],
                'rating' => $input['rating'] ?? null,
                'priority' => self::initialPriority(isset($input['rating']) ? (int) $input['rating'] : null),
                'duplicate_fingerprint' => $this->fingerprint('duplicate', Str::lower(Str::squish($input['message']))),
                'idempotency_scope' => $scope,
                'idempotency_hash' => $keyHash,
                'request_hash' => $requestHash,
                'expires_at' => $now->copy()->addDays($source->retentionDays()),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if (! $created) {
                $saved = DB::table('feedback')->where('idempotency_scope', $scope)->where('idempotency_hash', $keyHash)->firstOrFail();
                abort_unless(hash_equals($saved->request_hash, $requestHash), 409, 'This submission key already represents different feedback.');

                return ['reference' => $saved->reference, 'created' => false, 'tracking_code' => $saved->tracking_digest === null
                    ? null : $this->trackingCode($source, $input, $key, $saved->reference)];
            }

            $id = DB::table('feedback')->where('reference', $reference)->value('id');
            if (isset($input['attachment'])) {
                $this->attachments->save($id, $input['attachment']);
            }
            DB::table('feedback_events')->insert([
                'feedback_id' => $id,
                'actor_id' => $input['submitted_by'] ?? null,
                'action' => 'submitted',
                'occurred_at' => $now,
            ]);
            $terms = array_map(fn (string $hash) => ['feedback_id' => $id, 'term_hash' => $hash], $this->termHashes($input['message']));
            foreach (array_chunk($terms, 200) as $chunk) {
                DB::table('feedback_search_terms')->insert($chunk);
            }

            app(FeedbackAnalysis::class)->enqueue($id, $source->kind(), $input['message']);

            return ['reference' => $reference, 'created' => true, 'tracking_code' => $tracking];
        });
    }

    public static function initialPriority(?int $rating): string
    {
        return $rating !== null && $rating <= 2 ? 'high' : 'normal';
    }

    private function trackingCode(FeedbackSource $source, array $input, string $key, string $reference): ?string
    {
        if (! in_array($source->kind(), ['direct', 'qr', 'widget'], true) || empty($input['consent_version']) || isset($input['contact_email'])) {
            return null;
        }

        return substr(CustomerAccess::digest('customer-tracking-issue', $reference.':'.$key), 0, 32);
    }

    public function termHashes(string $text): array
    {
        $terms = preg_split('/[^\p{L}\p{M}\p{N}]+/u', Str::lower($text), -1, PREG_SPLIT_NO_EMPTY);
        $terms = array_filter($terms ?: [], fn (string $term) => mb_strlen($term) >= 2);

        return array_map(fn (string $term) => $this->fingerprint('search', $term), array_slice(array_values(array_unique($terms)), 0, 500));
    }

    private function fingerprint(string $purpose, string $value): string
    {
        return hash_hmac('sha256', $purpose."\0".$value, config('app.key'));
    }
}
