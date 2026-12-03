<?php

namespace App\Modules\Feedback;

use App\Modules\Customer\CustomerAccess;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class IntakeEmailVerification
{
    public function issue(string $email): string
    {
        $email = strtolower($email);
        $emailDigest = CustomerAccess::digest('feedback-intake-email', $email);

        $attempt = RateLimiter::hit('feedback-intake-code:'.$emailDigest, 1800);
        abort_if($attempt > 3, 429, 'Too many codes were requested. Try again later.');

        $reference = bin2hex(random_bytes(24));
        $code = (string) random_int(100000, 999999);
        DB::table('feedback_email_challenges')->insert([
            'reference' => $reference, 'email_digest' => $emailDigest,
            'code_digest' => CustomerAccess::digest('feedback-intake-code', $reference.':'.$code),
            'expires_at' => now()->addMinutes(10),
        ]);
        SendIntakeCode::dispatch($reference, $email, $code)->afterCommit();

        return $reference;
    }

    public function submit(string $reference, string $email, string $code, string $scope, string $idempotencyKey, Closure $store): array
    {
        $result = DB::transaction(function () use ($reference, $email, $code, $scope, $idempotencyKey, $store): ?array {
            $query = DB::table('feedback_email_challenges')->where('reference', $reference);
            $challenge = $query->where('expires_at', '>', now())->lockForUpdate()->first();
            if ($challenge === null || $challenge->attempts >= 5
                || ! hash_equals($challenge->email_digest, CustomerAccess::digest('feedback-intake-email', $email))) {
                return null;
            }
            $submission = CustomerAccess::digest('feedback-intake-submission', $scope.':'.$idempotencyKey);
            if ($challenge->submission_digest !== null && ! hash_equals($challenge->submission_digest, $submission)) {
                return null;
            }
            if (! hash_equals($challenge->code_digest, CustomerAccess::digest('feedback-intake-code', $reference.':'.$code))) {
                if ($challenge->submission_digest === null) {
                    $query->increment('attempts');
                }

                return null;
            }

            if ($challenge->submission_digest === null) {
                $query->update(['submission_digest' => $submission]);
            }

            return $store();
        });
        if ($result === null) {
            throw ValidationException::withMessages(['email_code' => 'The email code could not be verified. Request a new code if it expired.']);
        }

        return $result;
    }
}
