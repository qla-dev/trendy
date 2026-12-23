<?php

namespace App\Services\OperatorWork;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Rad operatera na stavci RN-a (FAZA 3, task 01).
 *
 * Komande: start, hold, resume, end, end_close. Pravila:
 * - jedan operater ima najviše jedan otvoren rad (u toku ili u zastoju), bilo gdje;
 * - više operatera smije raditi istu stavku RN-a, svako na svojoj mašini;
 * - zatvaranje operacije blokira otvoren rad drugog operatera, a svoj rad se
 *   uvijek može završiti;
 * - ponovljen request_id vraća prvi rezultat i ne mijenja evidenciju;
 * - vrijeme je uvijek serversko.
 *
 * Operacija se identifikuje po stavci RN-a (tHF_WOExItem.anQId), ne po šifri.
 * U Pantheon ovaj servis upisuje samo oznaku završetka operacije, kroz
 * callback koji mu proslijedi kontroler. Rad ide u Pantheon tek kroz 6600
 * pri zaključivanju RN-a (task 02).
 */
class OperatorWorkService
{
    public const ACTIONS = ['start', 'hold', 'resume', 'end', 'end_close'];

    public const STATUS_RUNNING = 'running';
    public const STATUS_HELD = 'held';
    public const STATUS_ENDED = 'ended';

    public function __construct(private WorkIntervalStore $store) {}

    /**
     * @param array $actor ['user_id' => int, 'user_name' => string, 'worker' => ?array]
     * @param array $operation ['work_order_key','work_order_id','work_order_number','item_qid','code','name','position','finished']
     * @param array $input ['request_id','machine','reason_qid','reason_code','reason_name','note','confirm_holdup']
     * @param callable|null $closeOperation fn (array $interval): void, upisuje oznaku završetka u Pantheon
     */
    public function command(array $actor, array $operation, string $action, array $input, ?callable $closeOperation = null): array
    {
        if (!in_array($action, self::ACTIONS, true)) {
            throw new OperatorWorkException('Nepoznata komanda.');
        }
        $userId = (int) ($actor['user_id'] ?? 0);
        $requestId = trim((string) ($input['request_id'] ?? ''));
        if ($userId < 1) {
            throw new OperatorWorkException('Korisnik nije prijavljen.', 401);
        }
        if (!Str::isUuid($requestId)) {
            throw new OperatorWorkException('Zahtjev nema ispravan identifikator.');
        }

        return $this->store->update(function (array &$data) use ($actor, $operation, $action, $input, $closeOperation, $userId, $requestId) {
            $requestKey = $userId . ':' . $requestId;
            if (isset($data['requests'][$requestKey])) {
                $previous = $data['requests'][$requestKey];
                if (($previous['action'] ?? '') !== $action) {
                    throw new OperatorWorkException('Isti zahtjev je već poslan za drugu komandu.', 409, 'request_conflict');
                }

                return ['replayed' => true] + (array) $previous['response'];
            }

            $worker = $data['workers'][(string) $userId] ?? null;
            if (!is_array($worker) || (int) ($worker['qid'] ?? 0) < 1) {
                throw new OperatorWorkException('Vaš korisnik nije povezan s Pantheon radnikom. Javite se voditelju.', 403, 'worker_missing');
            }

            $now = Carbon::now();
            $response = match ($action) {
                'start' => $this->start($data, $actor, $worker, $operation, $input, $now),
                'hold' => $this->hold($data, $userId, $input, $now),
                'resume' => $this->resume($data, $userId, $now),
                'end', 'end_close' => $this->end($data, $actor, $operation, $input, $now, $action === 'end_close', $closeOperation),
            };

            // Ponavljanje dolazi za nekoliko sekundi ili minuta; sedmica je dovoljna.
            $cutoff = $now->copy()->subDays(7)->toIso8601String();
            $data['requests'] = array_filter($data['requests'], fn (array $row) => ($row['at'] ?? '') >= $cutoff);
            $data['requests'][$requestKey] = [
                'action' => $action,
                'at' => $now->toIso8601String(),
                'response' => $response,
            ];

            return ['replayed' => false] + $response;
        });
    }

