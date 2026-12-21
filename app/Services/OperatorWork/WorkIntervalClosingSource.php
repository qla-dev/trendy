<?php

namespace App\Services\OperatorWork;

/**
 * Pretvara intervale iz ledgera operatera u pregled operacija za Zaključi RN
 * (FAZA 3, task 02) i provjerava da li je rad kompletan.
 *
 * RN je "mjeren" čim ima bar jedan redovni interval na operaciji koja ulazi u
 * 6600. Takav RN se zaključuje samo iz intervala. RN bez intervala ostaje na
 * starom ručnom unosu.
 */
class WorkIntervalClosingSource
{
    public function __construct(private WorkIntervalTiming $timing) {}

    /**
     * @param array $intervals sirovi intervali RN-a iz ledgera
     * @param array $operations stavke RN-a: item_qid, position, code, name, optional, checkpoint
     */
    public function summarize(array $intervals, array $operations): array
    {
        $byItem = [];
        foreach ($operations as $operation) {
            $byItem[(int) $operation['item_qid']] = $operation;
        }

        $summary = [];
        $notices = [];
        $measured = false;
        foreach ($intervals as $interval) {
            // Dorada (task 05, odluka 8. 12.) ulazi u 6600 na istoj operaciji, ali
            // se vodi odvojeno. RN postaje "mjeren" samo redovnim radom.
            $kind = (string) ($interval['kind'] ?? 'regular');
            if (!in_array($kind, ['regular', 'repair'], true)) {
                continue;
            }
            $isRepair = $kind === 'repair';

            $itemQid = (int) ($interval['item_qid'] ?? 0);
            $operation = $byItem[$itemQid] ?? null;
            if ($operation === null) {
                $notices[] = 'Rad radnika ' . ($interval['worker'] ?? '') . ' na operaciji ' . ($interval['operation_code'] ?? '')
                    . ' nije obračunat jer ta stavka više nije na radnom nalogu.';
                continue;
            }
            if ($operation['checkpoint']) {
                // OP50/OP60 i kontrolne tačke ostaju samo operativno vidljive.
                continue;
            }

            if (!$isRepair) {
                $measured = true;
            }
            $summary[$itemQid] ??= $this->emptyOperation($operation);

            if (($interval['ended_at'] ?? null) === null) {
                $summary[$itemQid]['open'][] = (string) ($interval['worker'] ?? '') . ($isRepair ? ' (dorada)' : '');
                continue;
            }

            $timing = $this->timing->measure($interval);
            if ($isRepair) {
                $summary[$itemQid]['repair_net_minutes'] += $timing['net_minutes'];
            } else {
                $summary[$itemQid]['regular_entries']++;
            }
            $summary[$itemQid]['entries'][] = [
                'interval_id' => (string) $interval['id'],
                'kind' => $kind,
                'repair_id' => $isRepair ? (string) ($interval['repair_id'] ?? '') : null,
                'user_id' => (int) ($interval['user_id'] ?? 0),
                'worker_qid' => (int) ($interval['worker_qid'] ?? 0),
                'worker' => (string) ($interval['worker'] ?? ''),
                'machine' => (string) ($interval['machine']['name'] ?? ''),
                'started_at' => $timing['started_at'],
                'ended_at' => $timing['ended_at'],
                'gross_minutes' => $timing['gross_minutes'],
                'holdup_minutes' => $timing['holdup_minutes'],
                'break_minutes' => $timing['break_minutes'],
                'deducted_minutes' => $timing['deducted_minutes'],
                'net_minutes' => $timing['net_minutes'],
                'holdups' => $timing['holdups'],
                'manual' => ($interval['source'] ?? null) === 'manual',
                'corrected' => array_filter($interval['audit'] ?? [], fn (array $entry) => ($entry['action'] ?? '') !== 'manual_add') !== [],
            ];
            foreach (['gross_minutes', 'holdup_minutes', 'break_minutes', 'net_minutes'] as $field) {
                $summary[$itemQid][$field] += $timing[$field];
            }
        }

        $blocking = [];
        $missing = [];
        if ($measured) {
            foreach ($operations as $operation) {
                if ($operation['checkpoint']) {
                    continue;
                }
                $itemQid = (int) $operation['item_qid'];
                $label = $operation['code'] . ' (poz. ' . $operation['position'] . ')';
                $open = $summary[$itemQid]['open'] ?? [];
                if ($open !== []) {
                    $blocking[] = $label . ': rad je još otvoren (' . implode(', ', array_unique($open)) . ').';
                    continue;
                }
                if (($summary[$itemQid]['regular_entries'] ?? 0) === 0 && !$operation['optional']) {
                    $blocking[] = $label . ': nema evidentiranog rada.';
                    $missing[] = [
                        'item_qid' => $itemQid,
                        'position' => (int) $operation['position'],
                        'code' => (string) $operation['code'],
                        'name' => (string) $operation['name'],
                    ];
                }
            }
        }

        foreach ($summary as &$operation) {
            usort($operation['entries'], fn (array $a, array $b) => $a['started_at'] <=> $b['started_at']);
        }
        unset($operation);

        if (!$measured) {
            $repairMinutes = array_sum(array_column($summary, 'repair_net_minutes'));
            if ($repairMinutes > 0) {
                $notices[] = 'Dorada (' . round($repairMinutes, 2) . ' min) nije obračunata u 6600, jer RN nema mjereni redovni rad i zaključuje se ručnim unosom.';
            }
        }

        // Redoslijed pozicija na RN-u.
        $ordered = [];
        foreach ($operations as $operation) {
            if (isset($summary[(int) $operation['item_qid']])) {
                $ordered[] = $summary[(int) $operation['item_qid']];
            }
        }

        return [
            'measured' => $measured,
            'operations' => $ordered,
            'net_minutes' => array_sum(array_column($ordered, 'net_minutes')),
            'blocking' => $blocking,
            'missing' => $missing,
            'notices' => $notices,
        ];
    }

    private function emptyOperation(array $operation): array
    {
        return [
            'item_qid' => (int) $operation['item_qid'],
            'position' => (int) $operation['position'],
            'code' => (string) $operation['code'],
            'name' => (string) $operation['name'],
            'entries' => [],
            'open' => [],
            'regular_entries' => 0,
            'gross_minutes' => 0.0,
            'holdup_minutes' => 0.0,
            'break_minutes' => 0.0,
            'net_minutes' => 0.0,
            'repair_net_minutes' => 0.0,
        ];
    }
}
