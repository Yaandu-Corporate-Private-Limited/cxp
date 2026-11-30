<?php

namespace App\Http\Middleware;

use App\Modules\Operations\ProductEdition;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireEditionFeature
{
    public function __construct(private ProductEdition $edition) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        abort_unless($this->edition->includes($feature), 404);

        return $next($request);
    }
}