    private function start(array &$data, array $actor, array $worker, array $operation, array $input, CarbonInterface $now): array
    {
        $userId = (int) $actor['user_id'];
        $itemQid = (int) ($operation['item_qid'] ?? 0);
        $workOrderKey = trim((string) ($operation['work_order_key'] ?? ''));
        if ($itemQid < 1 || $workOrderKey === '') {
            throw new OperatorWorkException('Operacija nije odabrana.');
        }
        $machine = $this->resolveMachine($data, $input['machine'] ?? null);
        // Task 05: dorada je isti rad na operaciji, ali vezan za zapis dorade.
        $repair = is_array($operation['repair'] ?? null) ? $operation['repair'] : null;
        $repairId = $repair !== null ? trim((string) ($repair['id'] ?? '')) : null;
        if ($repair !== null && $repairId === '') {
            throw new OperatorWorkException('Dorada nije odabrana.');
        }

        $openIndex = $this->openIndexFor($data, $userId);
        if ($openIndex !== null) {
            $open = $data['intervals'][$openIndex];
            // Ponovljen klik na Početak za isti posao daje isti rezultat.
            if ((int) $open['item_qid'] === $itemQid && $open['work_order_key'] === $workOrderKey
                && ($open['machine']['id'] ?? null) === ($machine['id'] ?? null)
                && ($open['repair_id'] ?? null) === $repairId) {
                return ['message' => 'Rad je već u toku.', 'interval' => $this->present($open, $now)];
            }

            throw new OperatorWorkException(
                'Imate otvoren rad na RN ' . $open['work_order_number'] . ', operacija ' . $open['operation_code']
                . '. Završite ga prije novog početka.',
                409,
                'open_work_exists',
                ['interval' => $this->present($open, $now)]
            );
        }

        // Dorada se radi i na operaciji koja je već zatvorena.
        if ($repair === null && (bool) ($operation['finished'] ?? false)) {
            throw new OperatorWorkException('Operacija je zatvorena. Novi rad na njoj nije moguć.', 409, 'operation_closed');
        }

        $interval = [
            'id' => (string) Str::uuid(),
            'work_order_key' => $workOrderKey,
            'work_order_id' => (string) ($operation['work_order_id'] ?? $workOrderKey),
            'work_order_number' => (string) ($operation['work_order_number'] ?? $workOrderKey),
            'item_qid' => $itemQid,
            'position' => (string) ($operation['position'] ?? ''),
            'operation_code' => (string) ($operation['code'] ?? ''),
            'operation_name' => (string) ($operation['name'] ?? ''),
            'kind' => $repair !== null ? 'repair' : 'regular',
            'repair_id' => $repairId,
            'finding_id' => $repair !== null ? (string) ($repair['finding_id'] ?? '') : null,
            'user_id' => $userId,
            'user_name' => (string) ($actor['user_name'] ?? ''),
            'worker_qid' => (int) $worker['qid'],
            'worker' => (string) $worker['worker'],
            'machine' => $machine,
            'status' => self::STATUS_RUNNING,
            'started_at' => $now->toIso8601String(),
            'ended_at' => null,
            'holdups' => [],
            'closed_operation' => false,
            'audit' => [],
        ];
        $data['intervals'][] = $interval;

        return ['message' => $repair !== null ? 'Dorada je započeta.' : 'Rad je započet.', 'interval' => $this->present($interval, $now)];
    }

    private function hold(array &$data, int $userId, array $input, CarbonInterface $now): array
    {
        $index = $this->requireOpenIndex($data, $userId);
        $interval = &$data['intervals'][$index];
        if ($interval['status'] === self::STATUS_HELD) {
            return ['message' => 'Zastoj je već evidentiran.', 'interval' => $this->present($interval, $now)];
        }

        $reasonQid = (int) ($input['reason_qid'] ?? 0);
        $note = trim((string) ($input['note'] ?? ''));
        if ($reasonQid < 1 && $note === '') {
            throw new OperatorWorkException('Odaberite razlog zastoja ili upišite opis pod Ostalo.');
        }
        if (mb_strlen($note) > 500) {
            throw new OperatorWorkException('Opis zastoja može imati najviše 500 znakova.');
        }

        $interval['holdups'][] = self::namedHoldup([
            'id' => (string) Str::uuid(),
            'reason_qid' => $reasonQid > 0 ? $reasonQid : null,
            'reason_code' => $reasonQid > 0 ? trim((string) ($input['reason_code'] ?? '')) : null,
            'reason_name' => $reasonQid > 0 ? trim((string) ($input['reason_name'] ?? '')) : 'Ostalo',
            'note' => $note !== '' ? $note : null,
            'started_at' => $now->toIso8601String(),
            'ended_at' => null,
        ]);
        $interval['status'] = self::STATUS_HELD;

        return ['message' => 'Zastoj je započet.', 'interval' => $this->present($interval, $now)];
    }

