<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class UserDeviceHistory
{
    public function recordWeb(Request $request, User $user): void
    {
        if (!$request->hasSession() || !$user->getKey()) {
            return;
        }

        $session = $request->session();
        $activity = $session->get('profile_device_activity', []);
        if (($activity['user_id'] ?? null) !== $user->getKey()) {
            $activity = ['user_id' => $user->getKey(), 'id' => (string) Str::uuid(), 'recorded_at' => 0];
        }
        if (now()->timestamp - $activity['recorded_at'] < 300) {
            return;
        }

        $this->record($user, $request, $activity['id'], false);
        $activity['recorded_at'] = now()->timestamp;
        $session->put('profile_device_activity', $activity);
    }

    public function recordMobile(Request $request, User $user): void
    {
        $this->record($user, $request, (string) Str::uuid(), true);
    }

    public function recent(User $user): array
    {
        $path = $this->path($user);
        if (!is_file($path)) {
            return [];
        }

        try {
            $file = fopen($path, 'rb');
            if ($file === false) {
                return [];
            }
            try {
                if (!flock($file, LOCK_SH)) {
                    return [];
                }
                return array_values($this->read($file));
            } finally {
                fclose($file);
            }
        } catch (Throwable $exception) {
            report($exception);
            return [];
        }
    }

    private function record(User $user, Request $request, string $id, bool $mobile): void
    {
        try {
            $path = $this->path($user);
            File::ensureDirectoryExists(dirname($path), 0700, true);
            $file = fopen($path, 'c+b');
            if ($file === false) {
                throw new RuntimeException('Cannot open user device history.');
            }
            try {
                if (!flock($file, LOCK_EX)) {
                    throw new RuntimeException('Cannot lock user device history.');
                }
                $devices = $this->read($file);
                $agent = (string) $request->userAgent();
                $devices[$id] = [
                    'browser' => $mobile ? 'eNalog' : $this->browser($agent),
                    'device' => $this->device($agent),
                    'ip' => $request->ip(),
                    'last_seen_at' => now()->toIso8601String(),
                ];
                uasort($devices, fn (array $a, array $b) => strcmp($b['last_seen_at'], $a['last_seen_at']));
                $encoded = Crypt::encryptString(json_encode(array_slice($devices, 0, 100, true), JSON_THROW_ON_ERROR));
                rewind($file);
                if (fwrite($file, $encoded) !== strlen($encoded) || !ftruncate($file, strlen($encoded))) {
                    throw new RuntimeException('Cannot save user device history.');
                }
                fflush($file);
            } finally {
                fclose($file);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function path(User $user): string
    {
        $database = hash('sha256', (string) $user->getConnection()->getDatabaseName());
        return Storage::disk('local')->path('user-device-history/' . $database . '/' . $user->getKey() . '.json');
    }

    private function read($file): array
    {
        rewind($file);
        $contents = stream_get_contents($file);
        if ($contents === '') {
            return [];
        }
        // Accept history saved before encryption was enabled locally.
        $json = str_starts_with($contents, '{') ? $contents : Crypt::decryptString($contents);
        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }

    private function browser(string $agent): string
    {
        return match (true) {
            preg_match('/Edg(?:A|iOS)?\//i', $agent) === 1 => 'Microsoft Edge',
            preg_match('/OPR\/|Opera/i', $agent) === 1 => 'Opera',
            preg_match('/Firefox\/|FxiOS\//i', $agent) === 1 => 'Firefox',
            preg_match('/Chrome\/|CriOS\//i', $agent) === 1 => 'Google Chrome',
            stripos($agent, 'Safari/') !== false => 'Safari',
            default => '—',
        };
    }

    private function device(string $agent): string
    {
        return match (true) {
            stripos($agent, 'iPad') !== false => 'iPad',
            stripos($agent, 'iPhone') !== false => 'iPhone',
            stripos($agent, 'Android') !== false => 'Android',
            stripos($agent, 'Windows') !== false => 'Windows',
            stripos($agent, 'Macintosh') !== false || stripos($agent, 'macOS') !== false => 'macOS',
            stripos($agent, 'Linux') !== false => 'Linux',
            default => '—',
        };
    }
}
