<?php

namespace App\Modules\Operations;

use DateTimeImmutable;
use DateTimeZone;
use JsonException;
use RuntimeException;

final class OfflineLicence
{
    public function evaluate(string $manifest, string $signature, string $publicKey, string $installationId): string
    {
        $bytes = $this->read($manifest, 8192);
        $signature = base64_decode(trim($this->read($signature, 2048)), true);
        $pem = $this->read($publicKey, 8192);
        $key = str_starts_with($pem, '-----BEGIN PUBLIC KEY-----') ? openssl_pkey_get_public($pem) : false;
        $details = $key === false ? false : openssl_pkey_get_details($key);

        if ($details === false || $details['type'] !== OPENSSL_KEYTYPE_RSA || $details['bits'] < 2048) {
            throw new RuntimeException('invalid_public_key');
        }
        if ($signature === false || strlen($signature) !== intdiv($details['bits'] + 7, 8)
            || openssl_verify($bytes, $signature, $key, OPENSSL_ALGO_SHA256) !== 1) {
            throw new RuntimeException('invalid_signature');
        }

        try {
            $claims = json_decode($bytes, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new RuntimeException('invalid_manifest');
        }

        if (! is_array($claims) || count($claims) !== 5 || ($claims['version'] ?? null) !== 1
            || ! is_string($claims['installation_id'] ?? null) || ! preg_match('/^[a-zA-Z0-9_-]{1,128}$/D', $claims['installation_id'])
            || ! is_string($claims['edition'] ?? null) || ! preg_match('/^[a-z][a-z0-9_-]{0,63}$/D', $claims['edition'])) {
            throw new RuntimeException('invalid_manifest');
        }
        $issued = $this->timestamp($claims['issued_at'] ?? null);
        $expiry = $this->timestamp($claims['expires_at'] ?? null);
        if ($expiry <= $issued) {
            throw new RuntimeException('invalid_manifest');
        }
        if ($claims['installation_id'] !== $installationId) {
            throw new RuntimeException('installation_mismatch');
        }
        $now = now()->getTimestamp();
        if ($now < $issued) {
            throw new RuntimeException('not_yet_valid');
        }
        if ($now >= $expiry) {
            throw new RuntimeException('expired');
        }

        return $claims['edition'];
    }

    private function read(string $path, int $limit): string
    {
        $local = str_contains($path, '://') ? false : realpath($path);
        $bytes = $local !== false && is_file($local) ? @file_get_contents($local, false, null, 0, $limit + 1) : false;

        if ($bytes === false || $bytes === '' || strlen($bytes) > $limit) {
            throw new RuntimeException('invalid_input_file');
        }

        return $bytes;
    }

    private function timestamp(mixed $value): int
    {
        $format = 'Y-m-d\TH:i:s\Z';
        $date = is_string($value) && preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z$/D', $value)
            ? DateTimeImmutable::createFromFormat('!'.$format, $value, new DateTimeZone('UTC'))
            : false;
        if ($date === false || $date->format($format) !== $value) {
            throw new RuntimeException('invalid_manifest');
        }

        return $date->getTimestamp();
    }
}