    private function resume(array &$data, int $userId, CarbonInterface $now): array
    {
        $index = $this->requireOpenIndex($data, $userId);
        $interval = &$data['intervals'][$index];
        if ($interval['status'] === self::STATUS_RUNNING) {
            return ['message' => 'Rad je već u toku.', 'interval' => $this->present($interval, $now)];
        }
        $this->closeOpenHoldup($interval, $now);
        $interval['status'] = self::STATUS_RUNNING;

        return ['message' => 'Rad je nastavljen.', 'interval' => $this->present($interval, $now)];
    }

    private function end(array &$data, array $actor, array $operation, array $input, CarbonInterface $now, bool $closeOperation, ?callable $closer): array
    {
        $userId = (int) $actor['user_id'];
        $index = $this->requireOpenIndex($data, $userId);
        $interval = &$data['intervals'][$index];

        if ($interval['status'] === self::STATUS_HELD && !filter_var($input['confirm_holdup'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            throw new OperatorWorkException(
                'Zastoj je još otvoren. Potvrdite da se zastoj i rad završavaju sada.',
                409,
                'holdup_open',
                ['interval' => $this->present($interval, $now)]
            );
        }

        $isRepair = ($interval['kind'] ?? 'regular') === 'repair';
        if ($closeOperation) {
            if ((int) ($operation['item_qid'] ?? 0) !== (int) $interval['item_qid']
                || trim((string) ($operation['work_order_key'] ?? '')) !== $interval['work_order_key']
                || ($isRepair && trim((string) ($operation['repair']['id'] ?? '')) !== ($interval['repair_id'] ?? null))) {
                throw new OperatorWorkException(
                    $isRepair ? 'Možete završiti samo doradu na kojoj radite.' : 'Možete zatvoriti samo operaciju na kojoj radite.',
                    409,
                    'operation_mismatch'
                );
            }
            $others = $isRepair
                ? $this->openOthersOnRepair($data, (string) $interval['repair_id'], $userId)
                : $this->openOthersOnOperation($data, $interval['work_order_key'], (int) $interval['item_qid'], $userId);
            if ($others !== []) {
                throw new OperatorWorkException(
                    ($isRepair ? 'Doradu nije moguće vratiti na kontrolu jer na njoj još rade: ' : 'Operaciju nije moguće zatvoriti jer na njoj još rade: ')
                    . implode(', ', array_map(fn (array $row) => $row['worker'], $others))
                    . '. Svoj rad možete završiti dugmetom Kraj rada.',
                    409,
                    'others_working',
                    ['open' => array_map(fn (array $row) => $this->present($row, $now), $others)]
                );
            }
        }

        $this->closeOpenHoldup($interval, $now);
        $interval['status'] = self::STATUS_ENDED;
        $interval['ended_at'] = $now->toIso8601String();
        $interval['closed_operation'] = $closeOperation;

        if ($closeOperation) {
            // Pantheon upis je unutar locka: ako ne uspije, izuzetak poništava i
            // upis u evidenciju, pa rad ostaje otvoren i komanda se može ponoviti.
            // Za doradu closer vraća komade na kontrolu, a Pantheon operacija se ne dira.
            if ($closer !== null) {
                $closer($interval);
            }
            if (!$isRepair) {
                $data['operations'][$interval['work_order_key'] . '|' . $interval['item_qid']] = [
                    'closed_at' => $now->toIso8601String(),
                    'closed_by' => $userId,
                    'closed_by_name' => (string) ($actor['user_name'] ?? ''),
                    'interval_id' => $interval['id'],
                ];
            }
        }

        $message = $closeOperation ? 'Rad je završen i operacija je zatvorena.' : 'Rad je završen.';
        if ($isRepair) {
            $message = $closeOperation ? 'Dorada je završena i komadi su vraćeni na kontrolu.' : 'Rad na doradi je završen.';
        }

        return ['message' => $message, 'interval' => $this->present($interval, $now)];
    }

    /** Ispravka propuštenog završetka ili pogrešnog vremena, uz obavezan razlog. */
    public function correct(array $actor, string $intervalId, string $endedAt, string $reason): array
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw new OperatorWorkException('Upišite razlog ispravke.');
        }
        try {
            $end = Carbon::parse($endedAt, config('app.timezone'));
        } catch (\Throwable) {
            throw new OperatorWorkException('Vrijeme završetka nije ispravno.');
        }

        return $this->store->update(function (array &$data) use ($actor, $intervalId, $end, $reason) {
            $now = Carbon::now();
            $index = $this->indexById($data, $intervalId);
            $interval = &$data['intervals'][$index];
            if (($interval['settled'] ?? null) !== null) {
                throw new OperatorWorkException('Rad je već obračunat u dokumentu ' . $interval['settled']['document'] . ' i ne može se ispraviti.', 409, 'interval_settled');
            }
            $start = Carbon::parse($interval['started_at']);
            if ($end->lessThanOrEqualTo($start)) {
                throw new OperatorWorkException('Završetak mora biti poslije početka rada (' . $start->format('d.m.Y. H:i') . ').');
            }
            if ($end->greaterThan($now)) {
                throw new OperatorWorkException('Završetak ne može biti u budućnosti.');
            }
            foreach ($interval['holdups'] as $holdup) {
                if (Carbon::parse($holdup['started_at'])->greaterThan($end)) {
                    throw new OperatorWorkException('Završetak ne može biti prije početka evidentiranog zastoja.');
                }
            }

            $before = ['status' => $interval['status'], 'ended_at' => $interval['ended_at']];
            $this->closeOpenHoldup($interval, $end);
            foreach ($interval['holdups'] as &$holdup) {
                if (Carbon::parse($holdup['ended_at'])->greaterThan($end)) {
                    $holdup['ended_at'] = $end->toIso8601String();
                }
            }
            unset($holdup);
            $interval['status'] = self::STATUS_ENDED;
            $interval['ended_at'] = $end->toIso8601String();
            $interval['audit'][] = [
                'action' => 'correct_end',
                'at' => $now->toIso8601String(),
                'user_id' => (int) ($actor['user_id'] ?? 0),
                'user_name' => (string) ($actor['user_name'] ?? ''),
                'reason' => $reason,
                'before' => $before,
                'after' => ['status' => $interval['status'], 'ended_at' => $interval['ended_at']],
            ];

            return ['message' => 'Ispravka je sačuvana.', 'interval' => $this->present($interval, $now)];
        });
    }

