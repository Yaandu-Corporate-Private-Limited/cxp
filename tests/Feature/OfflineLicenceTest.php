<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class OfflineLicenceTest extends TestCase
{
    public function test_offline_command_checks_signature_installation_and_validity(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 30)->setTime(12, 0));
        $directory = sys_get_temp_dir().'/yaandu-licence-'.bin2hex(random_bytes(8));
        File::makeDirectory($directory, 0700);
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $files = [
            'manifest' => $directory.'/licence.json',
            'signature' => $directory.'/licence.sig',
            'public-key' => $directory.'/issuer.pem',
            'installation-id' => 'site-test',
        ];
        $claims = [
            'version' => 1,
            'installation_id' => 'site-test',
            'edition' => 'enterprise',
            'issued_at' => '2026-11-29T00:00:00Z',
            'expires_at' => '2026-12-01T00:00:00Z',
        ];

        try {
            File::put($files['public-key'], openssl_pkey_get_details($key)['key']);
            $sign = function (array $claims) use ($files, $key): void {
                $manifest = json_encode($claims, JSON_THROW_ON_ERROR);
                $this->assertTrue(openssl_sign($manifest, $signature, $key, OPENSSL_ALGO_SHA256));
                File::put($files['manifest'], $manifest);
                File::put($files['signature'], base64_encode($signature));
            };

            $sign($claims);
            $this->artisan('yaandu:licence-check', $files)
                ->expectsOutput('{"status":"valid","edition":"enterprise"}')->assertSuccessful();
            $this->artisan('yaandu:licence-check', [...$files, 'installation-id' => 'other-site'])
                ->expectsOutput('{"status":"rejected","reason":"installation_mismatch"}')->assertFailed();
            File::append($files['manifest'], "\n");
            $this->artisan('yaandu:licence-check', $files)
                ->expectsOutput('{"status":"rejected","reason":"invalid_signature"}')->assertFailed();

            foreach ([
                ['expires_at', '2026-11-30T12:00:00Z', 'expired'],
                ['issued_at', '2026-11-30T12:00:01Z', 'not_yet_valid'],
                ['expires_at', '2026-11-31T12:00:00Z', 'invalid_manifest'],
            ] as [$claim, $value, $reason]) {
                $sign([...$claims, $claim => $value]);
                $this->artisan('yaandu:licence-check', $files)
                    ->expectsOutput('{"status":"rejected","reason":"'.$reason.'"}')->assertFailed();
            }

            $this->artisan('yaandu:licence-check', [...$files, 'manifest' => 'https://example.test/licence.json'])
                ->expectsOutput('{"status":"rejected","reason":"invalid_input_file"}')->assertFailed();
        } finally {
            File::deleteDirectory($directory);
        }
    }
}
