<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class GenericPasswordResetLink
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('POST') || ! $request->is('forgot-password')) {
            return $next($request);
        }

        if (app()->isProduction() && in_array(config('mail.mailers.'.config('mail.default').'.transport'), ['array', 'log', null], true)) {
            return response()->json(['message' => 'Password reset email is unavailable. Contact your organisation administrator.'], 503);
        }

        $key = 'staff-password-link:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            return response()->json(['message' => 'Too many requests.'], 429, [
                'Retry-After' => (string) RateLimiter::availableIn($key),
            ]);
        }

        RateLimiter::hit($key);

        try {
            $next($request);
        } catch (ValidationException|TransportExceptionInterface) {
            // Keep validation and account-existence outcomes indistinguishable.
        }

        return response()->json(['message' => 'If this address is eligible, you will receive a reset link.']);
    }
}