    /**
     * Stanje za ekran nakon skeniranja: moj otvoren rad, status svake operacije
     * RN-a i otvorene dorade (task 05).
     *
     * @param array $repairs dorade RN-a koje još nisu vraćene na kontrolu (QualityService)
     */
    public function workOrderState(string $workOrderKey, int $userId, array $operations, array $repairs = []): array
    {
        $data = $this->store->read();
        $now = Carbon::now();
        $open = $this->openIndexFor($data, $userId);
        $mine = $open !== null ? $this->present($data['intervals'][$open], $now) : null;

        $byItem = [];
        $byRepair = [];
        foreach ($data['intervals'] as $interval) {
            if ($interval['work_order_key'] !== $workOrderKey) {
                continue;
            }
            if (($interval['kind'] ?? 'regular') === 'repair') {
                $byRepair[(string) $interval['repair_id']][] = $interval;
            } else {
                $byItem[(int) $interval['item_qid']][] = $interval;
            }
        }

        $repairRows = [];
        foreach ($repairs as $repair) {
            $intervals = $byRepair[(string) $repair['id']] ?? [];
            $myStatus = 'not_started';
            foreach ($intervals as $row) {
                if ((int) $row['user_id'] !== $userId) continue;
                if ($row['status'] !== self::STATUS_ENDED) {
                    $myStatus = $row['status'];
                    break;
                }
                $myStatus = 'ended';
            }
            $repairRows[] = [
                'id' => (string) $repair['id'],
                'finding_id' => (string) ($repair['finding_id'] ?? ''),
                'item_qid' => (int) $repair['item_qid'],
                'position' => (string) ($repair['position'] ?? ''),
                'code' => (string) ($repair['operation_code'] ?? ''),
                'name' => (string) ($repair['operation_name'] ?? ''),
                'quantity' => (string) $repair['quantity'],
                'reason' => (string) ($repair['reason'] ?? ''),
                'status' => $intervals !== [] ? 'in_progress' : 'not_started',
                'my_status' => $myStatus,
                'interval_count' => count($intervals),
                'open' => array_map(fn (array $row) => $this->present($row, $now), array_values(array_filter($intervals, fn (array $row) => $row['status'] !== self::STATUS_ENDED))),
            ];
        }

        $rows = [];
        foreach ($operations as $operation) {
            $itemQid = (int) ($operation['item_qid'] ?? 0);
            $intervals = $byItem[$itemQid] ?? [];
            $openRows = array_values(array_filter($intervals, fn (array $row) => $row['status'] !== self::STATUS_ENDED));
            $myRows = array_values(array_filter($intervals, fn (array $row) => (int) $row['user_id'] === $userId));
            $finished = (bool) ($operation['finished'] ?? false);

            $myStatus = 'not_started';
            foreach ($myRows as $row) {
                if ($row['status'] !== self::STATUS_ENDED) {
                    $myStatus = $row['status'];
                    break;
                }
                $myStatus = 'ended';
            }

            $rows[] = [
                'item_qid' => $itemQid,
                'position' => (string) ($operation['position'] ?? ''),
                'code' => (string) ($operation['code'] ?? ''),
                'name' => (string) ($operation['name'] ?? ''),
                'finished' => $finished,
                'status' => $finished ? 'finished' : ($intervals !== [] ? 'in_progress' : 'not_started'),
                'my_status' => $myStatus,
                'interval_count' => count($intervals),
                'open' => array_map(fn (array $row) => $this->present($row, $now), $openRows),
            ];
        }

        return [
            'server_time' => $now->toIso8601String(),
            'worker' => $data['workers'][(string) $userId] ?? null,
            'my_open' => $mine,
            'machines' => array_values(array_filter($data['machines'], fn (array $machine) => (bool) ($machine['active'] ?? true))),
            'operations' => $rows,
            'repairs' => $repairRows,
        ];
    }

