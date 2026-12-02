<?php

namespace App\Services\OperatorWork;

use RuntimeException;

/**
 * Trajna aplikacijska evidencija radnih intervala operatera (FAZA 3, task 01).
 *
 * Pantheon nema pojedinačne intervale ni zastoje s početkom i krajem, a
 * nativna registracija (tHF_WOExRegOper) se u Trendyju ne koristi. Zato se
 * živi događaji čuvaju ovdje, po obrascu ProcurementStore: jedan JSON fajl,
 * zaseban lock fajl koji preživljava atomsku zamjenu i upis kroz rename.
 * Svi zahtjevi aplikacije dijele isti lock, pa je "jedan otvoren rad po
 * operateru" provjeren i kad stignu dva istovremena zahtjeva.
 */
class WorkIntervalStore
{
    private const SECTIONS = ['intervals' => [], 'requests' => [], 'workers' => [], 'machines' => [], 'operations' => []];

    public function __construct(private ?string $directory = null) {}

    public function directory(): string
    {
        $connection = config('services.work_order.target_connection', 'sqlsrv');
        $identity = [$connection, config("database.connections.$connection.host"), config("database.connections.$connection.database")];

        return $this->directory ?? storage_path('app/operator-work/' . hash('sha256', json_encode($identity)));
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
            throw new RuntimeException('Evidencija rada nije dostupna.');
        }
        $lock = fopen($directory . '/ledger.lock', 'c+');
        if (!$lock) {
            throw new RuntimeException('Zaključavanje evidencije rada nije dostupno.');
        }
        $temporary = null;
        try {
            if (!flock($lock, $write ? LOCK_EX : LOCK_SH)) {
                throw new RuntimeException('Evidencija rada je zauzeta.');
            }
            $path = $directory . '/ledger.json';
            $data = is_file($path) ? json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) : [];
            if (!is_array($data) || ($data !== [] && array_is_list($data))) {
                throw new RuntimeException('Evidencija rada je oštećena.');
            }
            $data += self::SECTIONS;
            $result = $callback($data);
            if ($write) {
                $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $temporary = tempnam($directory, 'ledger-');
                if ($temporary === false || file_put_contents($temporary, $json) !== strlen($json)) {
                    throw new RuntimeException('Evidencija rada nije sačuvana.');
                }
                if (!rename($temporary, $path)) {
                    throw new RuntimeException('Evidencija rada nije sačuvana.');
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
