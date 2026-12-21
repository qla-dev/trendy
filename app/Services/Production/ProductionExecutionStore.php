<?php

namespace App\Services\Production;

use App\Services\WorkOrder\WorkOrderScrapStore;
use RuntimeException;

/** One durable lock covers quality reservations and multi-RN handovers together. */
class ProductionExecutionStore
{
    public function __construct(private ?string $root = null) {}

    public function directory(): string
    {
        return $this->root ?? app(WorkOrderScrapStore::class)->directory() . '/production-execution';
    }

    public function read(): array { return $this->locked(fn (array &$state) => $state, false); }
    public function update(callable $callback): mixed { return $this->locked($callback, true); }

    private function locked(callable $callback, bool $write): mixed
    {
        $directory = $this->directory();
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) throw new RuntimeException('Operativna evidencija proizvodnje nije dostupna.');
        $lock = fopen($directory . '/execution.lock', 'c+');
        if (!$lock) throw new RuntimeException('Operativnu evidenciju nije moguće zaključati.');
        $temporary = null;
        try {
            if (!flock($lock, $write ? LOCK_EX : LOCK_SH)) throw new RuntimeException('Operativna evidencija je zauzeta.');
            $path = $directory . '/execution.json';
            $state = is_file($path) ? json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR)
                : ['version' => 1, 'quality' => [], 'handovers' => [], 'requests' => []];
            if (!is_array($state) || ($state['version'] ?? null) !== 1 || !is_array($state['quality'] ?? null)
                || !is_array($state['handovers'] ?? null) || !is_array($state['requests'] ?? null)) throw new RuntimeException('Operativna evidencija je oštećena.');
            foreach (['packing', 'packing_requests'] as $key) if (array_key_exists($key, $state) && !is_array($state[$key])) throw new RuntimeException('Evidencija pakovanja je oštećena.');
            foreach ($state['packing'] ?? [] as $entry) if (!is_array($entry) || !is_array($entry['events'] ?? null) || !is_array($entry['closures'] ?? null)) throw new RuntimeException('Historija pakovanja je oštećena.');
            $result = $callback($state);
            if ($write) {
                $json = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
                $temporary = tempnam($directory, 'execution-');
                if (!$temporary || file_put_contents($temporary, $json) !== strlen($json) || !rename($temporary, $path)) throw new RuntimeException('Operativna evidencija nije sačuvana.');
            }
            return $result;
        } finally {
            if ($temporary && is_file($temporary)) unlink($temporary);
            flock($lock, LOCK_UN); fclose($lock);
        }
    }
}
