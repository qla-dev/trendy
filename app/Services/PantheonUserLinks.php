<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class PantheonUserLinks
{
    public function activeUsers(ConnectionInterface $database): Collection
    {
        return $database->table('dbo.tPA_User')->where('acActive', 'T')
            ->orderBy('acTitle')->get(['anUserId', 'acUserId', 'acTitle']);
    }

    public function automatic(User $user, Collection $accounts): ?int
    {
        $map = config('workorders.pantheon_user_map', []);
        $configured = $map[$user->getKey()] ?? $map[$user->username] ?? null;
        if ($configured && $accounts->contains(fn ($account) => (int) $account->anUserId === (int) $configured)) {
            return (int) $configured;
        }

        $normalize = fn ($value) => preg_replace('/[^a-z0-9]/', '', Str::ascii(mb_strtolower(trim((string) $value))));
        foreach ([[$user->username, 'acUserId'], [$user->name, 'acTitle']] as [$value, $field]) {
            $normalized = $normalize($value);
            if ($normalized === '') {
                continue;
            }
            $matches = $accounts->filter(fn ($account) => $normalize($account->{$field}) === $normalized);
            if ($matches->count() === 1) {
                return (int) $matches->first()->anUserId;
            }
        }

        return null;
    }

    public function manual(ConnectionInterface $database, User $user): ?int
    {
        $path = $this->path($database, $user);
        $value = File::exists($path) ? (int) File::get($path) : 0;

        return $value > 0 ? $value : null;
    }

    public function save(ConnectionInterface $database, User $user, int $accountId): void
    {
        $path = $this->path($database, $user);
        File::ensureDirectoryExists(dirname($path));
        File::replace($path, (string) $accountId);
    }

    private function path(ConnectionInterface $database, User $user): string
    {
        $tenant = hash('sha256', json_encode([$database->getConfig('host'), $database->getDatabaseName()], JSON_THROW_ON_ERROR));

        return storage_path('app/pantheon-user-links/'.$tenant.'/'.(int) $user->getKey());
    }
}
