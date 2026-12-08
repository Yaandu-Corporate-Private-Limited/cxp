<?php

namespace App\Modules\Customer;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerAccess
{
    public const COOKIE = 'yaandu-customer';

    public static function digest(string $purpose, string $value): string
    {
        return hash_hmac('sha256', $purpose."\0".$value, config('app.key'));
    }

    public function cases(): Builder
    {
        return $this->feedback()->join('cases', 'cases.feedback_id', '=', 'feedback.id');
    }

    public function feedback(): Builder
    {
        return DB::table('feedback')->where('feedback.expires_at', '>', now())
            ->whereIn('feedback.source', ['direct', 'qr', 'widget'])
            ->whereNotNull('feedback.consent_version');
    }

    public function trackableCases(): Builder
    {
        return $this->cases()->where(function (Builder $query): void {
            $query->whereNotNull('feedback.tracking_digest');
            if (config('customer.otp_enabled')) {
                $query->orWhereNotNull('feedback.contact_email');
            }
        });
    }

    public function byReference(string $reference): ?object
    {
        return $this->cases()->where('feedback.reference', strtoupper($reference))
            ->first(['cases.id', 'feedback.contact_email', 'feedback.tracking_digest']);
    }

    public function session(Request $request): ?object
    {
        $token = $request->cookie(self::COOKIE);
        if (! is_string($token) || ! preg_match('/^[a-f0-9]{64}$/D', $token)) {
            return null;
        }

        return $this->cases()->join('customer_sessions as session', 'session.case_id', '=', 'cases.id')
            ->where('session.digest', self::digest('customer-session', $token))->where('session.expires_at', '>', now())
            ->first(['cases.id', 'cases.status', 'feedback.reference', 'session.digest']);
    }
}
