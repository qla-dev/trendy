<?php

namespace App\Services\Alkus;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

class SupplierOptimizationRequests
{
    public function exists(int $supplierId): bool
    {
        return File::exists($this->path($supplierId));
    }

    public function request(int $supplierId, string $supplier, int $userId): void
    {
        Cache::store('file')->lock("alkus:optimization-request:$supplierId", 15)->block(3, function () use ($supplierId, $supplier, $userId) {
            if ($this->exists($supplierId)) {
                return;
            }

            $path = $this->path($supplierId);
            File::ensureDirectoryExists(dirname($path));
            File::replace($path, json_encode([
                'supplierId' => (string) $supplierId,
                'supplier' => $supplier,
                'requestedBy' => $userId,
                'requestedAt' => now()->toIso8601String(),
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            abort_unless($this->exists($supplierId), 503, 'Zahtjev nije sačuvan. Pokušajte ponovo.');
        });
    }

    private function path(int $supplierId): string
    {
        return storage_path("app/alkus/supplier-optimization-requests/$supplierId.json");
    }
}