    /** Pregled za voditelja. */
    public function overview(int $recentLimit = 50): array
    {
        $data = $this->store->read();
        $now = Carbon::now();
        $open = [];
        $recent = [];
        foreach ($data['intervals'] as $interval) {
            if ($interval['status'] !== self::STATUS_ENDED) {
                $open[] = $this->present($interval, $now);
            } else {
                $recent[] = $this->present($interval, $now);
            }
        }
        usort($open, fn (array $a, array $b) => strcmp($a['started_at'], $b['started_at']));
        usort($recent, fn (array $a, array $b) => strcmp((string) $b['ended_at'], (string) $a['ended_at']));

        return [
            'server_time' => $now->toIso8601String(),
            'open' => $open,
            'recent' => array_slice($recent, 0, $recentLimit),
            'workers' => $data['workers'],
            'machines' => $data['machines'],
        ];
    }

    /**
     * Historija zastoja (task 03): svaki zastoj s razlogom, napomenom, od–do i
     * trajanjem, uz zbir po razlogu. Otvoren zastoj traje do sada.
     *
     * @param array $filters ['work_order' => dio broja RN-a, 'reason' => naziv razloga, 'from' => Y-m-d, 'to' => Y-m-d]
     */
    public function holdupHistory(array $filters = [], int $limit = 500): array
    {
        $now = Carbon::now();
        $timezone = (string) config('app.timezone', 'UTC');
        $workOrder = mb_strtolower(preg_replace('/[\s-]+/', '', trim((string) ($filters['work_order'] ?? ''))));
        $reason = trim((string) ($filters['reason'] ?? ''));
        $from = trim((string) ($filters['from'] ?? '')) !== '' ? Carbon::parse($filters['from'], $timezone)->startOfDay() : null;
        $to = trim((string) ($filters['to'] ?? '')) !== '' ? Carbon::parse($filters['to'], $timezone)->endOfDay() : null;

        $rows = [];
        $reasons = [];
        foreach ($this->store->read()['intervals'] as $interval) {
            foreach ($interval['holdups'] as $holdup) {
                $holdup = self::namedHoldup($holdup);
                $name = (string) ($holdup['reason_name'] ?? 'Ostalo');
                $reasons[$name] = true;
                $start = Carbon::parse($holdup['started_at']);
                $end = $holdup['ended_at'] !== null ? Carbon::parse($holdup['ended_at']) : null;

                $number = mb_strtolower(preg_replace('/[\s-]+/', '', $interval['work_order_number'] . ' ' . $interval['work_order_key']));
                if ($workOrder !== '' && !str_contains($number, $workOrder)) continue;
                if ($reason !== '' && $name !== $reason) continue;
                if ($from !== null && $start->lessThan($from)) continue;
                if ($to !== null && $start->greaterThan($to)) continue;

                $rows[] = [
                    'interval_id' => $interval['id'],
                    'work_order_id' => $interval['work_order_id'],
                    'work_order_number' => $interval['work_order_number'],
                    'operation_code' => $interval['operation_code'],
                    'operation_name' => $interval['operation_name'],
                    'position' => $interval['position'],
                    'worker' => $interval['worker'],
                    'machine' => $interval['machine']['name'] ?? null,
                    'reason_qid' => $holdup['reason_qid'] ?? null,
                    'reason_name' => $name,
                    'note' => $holdup['note'] ?? null,
                    'started_at' => $holdup['started_at'],
                    'ended_at' => $holdup['ended_at'],
                    'open' => $end === null,
                    'minutes' => round(max(0, $start->diffInSeconds($end ?? $now, false)) / 60, 2),
                ];
            }
        }
        usort($rows, fn (array $a, array $b) => strcmp($b['started_at'], $a['started_at']));

        $summary = [];
        foreach ($rows as $row) {
            $summary[$row['reason_name']] ??= ['reason_name' => $row['reason_name'], 'count' => 0, 'minutes' => 0.0];
            $summary[$row['reason_name']]['count']++;
            $summary[$row['reason_name']]['minutes'] += $row['minutes'];
        }
        usort($summary, fn (array $a, array $b) => $b['minutes'] <=> $a['minutes']);
        $reasonNames = array_keys($reasons);
        sort($reasonNames);

        return [
            'rows' => array_slice($rows, 0, $limit),
            'total' => count($rows),
            'total_minutes' => round(array_sum(array_column($rows, 'minutes')), 2),
            'summary' => array_values(array_map(fn (array $item) => ['minutes' => round($item['minutes'], 2)] + $item, $summary)),
            'reasons' => $reasonNames,
        ];
    }

