<?php

namespace App\Modules\Customer;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Timebox;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Cookie;

class CustomerSignInController
{
    public function __construct(private CustomerAccess $access) {}

    public function requestCode(Request $request): JsonResponse
    {
        return (new Timebox)->call(function () use ($request): JsonResponse {
            $reference = $this->reference($request);
            $case = $reference === null ? null : $this->access->byReference($reference);
            if (config('customer.otp_enabled') && $case?->contact_email !== null) {
                DB::transaction(function () use ($case): void {
                    DB::table('cases')->where('id', $case->id)->lockForUpdate()->firstOrFail();
                    $challenge = DB::table('customer_challenges')->where('case_id', $case->id);
                    if ((clone $challenge)->where('created_at', '>', now()->subMinutes(10))->exists()) {
                        return;
                    }
                    $code = (string) random_int(100000, 999999);
                    $challenge->updateOrInsert(['case_id' => $case->id], [
                        'digest' => CustomerAccess::digest('customer-otp', $case->id.':'.$code),
                        'attempts' => 0, 'expires_at' => now()->addMinutes(10), 'created_at' => now(),
                    ]);
                    SendCustomerCode::dispatch($case->id, Crypt::decryptString($case->contact_email), $code)->afterCommit();
                });
            }

            return response()->json(['message' => 'If email sign-in is available for this reference, a code will be sent.'], 202)
                ->header('Cache-Control', 'no-store');
        }, 100_000);
    }

    public function signIn(Request $request): JsonResponse
    {
        return (new Timebox)->call(function () use ($request): JsonResponse {
            $reference = $this->reference($request);
            $values = $request->validate([
                'method' => ['required', Rule::in(['otp', 'tracking'])],
                'code' => ['required', 'string', 'max:64'],
            ]);
            if ($reference === null) {
                return $this->unverified();
            }
            $case = $this->access->byReference($reference);
            if ($case === null && $values['method'] === 'tracking') {
                $digest = $this->access->feedback()->where('feedback.reference', strtoupper($reference))->value('feedback.tracking_digest');
                if (is_string($digest) && hash_equals($digest, CustomerAccess::digest('customer-tracking-check', strtolower($values['code'])))) {
                    if ($existing = $this->access->session($request)) {
                        DB::table('customer_sessions')->where('digest', $existing->digest)->delete();
                    }

                    return response()->json(['progress' => 'received', 'reference' => strtoupper($reference)])
                        ->header('Cache-Control', 'no-store')->withCookie($this->cookie($request, '', 1));
                }
            }
            $token = $case === null ? null : DB::transaction(function () use ($request, $case, $values): ?string {
                $code = strtolower($values['code']);
                if ($values['method'] === 'tracking') {
                    if ($case->tracking_digest === null || ! hash_equals($case->tracking_digest, CustomerAccess::digest('customer-tracking-check', $code))) {
                        return null;
                    }
                } else {
                    $query = DB::table('customer_challenges')->where('case_id', $case->id)->where('expires_at', '>', now());
                    $challenge = $query->lockForUpdate()->first();
                    if (! config('customer.otp_enabled') || $challenge === null || $challenge->attempts >= 5) {
                        return null;
                    }
                    if (! hash_equals($challenge->digest, CustomerAccess::digest('customer-otp', $case->id.':'.$code))) {
                        $query->increment('attempts');

                        return null;
                    }
                    DB::table('customer_challenges')->where('case_id', $case->id)->update(['expires_at' => now()]);
                }

                $existing = $this->access->session($request);
                if ($existing !== null) {
                    DB::table('customer_sessions')->where('digest', $existing->digest)->delete();
                }
                $token = bin2hex(random_bytes(32));
                DB::table('customer_sessions')->insert([
                    'digest' => CustomerAccess::digest('customer-session', $token),
                    'case_id' => $case->id, 'expires_at' => now()->addMinutes(config('customer.session_minutes')),
                ]);

                return $token;
            });
            if ($token === null) {
                return $this->unverified();
            }

            return response()->json(['message' => 'Case access verified.'])->header('Cache-Control', 'no-store')
                ->withCookie($this->cookie($request, $token, now()->addMinutes(config('customer.session_minutes'))->getTimestamp()));
        }, 100_000);
    }

    public function signOut(Request $request): JsonResponse
    {
        $session = $this->access->session($request);
        if ($session !== null) {
            DB::table('customer_sessions')->where('digest', $session->digest)->delete();
        }

        return response()->json(['message' => 'Signed out.'])->header('Cache-Control', 'no-store')
            ->withCookie($this->cookie($request, '', 1));
    }

    private function unverified(): JsonResponse
    {
        return response()->json(['message' => 'The reference or access code could not be verified.'], 422)
            ->header('Cache-Control', 'no-store');
    }

    private function reference(Request $request): ?string
    {
        $reference = $request->input('reference');

        return is_string($reference) && preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/iD', $reference) ? $reference : null;
    }

    private function cookie(Request $request, string $token, int $expires): Cookie
    {
        return Cookie::create(CustomerAccess::COOKIE, $token, $expires, '/api/v1/customer', null,
            $request->isSecure() || config('session.secure'), true, false, Cookie::SAMESITE_STRICT);
    }
}
