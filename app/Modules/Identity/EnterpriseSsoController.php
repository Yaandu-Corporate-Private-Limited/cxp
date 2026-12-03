<?php

namespace App\Modules\Identity;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class EnterpriseSsoController
{
    public function start(Request $request, EnterpriseSso $sso): RedirectResponse
    {
        $config = $sso->configuration();
        abort_if($config === null || $request->user() !== null, 404);
        $attempt = [
            'state' => bin2hex(random_bytes(32)), 'nonce' => bin2hex(random_bytes(32)),
            'verifier' => $sso->base64Url(random_bytes(32)), 'time' => now()->timestamp,
        ];
        $request->session()->forget(['login.id', 'login.remember', 'sso.factor']);
        $request->session()->put('sso.attempt', $attempt);
        $params = [
            'response_type' => 'code', 'scope' => 'openid', 'client_id' => $config['client_id'],
            'redirect_uri' => $config['redirect_uri'], 'state' => $attempt['state'], 'nonce' => $attempt['nonce'],
            'code_challenge' => $sso->base64Url(hash('sha256', $attempt['verifier'], true)), 'code_challenge_method' => 'S256',
        ];

        return redirect()->away($config['authorization_url'].'?'.http_build_query($params, encoding_type: PHP_QUERY_RFC3986))
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function callback(Request $request, EnterpriseSso $sso): RedirectResponse
    {
        $config = $sso->configuration();
        abort_if($config === null || $request->user() !== null, 404);
        $attempt = $request->session()->pull('sso.attempt');
        $state = $request->query('state');
        $code = $request->query('code');
        if (! is_array($attempt) || ! is_string($state) || ! hash_equals($attempt['state'], $state)
            || now()->timestamp - $attempt['time'] > 300 || ! is_string($code) || $code === '' || strlen($code) > 4096
            || $request->query('error') !== null) {
            return $this->failed();
        }
        try {
            $subject = $sso->subject($config, $attempt, $code);
        } catch (Throwable) {
            return $this->failed();
        }
        if ($subject === null) {
            return $this->failed();
        }
        $link = DB::table('staff_sso_links')->where('issuer', $config['issuer'])->where('subject', $subject)->first();
        $user = $link === null ? null : User::find($link->user_id);
        if ($user === null || ! $user->active || ! $user->hasEnabledTwoFactorAuthentication()) {
            return $this->failed();
        }

        $request->session()->regenerate(true);
        $request->session()->forget('staff.mfa_fingerprint');
        $request->session()->put([
            'login.id' => $user->id, 'login.remember' => false,
            'sso.factor' => ['link' => $link->id, 'expires' => now()->addMinutes(5)->timestamp],
        ]);

        return redirect('/sso/challenge')->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    private function failed(): RedirectResponse
    {
        return redirect('/login?sso=failed')->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }
}
