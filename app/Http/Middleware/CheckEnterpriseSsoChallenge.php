<?php

namespace App\Http\Middleware;

use App\Modules\Identity\EnterpriseSso;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class CheckEnterpriseSsoChallenge
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('POST') && $request->is('login')) {
            $request->session()->forget(['sso.factor', 'sso.attempt', 'login.id', 'login.remember']);
        }
        if ($request->isMethod('POST') && $request->is('two-factor-challenge') && ($factor = $request->session()->get('sso.factor'))) {
            $config = app(EnterpriseSso::class)->configuration();
            if ($config === null || $factor['expires'] <= now()->timestamp
                || ! DB::table('staff_sso_links as link')->join('users', 'users.id', '=', 'link.user_id')
                    ->where('link.id', $factor['link'])->where('link.issuer', $config['issuer'])
                    ->where('link.user_id', $request->session()->get('login.id'))
                    ->where('users.active', true)->whereNotNull('users.two_factor_confirmed_at')
                    ->whereNotNull('users.two_factor_secret')->exists()) {
                $request->session()->forget(['sso.factor', 'login.id', 'login.remember']);
                abort(422, 'Enterprise sign-in expired. Start a new sign-in.');
            }
        }

        return $next($request);
    }
}
