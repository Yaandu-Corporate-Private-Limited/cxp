<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class GenericPasswordResetLink
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('POST') || ! $request->is('forgot-password')) {
            return $next($request);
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
        } catch (ValidationException) {
            // Keep validation and account-existence outcomes indistinguishable.
        }

        return response()->json(['message' => 'If this address is eligible, you will receive a reset link.']);
    }
}
