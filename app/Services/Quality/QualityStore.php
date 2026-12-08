<?php

namespace App\Services\Quality;

use RuntimeException;

/**
 * Trajna evidencija proizvodne kontrole i dorade (FAZA 3, task 04 i 05).
 *
 * Pantheon nema zapis pregleda s raspodjelom Zadovoljava / Dorada / Škart ni
 * vezu nalaz → dorada → ponovna kontrola (anRepairQty i anScrapQty na RN-u se
 * ne pune). Zato nalazi i dorade žive ovdje, po obrascu WorkIntervalStore:
 * jedan JSON fajl, zaseban lock i atomski upis kroz rename.
 */
class QualityStore
{
    private const SECTIONS = ['findings' => [], 'repairs' => [], 'requests' => []];

    public function __construct(private ?string $directory = null) {}

    public function directory(): string
    {
        $connection = config('services.work_order.target_connection', 'sqlsrv');
        $identity = [$connection, config("database.connections.$connection.host"), config("database.connections.$connection.database")];

        return $this->directory ?? storage_path('app/quality/' . hash('sha256', json_encode($identity)));
    }

    public function read(): array
    {
        return $this->locked(fn (array &$data) => $data, false);
    }

    /** Callback dobija podatke po referenci. Izuzetak u callbacku poništava upis. */
    public function update(callable $callback): mixed
    {
        return $this->locked($callback, true);
    }

    private function locked(callable $callback, bool $write): mixed
    {
        $directory = $this->directory();
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Evidencija kontrole nije dostupna.');
        }
        $lock = fopen($directory . '/ledger.lock', 'c+');
        if (!$lock) {
            throw new RuntimeException('Zaključavanje evidencije kontrole nije dostupno.');
        }
        $temporary = null;
        try {
            if (!flock($lock, $write ? LOCK_EX : LOCK_SH)) {
                throw new RuntimeException('Evidencija kontrole je zauzeta.');
            }
            $path = $directory . '/ledger.json';
            $data = is_file($path) ? json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) : [];
            if (!is_array($data) || ($data !== [] && array_is_list($data))) {
                throw new RuntimeException('Evidencija kontrole je oštećena.');
            }
            $data += self::SECTIONS;
            $result = $callback($data);
            if ($write) {
                $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $temporary = tempnam($directory, 'ledger-');
                if ($temporary === false || file_put_contents($temporary, $json) !== strlen($json)) {
                    throw new RuntimeException('Evidencija kontrole nije sačuvana.');
                }
                if (!rename($temporary, $path)) {
                    throw new RuntimeException('Evidencija kontrole nije sačuvana.');
                }
            }

            return $result;
        } finally {
            if ($temporary && is_file($temporary)) {
                unlink($temporary);
            }
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
