<?php

namespace App\Modules\Identity;

use App\Modules\Operations\ProductEdition;
use Illuminate\Support\Facades\Http;

class EnterpriseSso
{
    public function configuration(): ?array
    {
        $config = config('enterprise_sso');
        if (! $config['enabled'] || ! app(ProductEdition::class)->includes('enterprise_sso')) {
            return null;
        }
        foreach (['issuer', 'authorization_url', 'token_url', 'redirect_uri'] as $field) {
            $parts = filled($config[$field]) ? parse_url($config[$field]) : false;
            if (! $parts || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
                || array_intersect(['user', 'pass', 'fragment', 'query'], array_keys($parts))) {
                return null;
            }
        }
        if (strlen($config['issuer']) > 255 || parse_url($config['redirect_uri'], PHP_URL_PATH) !== '/sso/callback') {
            return null;
        }
        $key = base64_decode((string) $config['public_key'], true);
        $public = $key === false ? false : openssl_pkey_get_public($key);
        $details = $public === false ? false : openssl_pkey_get_details($public);
        if (! filled($config['client_id']) || ! filled($config['client_secret'])
            || ! $details || $details['type'] !== OPENSSL_KEYTYPE_RSA || $details['bits'] < 2048) {
            return null;
        }
        $config['public_key'] = $public;

        return $config;
    }

    public function subject(array $config, array $attempt, string $code): ?string
    {
        $response = Http::asForm()->acceptJson()->withoutRedirecting()->timeout(5)->connectTimeout(3)
            ->withBasicAuth($config['client_id'], $config['client_secret'])
            ->post($config['token_url'], [
                'grant_type' => 'authorization_code', 'code' => $code,
                'redirect_uri' => $config['redirect_uri'], 'code_verifier' => $attempt['verifier'],
            ]);
        $token = $response->successful() ? $response->json('id_token') : null;
        if (! is_string($token) || strlen($token) > 16384) {
            return null;
        }
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }
        [$header, $payload, $signature] = $parts;
        $meta = json_decode($this->decode($header) ?: '', true);
        if (($meta['alg'] ?? null) !== 'RS256' || isset($meta['crit'])
            || openssl_verify($header.'.'.$payload, $this->decode($signature) ?: '', $config['public_key'], OPENSSL_ALGO_SHA256) !== 1) {
            return null;
        }

        $claims = json_decode($this->decode($payload) ?: '', true);
        if (! is_array($claims)) {
            return null;
        }
        $audience = $claims['aud'] ?? null;
        $audiences = is_string($audience) ? [$audience] : $audience;
        $now = now()->timestamp;
        $subject = $claims['sub'] ?? null;
        if (($claims['iss'] ?? null) !== $config['issuer'] || $audiences !== [$config['client_id']]
            || (array_key_exists('azp', $claims) && $claims['azp'] !== $config['client_id'])
            || ($claims['nonce'] ?? null) !== $attempt['nonce']
            || ! is_int($claims['exp'] ?? null) || $claims['exp'] <= $now
            || ! is_int($claims['iat'] ?? null) || $claims['iat'] > $now + 30 || $claims['iat'] < $attempt['time'] - 30
            || (array_key_exists('nbf', $claims) && (! is_int($claims['nbf']) || $claims['nbf'] > $now))
            || ! is_string($subject) || ! preg_match('/^[\x21-\x7e]{1,255}$/D', $subject)) {
            return null;
        }

        return $subject;
    }

    public function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function decode(string $value): string|false
    {
        return preg_match('/^[A-Za-z0-9_-]+$/D', $value)
            ? base64_decode(strtr($value, '-_', '+/'), true) : false;
    }
}
