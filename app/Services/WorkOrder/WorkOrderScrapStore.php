<?php

namespace App\Services\WorkOrder;

use RuntimeException;

/** Private per-RN ledger; no Pantheon schema changes or RN note overloading. */
class WorkOrderScrapStore
{
    public function __construct(private ?string $root = null) {}

    public function directory(): string
    {
        $connection = config('services.work_order.target_connection', 'work_order_target');
        $identity = [$connection, config("database.connections.$connection.host"), config("database.connections.$connection.database")];
        return ($this->root ?? config('work_order_scrap.path')) . '/' . hash('sha256', json_encode($identity));
    }

    public function read(string $key): array
    {
        return $this->locked($key, fn (array &$state) => $state, false);
    }

    public function update(string $key, callable $callback): mixed
    {
        return $this->locked($key, $callback, true);
    }

    private function locked(string $key, callable $callback, bool $write): mixed
    {
        $directory = $this->directory();
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Evidencija škarta nije dostupna.');
        }
        $prefix = $directory . '/' . hash('sha256', $key);
        $lock = fopen($prefix . '.lock', 'c+');
        if (!$lock) throw new RuntimeException('Evidenciju škarta nije moguće zaključati.');
        $temporary = null;
        try {
            if (!flock($lock, $write ? LOCK_EX : LOCK_SH)) throw new RuntimeException('Evidencija škarta je zauzeta.');
            $path = $prefix . '.json';
            $state = is_file($path)
                ? json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR)
                : ['version' => 1, 'work_order_key' => $key, 'scraps' => [], 'replacements' => [], 'requests' => []];
            if (!is_array($state) || ($state['version'] ?? null) !== 1 || ($state['work_order_key'] ?? null) !== $key
                || !is_array($state['scraps'] ?? null) || !is_array($state['replacements'] ?? null) || !is_array($state['requests'] ?? null)) {
                throw new RuntimeException('Evidencija škarta je oštećena.');
            }
            $result = $callback($state);
            if ($write) {
                $json = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
                $temporary = tempnam($directory, 'scrap-');
                if (!$temporary || file_put_contents($temporary, $json) !== strlen($json) || !rename($temporary, $path)) {
                    throw new RuntimeException('Evidencija škarta nije sačuvana.');
                }
            }
            return $result;
        } finally {
            if ($temporary && is_file($temporary)) unlink($temporary);
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
