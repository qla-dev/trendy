<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OtaTest extends TestCase
{
    private const RUNTIME = 'enalog-1.0.0-selfhost-staging.1';

    private const HEADERS = [
        'expo-protocol-version' => '1',
        'expo-platform' => 'android',
        'expo-runtime-version' => self::RUNTIME,
        'x-enalog-ota-channel' => 'staging',
        'expo-expect-signature' => 'sig, keyid="root", alg="rsa-v1_5-sha256"',
        'Accept' => 'multipart/mixed,application/expo+json,application/json',
    ];

    public function test_channels_platforms_and_versions_are_isolated(): void
    {
        $disk = Storage::fake('ota');
        config(['ota.directory' => $disk->path('')]);
        $fetch = fn ($change = []) => $this->get('/api/ota/manifest', $change + self::HEADERS);
        $fetch()->assertNoContent()->assertHeader('expo-protocol-version', '1');
        $fetch(['expo-platform' => 'web'])->assertNotFound();
        $fetch(['expo-protocol-version' => '0'])->assertStatus(400);
        $fetch(['x-enalog-ota-channel' => 'production'])->assertNotFound();
        $fetch(['expo-runtime-version' => '../test'])->assertNotFound();
        $this->post('/api/ota/manifest')->assertStatus(405);
        $this->get('/api/ota/assets/certificate.pem')->assertNotFound();

        $disk->put('releases/'.self::RUNTIME.'/android.json', '{"manifest":"tampered"}');
        $fetch()->assertStatus(503);
        $fetch(['expo-platform' => 'ios'])->assertNoContent();
        $fetch(['expo-runtime-version' => 'enalog-1.0.1-selfhost-staging.1'])->assertNoContent();
        $fetch(['x-enalog-ota-channel' => 'production', 'expo-runtime-version' => 'enalog-1.0.0-selfhost-production.1'])->assertNoContent();
    }

    public function test_signed_manifest_and_immutable_assets(): void
    {
        $disk = Storage::fake('ota');
        config(['ota.directory' => $disk->path('')]);
        config(['ota.certificate' => $disk->path('certificate.pem')]);
        $disk->put('openssl.cnf', '[req]');
        $key = openssl_pkey_new(['config' => $disk->path('openssl.cnf'), 'private_key_bits' => 2048]);
        $disk->put('certificate.pem', openssl_pkey_get_details($key)['key']);
        $hash = rtrim(strtr(base64_encode(hash('sha256', 'bundle', true)), '+/', '-_'), '=');
        $url = '/api/ota/assets/'.$hash.'.hbc';
        $id = 'c33002aa-9f62-4cbb-ad5d-2893bdc93fd2';
        $raw = json_encode([
            'id' => $id, 'runtimeVersion' => self::RUNTIME, 'assets' => [],
            'metadata' => ['platform' => 'android', 'channel' => 'staging'],
            'launchAsset' => ['hash' => $hash, 'url' => 'https://enalog.app'.$url],
        ], JSON_THROW_ON_ERROR);
        openssl_sign($raw, $signature, $key, OPENSSL_ALGO_SHA256);
        $release = json_encode(['manifest' => $raw, 'signature' => base64_encode($signature)]);
        $dir = 'releases/'.self::RUNTIME;
        $disk->put($dir.'/android.json', $release);
        $fetch = fn ($change = []) => $this->get('/api/ota/manifest', $change + self::HEADERS);
        $fetch()->assertStatus(503);
        $disk->put('assets/'.$hash.'.hbc', 'bundle');
        $fetch()->assertOk()->assertContent($raw)->assertHeader('Content-Type', 'application/expo+json')
            ->assertHeader('expo-signature', 'sig="'.base64_encode($signature).'", keyid="root", alg="rsa-v1_5-sha256"');
        $fetch(['Accept' => 'text/html'])->assertStatus(406);
        $fetch(['expo-current-update-id' => strtoupper($id)])->assertNoContent();
        $disk->put($dir.'/ios.json', $release);
        $fetch(['expo-platform' => 'ios'])->assertStatus(503);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/javascript')
            ->assertHeaderMissing('X-RateLimit-Limit');
        $this->get(str_replace('.hbc', '.php', $url))->assertNotFound();
        $disk->put('assets/'.$hash.'.hbc', 'corrupt');
        $this->get($url)->assertStatus(503);
        $disk->put($dir.'/android.json', str_replace('android', 'changed', $release));
        $fetch()->assertStatus(503);
    }
}
