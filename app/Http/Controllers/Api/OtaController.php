<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class OtaController
{
    private function directory(): string
    {
        return config('ota.directory', base_path('ota'));
    }

    public function manifest(Request $request): Response
    {
        $headers = [
            'Cache-Control' => 'private, no-store',
            'expo-protocol-version' => '1',
            'expo-sfv-version' => '0',
            'Vary' => 'Accept, expo-platform, expo-runtime-version, x-enalog-ota-channel, expo-current-update-id',
        ];
        if ($request->header('expo-protocol-version') !== '1') {
            return response('', 400, $headers);
        }
        $platform = $request->header('expo-platform');
        $channel = $request->header('x-enalog-ota-channel');
        $runtime = (string) $request->header('expo-runtime-version');
        if (! in_array($platform, ['android', 'ios'], true)
            || ! in_array($channel, ['staging', 'production'], true)
            || ! preg_match('/^enalog-\d+\.\d+\.\d+-selfhost-'.$channel.'\.\d+$/D', $runtime)
            || strlen($runtime) > 80) {
            return response('', 404, $headers);
        }

        $directory = $this->directory();
        $path = "$directory/releases/$runtime/$platform.json";
        if (! is_file($path)) {
            return response()->noContent(204, $headers);
        }

        $release = json_decode(file_get_contents($path), true);
        $raw = $release['manifest'] ?? '';
        $signature = $release['signature'] ?? '';
        $certificate = config('ota.certificate', base_path('mobile/ota-certificate.pem'));
        $bytes = is_string($signature) ? base64_decode($signature, true) : false;
        if (! is_string($raw) || ! $bytes || base64_encode($bytes) !== $signature
            || ! is_readable($certificate)
            || openssl_verify($raw, $bytes, file_get_contents($certificate), OPENSSL_ALGO_SHA256) !== 1) {
            return response('', 503, $headers);
        }
        $manifest = json_decode($raw, true);
        if (($manifest['runtimeVersion'] ?? '') !== $runtime
            || ($manifest['metadata']['channel'] ?? '') !== $channel
            || ($manifest['metadata']['platform'] ?? '') !== $platform
            || empty($manifest['id']) || empty($manifest['launchAsset']) || ! is_array($manifest['assets'] ?? null)) {
            return response('', 503, $headers);
        }
        if (strcasecmp($manifest['id'], (string) $request->header('expo-current-update-id')) === 0) {
            return response()->noContent(204, $headers);
        }
        $type = $request->prefers(['application/expo+json', 'application/json']);
        if (! $type) {
            return response('', 406, $headers);
        }

        // A deploy can briefly contain an incomplete set of files.
        foreach ([$manifest['launchAsset'], ...$manifest['assets']] as $asset) {
            if (! is_file("$directory/assets/".basename($asset['url']))) {
                return response('', 503, $headers);
            }
        }

        // Return exactly the bytes that were signed on the publisher's machine.
        return response($raw, 200, $headers + [
            'Content-Type' => $type,
            'expo-signature' => 'sig="'.$signature.'", keyid="root", alg="rsa-v1_5-sha256"',
        ]);
    }

    public function asset(string $filename): Response
    {
        $types = json_decode(file_get_contents(base_path('ota/content-types.json')), true);
        [$hash, $extension] = explode('.', $filename, 2);
        $path = $this->directory().'/assets/'.$filename;
        if (! isset($types[$extension]) || ! is_file($path)) {
            return response('', 404);
        }
        $digest = rtrim(strtr(base64_encode(hash_file('sha256', $path, true)), '+/', '-_'), '=');
        if (! hash_equals($hash, $digest)) {
            return response('', 503);
        }

        return response()->file($path, [
            'Content-Type' => $types[$extension],
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
