<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CustomerSameOrigin
{
    public function handle(Request $request, Closure $next): Response
    {
        $origin = $request->headers->get('Origin');
        abort_if($request->headers->get('Sec-Fetch-Site') === 'cross-site'
            || ($origin !== null && ! hash_equals($request->getSchemeAndHttpHost(), $origin)), 403);
        abort_unless($request->isMethodSafe() || $request->ajax(), 403);

        return $next($request);
    }
}