    /** Svi intervali jedne stavke ili cijelog RN-a, za obračun (task 02). */
    public function intervalsForWorkOrder(string $workOrderKey): array
    {
        $now = Carbon::now();

        return array_values(array_map(
            fn (array $row) => $this->present($row, $now),
            array_filter($this->store->read()['intervals'], fn (array $row) => $row['work_order_key'] === $workOrderKey)
        ));
    }

    /**
     * Voditelj unosi rad koji operater nije zabilježio (task 02). Interval je
     * odmah završen, nosi oznaku source=manual i audit s razlogom, a dalje se
     * obračunava kao svaki drugi interval.
     *
     * @param array $worker ['id' => Pantheon anQId, 'worker' => acWorker]
     */
    public function addManual(array $actor, array $worker, array $operation, string $startedAt, string $endedAt, ?string $machineId, string $reason): array
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw new OperatorWorkException('Upišite razlog unosa propuštenog rada.');
        }
        $itemQid = (int) ($operation['item_qid'] ?? 0);
        $workOrderKey = trim((string) ($operation['work_order_key'] ?? ''));
        if ($itemQid < 1 || $workOrderKey === '') {
            throw new OperatorWorkException('Operacija nije odabrana.');
        }
        if ((int) ($worker['id'] ?? 0) < 1 || trim((string) ($worker['worker'] ?? '')) === '') {
            throw new OperatorWorkException('Odaberite Pantheon radnika.');
        }
        try {
            $start = Carbon::parse($startedAt, config('app.timezone'));
            $end = Carbon::parse($endedAt, config('app.timezone'));
        } catch (\Throwable) {
            throw new OperatorWorkException('Početak i kraj rada moraju biti ispravni datumi.');
        }

        return $this->store->update(function (array &$data) use ($actor, $worker, $operation, $itemQid, $workOrderKey, $start, $end, $machineId, $reason) {
            $now = Carbon::now();
            if ($end->lessThanOrEqualTo($start)) {
                throw new OperatorWorkException('Kraj rada mora biti poslije početka.');
            }
            if ($end->greaterThan($now)) {
                throw new OperatorWorkException('Kraj rada ne može biti u budućnosti.');
            }
            if ($start->diffInHours($end) >= 24) {
                throw new OperatorWorkException('Jedan unos rada može trajati najviše 24 sata.');
            }
            $machine = $this->resolveMachine($data, $machineId);

            foreach ($data['intervals'] as $existing) {
                if (trim((string) $existing['work_order_key']) === $workOrderKey && ($existing['settled'] ?? null) !== null) {
                    throw new OperatorWorkException('Rad na ovom RN-u je već obračunat u dokumentu ' . $existing['settled']['document'] . '.', 409, 'interval_settled');
                }
                if ((int) $existing['worker_qid'] !== (int) $worker['id']) {
                    continue;
                }
                // Radnik ne može u isto vrijeme raditi dva posla.
                $existingStart = Carbon::parse($existing['started_at']);
                $existingEnd = $existing['ended_at'] !== null ? Carbon::parse($existing['ended_at']) : $now;
                if ($start->lessThan($existingEnd) && $end->greaterThan($existingStart)) {
                    throw new OperatorWorkException(
                        'Radnik ' . $worker['worker'] . ' već ima evidentiran rad od ' . $existingStart->format('d.m.Y. H:i')
                        . ' do ' . ($existing['ended_at'] !== null ? $existingEnd->format('d.m.Y. H:i') : 'sada')
                        . ' (RN ' . $existing['work_order_number'] . ', ' . $existing['operation_code'] . ').',
                        409,
                        'overlap'
                    );
                }
            }

            $interval = [
                'id' => (string) Str::uuid(),
                'work_order_key' => $workOrderKey,
                'work_order_id' => (string) ($operation['work_order_id'] ?? $workOrderKey),
                'work_order_number' => (string) ($operation['work_order_number'] ?? $workOrderKey),
                'item_qid' => $itemQid,
                'position' => (string) ($operation['position'] ?? ''),
                'operation_code' => (string) ($operation['code'] ?? ''),
                'operation_name' => (string) ($operation['name'] ?? ''),
                'kind' => 'regular',
                'source' => 'manual',
                // Unos nije operaterov rad u toku, pa ne zauzima njegov "jedan otvoren rad".
                'user_id' => 0,
                'user_name' => '',
                'worker_qid' => (int) $worker['id'],
                'worker' => (string) $worker['worker'],
                'machine' => $machine,
                'status' => self::STATUS_ENDED,
                'started_at' => $start->toIso8601String(),
                'ended_at' => $end->toIso8601String(),
                'holdups' => [],
                'closed_operation' => false,
                'audit' => [[
                    'action' => 'manual_add',
                    'at' => $now->toIso8601String(),
                    'user_id' => (int) ($actor['user_id'] ?? 0),
                    'user_name' => (string) ($actor['user_name'] ?? ''),
                    'reason' => $reason,
                    'before' => null,
                    'after' => ['status' => self::STATUS_ENDED, 'started_at' => $start->toIso8601String(), 'ended_at' => $end->toIso8601String()],
                ]],
            ];
            $data['intervals'][] = $interval;

            return ['message' => 'Propušteni rad je dodan.', 'interval' => $this->present($interval, $now)];
        });
    }

    /** Intervali RN-a kako su u ledgeru, bez izračunatih polja (ulaz za task 02). */
    public function rawIntervalsForWorkOrder(string $workOrderKey): array
    {
        $workOrderKey = trim($workOrderKey);

        return array_values(array_filter(
            $this->store->read()['intervals'],
            fn (array $row) => trim((string) $row['work_order_key']) === $workOrderKey
        ));
    }

    /** Označava intervale obračunate u 6600, poslije potvrđenog zaključivanja RN-a. */
    public function markSettled(array $intervalIds, string $document, CarbonInterface $at): void
    {
        $ids = array_flip($intervalIds);
        $this->store->update(function (array &$data) use ($ids, $document, $at) {
            foreach ($data['intervals'] as &$interval) {
                if (isset($ids[$interval['id']]) && ($interval['settled'] ?? null) === null) {
                    $interval['settled'] = ['document' => $document, 'at' => $at->toIso8601String()];
                }
            }
            unset($interval);
        });
    }

    public function workerFor(int $userId): ?array
    {
        $worker = $this->store->read()['workers'][(string) $userId] ?? null;

        return is_array($worker) ? $worker : null;
    }

    /** @param array|null $worker ['id' => anQId, 'worker' => acWorker, 'text' => ime], null uklanja vezu */
    public function linkWorker(array $actor, int $userId, ?array $worker): void
    {
        $this->store->update(function (array &$data) use ($actor, $userId, $worker) {
            $key = (string) $userId;
            if ($worker === null) {
                if (($open = $this->openIndexFor($data, $userId)) !== null) {
                    throw new OperatorWorkException('Korisnik ima otvoren rad. Prvo ga završite ili ispravite.', 409);
                }
                unset($data['workers'][$key]);

                return;
            }
            foreach ($data['workers'] as $otherUser => $linked) {
                if ((string) $otherUser !== $key && (int) ($linked['qid'] ?? 0) === (int) $worker['id']) {
                    throw new OperatorWorkException('Ovaj Pantheon radnik je već povezan s drugim korisnikom.', 409);
                }
            }
            $data['workers'][$key] = [
                'qid' => (int) $worker['id'],
                'worker' => (string) $worker['worker'],
                'text' => (string) ($worker['text'] ?? $worker['worker']),
                'linked_by' => (string) ($actor['user_name'] ?? ''),
                'linked_at' => Carbon::now()->toIso8601String(),
            ];
        });
    }

    /** @param string[] $names spisak mašina; postojeći ID-ovi se zadržavaju, uklonjene postaju neaktivne */
    public function saveMachines(array $names): array
    {
        return $this->store->update(function (array &$data) use ($names) {
            $wanted = [];
            foreach ($names as $name) {
                $name = trim(preg_replace('/\s+/u', ' ', (string) $name));
                if ($name !== '' && mb_strlen($name) <= 80) {
                    $wanted[mb_strtolower($name)] = $name;
                }
            }
            foreach ($data['machines'] as &$machine) {
                $lower = mb_strtolower($machine['name']);
                $machine['active'] = isset($wanted[$lower]);
                if (isset($wanted[$lower])) {
                    $machine['name'] = $wanted[$lower];
                    unset($wanted[$lower]);
                }
            }
            unset($machine);
            foreach ($wanted as $name) {
                $data['machines'][] = ['id' => (string) Str::uuid(), 'name' => $name, 'active' => true];
            }

            return $data['machines'];
        });
    }

    private function resolveMachine(array $data, mixed $machineId): ?array
    {
        $machineId = trim((string) ($machineId ?? ''));
        if ($machineId === '') {
            return null; // Mašina nije obavezna.
        }
        foreach ($data['machines'] as $machine) {
            if ($machine['id'] === $machineId && ($machine['active'] ?? true)) {
                return ['id' => $machine['id'], 'name' => $machine['name']];
            }
        }

        throw new OperatorWorkException('Odabrana mašina nije na spisku.');
    }

    private function openIndexFor(array $data, int $userId): ?int
    {
        foreach ($data['intervals'] as $index => $interval) {
            if ((int) $interval['user_id'] === $userId && $interval['status'] !== self::STATUS_ENDED) {
                return $index;
            }
        }

        return null;
    }

    private function requireOpenIndex(array $data, int $userId): int
    {
        $index = $this->openIndexFor($data, $userId);
        if ($index === null) {
            throw new OperatorWorkException('Nemate otvoren rad.', 409, 'no_open_work');
        }

        return $index;
    }

    private function indexById(array $data, string $intervalId): int
    {
        foreach ($data['intervals'] as $index => $interval) {
            if ($interval['id'] === $intervalId) {
                return $index;
            }
        }

        throw new OperatorWorkException('Evidencija rada nije pronađena.', 404);
    }

    private function openOthersOnOperation(array $data, string $workOrderKey, int $itemQid, int $userId): array
    {
        return array_values(array_filter($data['intervals'], fn (array $row) => $row['work_order_key'] === $workOrderKey
            && ($row['kind'] ?? 'regular') === 'regular'
            && (int) $row['item_qid'] === $itemQid
            && (int) $row['user_id'] !== $userId
            && $row['status'] !== self::STATUS_ENDED));
    }

    private function openOthersOnRepair(array $data, string $repairId, int $userId): array
    {
        return array_values(array_filter($data['intervals'], fn (array $row) => ($row['repair_id'] ?? null) === $repairId
            && (int) $row['user_id'] !== $userId
            && $row['status'] !== self::STATUS_ENDED));
    }

    private function closeOpenHoldup(array &$interval, CarbonInterface $at): void
    {
        foreach ($interval['holdups'] as &$holdup) {
            if ($holdup['ended_at'] === null) {
                $holdup['ended_at'] = $at->toIso8601String();
            }
        }
        unset($holdup);
    }

    /**
     * Ponuđeni razlog bez Pantheon šifre (faza3.holdup_notes) je sam svoj naziv, a ne
     * „Ostalo” s napomenom. Važi i za ranije upisane zastoje. „Ostalo” ostaje samo za slobodan opis.
     */
    private static function namedHoldup(array $holdup): array
    {
        $note = (string) ($holdup['note'] ?? '');
        if (($holdup['reason_qid'] ?? null) === null && in_array($note, (array) config('faza3.holdup_notes', []), true)) {
            $holdup['reason_name'] = $note;
            $holdup['note'] = null;
        }

        return $holdup;
    }

    /** Interval za prikaz, s izračunatim bruto minutama i minutama zastoja. */
    public function present(array $interval, CarbonInterface $now): array
    {
        $start = Carbon::parse($interval['started_at']);
        $end = $interval['ended_at'] !== null ? Carbon::parse($interval['ended_at']) : $now;
        $holdupSeconds = 0;
        $holdups = [];
        foreach ($interval['holdups'] as $holdup) {
            $holdupEnd = $holdup['ended_at'] !== null ? Carbon::parse($holdup['ended_at']) : $now;
            $seconds = max(0, Carbon::parse($holdup['started_at'])->diffInSeconds($holdupEnd, false));
            $holdupSeconds += $seconds;
            $holdups[] = self::namedHoldup($holdup) + ['minutes' => round($seconds / 60, 2)];
        }
        $grossSeconds = max(0, $start->diffInSeconds($end, false));

        return array_merge($interval, [
            'holdups' => $holdups,
            'gross_minutes' => round($grossSeconds / 60, 2),
            'holdup_minutes' => round($holdupSeconds / 60, 2),
            'manual' => ($interval['source'] ?? null) === 'manual',
            'corrected' => array_filter($interval['audit'], fn (array $entry) => ($entry['action'] ?? '') !== 'manual_add') !== [],
        ]);
    }
}
