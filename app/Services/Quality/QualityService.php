<?php

namespace App\Services\Quality;

use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Proizvodna kontrola na RN-u (FAZA 3, task 04) i dorada (task 05).
 *
 * Pravila:
 * - prvi pregled troši preostalu količinu RN-a: zbir pregledanih komada nikad ne
 *   prelazi planiranu količinu, pa se isti fizički komad ne broji dvaput;
 * - zbir Zadovoljava + Dorada + Škart mora biti tačno pregledana količina;
 * - nalaz Dorada odmah otvara zapis dorade na istom RN-u (količina, razlog,
 *   operacija koju treba ponoviti);
 * - ponovna kontrola dorade pregleda tačno količinu te dorade i ne mijenja
 *   preostalu količinu RN-a, nego premješta dorađene komade u Zadovoljava,
 *   Škart ili novu doradu;
 * - odobreno (Zadovoljava) je kumulativno i raste samo novim Zadovoljava;
 * - kontrolna tačka (OP60) se zatvara automatski kad je pregledana cijela
 *   količina i nijedna dorada nije otvorena;
 * - ponovljen request_id vraća prvi rezultat.
 */
class QualityService
{
    public const SCALE = 6;

    public function __construct(private QualityStore $store, private ?QualityEvents $events = null) {}

    /**
     * @param array $actor ['user_id' => int, 'user_name' => string]
     * @param array $workOrder ['work_order_key','work_order_id','work_order_number','plan_quantity','closed',
     *                          'checkpoint' => ?['item_qid','code','position','finished'],
     *                          'operations' => [['item_qid','position','code','name','checkpoint']]]
     * @param array $input ['request_id','inspected','accepted','repair','scrap','reason','repair_item_qid','repair_id']
     * @param callable|null $closeCheckpoint fn (array $checkpoint): void, upisuje završetak kontrole u Pantheon
     */
    public function inspect(array $actor, array $workOrder, array $input, ?callable $closeCheckpoint = null): array
    {
        $userId = (int) ($actor['user_id'] ?? 0);
        $requestId = trim((string) ($input['request_id'] ?? ''));
        if ($userId < 1) {
            throw new QualityException('Korisnik nije prijavljen.', 401);
        }
        if (!Str::isUuid($requestId)) {
            throw new QualityException('Zahtjev nema ispravan identifikator.');
        }
        $key = trim((string) ($workOrder['work_order_key'] ?? ''));
        if ($key === '') {
            throw new QualityException('Radni nalog nije pronađen.', 404);
        }

        $inspected = $this->quantity($input['inspected'] ?? null, 'Pregledana količina');
        $accepted = $this->quantity($input['accepted'] ?? '0', 'Zadovoljava', true);
        $repair = $this->quantity($input['repair'] ?? '0', 'Dorada', true);
        $scrap = $this->quantity($input['scrap'] ?? '0', 'Škart', true);
        $clean = fn (mixed $value): string => trim(preg_replace('/\s+/u', ' ', (string) ($value ?? '')));
        // Stari klijenti šalju jedan zajednički `reason`; tada važi za doradu i škart.
        $legacyReason = $clean($input['reason'] ?? '');
        $repairReason = $clean($input['repair_reason'] ?? '') ?: $legacyReason;
        $scrapReason = $clean($input['scrap_reason'] ?? '') ?: $legacyReason;
        $repairItemQid = (int) ($input['repair_item_qid'] ?? 0);
        $repairId = trim((string) ($input['repair_id'] ?? ''));

        if (bccomp($inspected, '0', self::SCALE) <= 0) {
            throw new QualityException('Pregledana količina mora biti veća od nule.');
        }
        if (bccomp(bcadd(bcadd($accepted, $repair, self::SCALE), $scrap, self::SCALE), $inspected, self::SCALE) !== 0) {
            throw new QualityException(
                'Zbir Zadovoljava, Dorada i Škart (' . self::display(bcadd(bcadd($accepted, $repair, self::SCALE), $scrap, self::SCALE))
                . ') mora biti jednak pregledanoj količini (' . self::display($inspected) . ').',
                422,
                'sum_mismatch'
            );
        }
        // Razlog postoji samo uz količinu veću od nule.
        $hasRepair = bccomp($repair, '0', self::SCALE) > 0;
        $hasScrap = bccomp($scrap, '0', self::SCALE) > 0;
        $repairReason = $hasRepair ? $repairReason : '';
        $scrapReason = $hasScrap ? $scrapReason : '';
        if ($hasRepair && mb_strlen($repairReason) < 3) {
            throw new QualityException('Upišite razlog dorade.', 422, 'repair_reason_missing');
        }
        if ($hasScrap && mb_strlen($scrapReason) < 3) {
            throw new QualityException('Upišite razlog škarta.', 422, 'scrap_reason_missing');
        }
        if (mb_strlen($repairReason) > 500 || mb_strlen($scrapReason) > 500) {
            throw new QualityException('Razlog može imati najviše 500 znakova.');
        }
        $reason = self::combinedReason($repairReason, $scrapReason);

        $fingerprint = hash('sha256', json_encode([$key, $inspected, $accepted, $repair, $scrap, $repairReason, $scrapReason, $repairItemQid, $repairId]));

        return $this->store->update(function (array &$data) use ($actor, $workOrder, $key, $userId, $requestId, $fingerprint, $inspected, $accepted, $repair, $scrap, $reason, $repairReason, $scrapReason, $repairItemQid, $repairId, $closeCheckpoint) {
            $requestKey = $userId . ':' . $requestId;
            if (isset($data['requests'][$requestKey])) {
                $previous = $data['requests'][$requestKey];
                if (($previous['fingerprint'] ?? '') !== $fingerprint) {
                    throw new QualityException('Isti zahtjev je već poslan s drugim količinama.', 409, 'request_conflict');
                }

                return ['replayed' => true] + (array) $previous['response'];
            }
            if ((bool) ($workOrder['closed'] ?? false)) {
                throw new QualityException('Radni nalog je zaključen. Novi nalaz kontrole nije moguć.', 409, 'work_order_closed');
            }

            $plan = $this->safeQuantity($workOrder['plan_quantity'] ?? null);
            if (bccomp($plan, '0', self::SCALE) <= 0) {
                throw new QualityException('Radni nalog nema planiranu količinu.');
            }
            $before = $this->summarize($data, $key, $plan);
            $now = Carbon::now();

            $source = null;
            if ($repairId !== '') {
                $index = $this->repairIndex($data, $key, $repairId);
                $source = $data['repairs'][$index];
                if ($source['resolved_at'] !== null) {
                    throw new QualityException('Ova dorada je već ponovo pregledana.', 409, 'repair_resolved');
                }
                if ($source['work_done_at'] === null) {
                    throw new QualityException('Dorada još nije završena. Operater je vraća na kontrolu dugmetom Kraj dorade.', 409, 'repair_not_ready');
                }
                if (bccomp($inspected, $source['quantity'], self::SCALE) !== 0) {
                    throw new QualityException('Ponovna kontrola pregleda svih ' . self::display($source['quantity']) . ' dorađenih komada.', 422, 'repair_quantity');
                }
            } else {
                if (bccomp($before['remaining'], '0', self::SCALE) <= 0) {
                    throw new QualityException('Cijela količina RN-a je već pregledana. Dorađene komade pregledajte kroz ponovnu kontrolu dorade.', 409, 'nothing_to_inspect');
                }
                if (bccomp($inspected, $before['remaining'], self::SCALE) > 0) {
                    throw new QualityException('Pregledana količina je veća od preostale (' . self::display($before['remaining']) . ').', 422, 'over_remaining');
                }
            }

            $repairOperation = null;
            if (bccomp($repair, '0', self::SCALE) > 0) {
                if ($repairItemQid < 1 && $source !== null) {
                    $repairItemQid = (int) $source['item_qid'];
                }
                foreach ((array) ($workOrder['operations'] ?? []) as $operation) {
                    if ((int) ($operation['item_qid'] ?? 0) === $repairItemQid && !($operation['checkpoint'] ?? false)) {
                        $repairOperation = $operation;
                        break;
                    }
                }
                if ($repairOperation === null) {
                    throw new QualityException('Odaberite operaciju koju treba ponoviti za doradu.', 422, 'repair_operation_missing');
                }
            }

            $finding = [
                'id' => (string) Str::uuid(),
                'revision' => count(array_filter($data['findings'], fn (array $row) => $row['work_order_key'] === $key)) + 1,
                'work_order_key' => $key,
                'work_order_id' => (string) ($workOrder['work_order_id'] ?? $key),
                'work_order_number' => (string) ($workOrder['work_order_number'] ?? $key),
                'kind' => $source !== null ? 'reinspection' : 'inspection',
                'repair_id' => $source['id'] ?? null,
                'checkpoint_item_qid' => isset($workOrder['checkpoint']['item_qid']) ? (int) $workOrder['checkpoint']['item_qid'] : null,
                'inspected' => $inspected,
                'accepted' => $accepted,
                'repair' => $repair,
                'scrap' => $scrap,
                'reason' => $reason !== '' ? $reason : null,
                'repair_reason' => $repairReason !== '' ? $repairReason : null,
                'scrap_reason' => $scrapReason !== '' ? $scrapReason : null,
                'opened_repair_id' => null,
                'user_id' => $userId,
                'user_name' => (string) ($actor['user_name'] ?? ''),
                'at' => $now->toIso8601String(),
                'request_id' => $requestId,
            ];

            if ($repairOperation !== null) {
                $newRepair = [
                    'id' => (string) Str::uuid(),
                    'finding_id' => $finding['id'],
                    'work_order_key' => $key,
                    'work_order_id' => $finding['work_order_id'],
                    'work_order_number' => $finding['work_order_number'],
                    'item_qid' => (int) $repairOperation['item_qid'],
                    'position' => (string) ($repairOperation['position'] ?? ''),
                    'operation_code' => (string) ($repairOperation['code'] ?? ''),
                    'operation_name' => (string) ($repairOperation['name'] ?? ''),
                    'quantity' => $repair,
                    'reason' => $repairReason,
                    'opened_at' => $now->toIso8601String(),
                    'opened_by' => (string) ($actor['user_name'] ?? ''),
                    'parent_repair_id' => $source['id'] ?? null,
                    'work_done_at' => null,
                    'work_done_by' => null,
                    'resolved_at' => null,
                    'resolved_finding_id' => null,
                ];
                $data['repairs'][] = $newRepair;
                $finding['opened_repair_id'] = $newRepair['id'];
            }
            if ($source !== null) {
                $data['repairs'][$index]['resolved_at'] = $now->toIso8601String();
                $data['repairs'][$index]['resolved_finding_id'] = $finding['id'];
            }
            $data['findings'][] = $finding;

            $summary = $this->summarize($data, $key, $plan);
            $this->events?->findingRecorded($workOrder, $finding, $summary, $actor);

            $closed = false;
            $checkpoint = $workOrder['checkpoint'] ?? null;
            if (is_array($checkpoint) && !($checkpoint['finished'] ?? false)
                && bccomp($summary['remaining'], '0', self::SCALE) <= 0
                && bccomp($summary['in_repair'], '0', self::SCALE) <= 0) {
                // Pantheon upis je unutar locka: ako ne uspije, poništava se i nalaz.
                if ($closeCheckpoint !== null) {
                    $closeCheckpoint($checkpoint);
                }
                $closed = true;
            }

            $message = 'Nalaz kontrole je sačuvan.';
            if ($finding['opened_repair_id'] !== null) {
                $message .= ' Otvorena je dorada na ' . $repairOperation['code'] . ' za ' . self::display($repair) . ' kom.';
            }
            if ($closed) {
                $message .= ' Kontrola je zatvorena jer je pregledana cijela količina.';
            }
            $response = ['message' => $message, 'finding' => $finding, 'summary' => $summary, 'closed_checkpoint' => $closed];
            $data['requests'][$requestKey] = ['fingerprint' => $fingerprint, 'at' => $now->toIso8601String(), 'response' => $response];

            return ['replayed' => false] + $response;
        });
    }

    /** Pregled za RN: zbirovi, nalazi i dorade. */
    public function workOrderView(string $workOrderKey, mixed $planQuantity): array
    {
        $key = trim($workOrderKey);
        $data = $this->store->read();
        $plan = $this->safeQuantity($planQuantity);
        $findings = array_values(array_filter($data['findings'], fn (array $row) => $row['work_order_key'] === $key));
        usort($findings, fn (array $a, array $b) => strcmp($b['at'], $a['at']));
        $repairs = array_map(fn (array $row) => $row + ['status' => $this->repairStatus($row)], array_values(array_filter(
            $data['repairs'],
            fn (array $row) => $row['work_order_key'] === $key
        )));
        usort($repairs, fn (array $a, array $b) => strcmp($b['opened_at'], $a['opened_at']));

        return [
            'summary' => $this->summarize($data, $key, $plan),
            'findings' => $findings,
            'repairs' => $repairs,
        ];
    }

    /** Dorade RN-a na kojima operater još radi (nisu vraćene na kontrolu). */
    public function openRepairs(string $workOrderKey): array
    {
        $key = trim($workOrderKey);

        return array_values(array_filter(
            $this->store->read()['repairs'],
            fn (array $row) => $row['work_order_key'] === $key && $row['resolved_at'] === null && $row['work_done_at'] === null
        ));
    }

    /** Dorada na kojoj operater smije raditi: postoji, pripada RN-u i još nije vraćena na kontrolu. */
    public function repairForWork(string $workOrderKey, string $repairId): array
    {
        $data = $this->store->read();
        $repair = $data['repairs'][$this->repairIndex($data, trim($workOrderKey), $repairId)];
        if ($repair['resolved_at'] !== null || $repair['work_done_at'] !== null) {
            throw new QualityException('Dorada je već vraćena na kontrolu.', 409, 'repair_done');
        }

        return $repair;
    }

    /** Kraj dorade: komadi se vraćaju na kontrolu. Poziva se iz Kraj dorade operatera. */
    public function completeRepairWork(string $workOrderKey, string $repairId, array $actor): array
    {
        return $this->store->update(function (array &$data) use ($workOrderKey, $repairId, $actor) {
            $index = $this->repairIndex($data, trim($workOrderKey), $repairId);
            $repair = &$data['repairs'][$index];
            if ($repair['resolved_at'] !== null || $repair['work_done_at'] !== null) {
                throw new QualityException('Dorada je već vraćena na kontrolu.', 409, 'repair_done');
            }
            $repair['work_done_at'] = Carbon::now()->toIso8601String();
            $repair['work_done_by'] = (string) ($actor['user_name'] ?? '');

            return $repair + ['status' => $this->repairStatus($repair)];
        });
    }

    /** Razlozi zbog kojih se RN ne smije zaključiti: dorada koja nije riješena. */
    public function closingBlockers(string $workOrderKey): array
    {
        $key = trim($workOrderKey);
        $blockers = [];
        foreach ($this->store->read()['repairs'] as $repair) {
            if ($repair['work_order_key'] !== $key || $repair['resolved_at'] !== null) {
                continue;
            }
            $blockers[] = 'Dorada ' . self::display($repair['quantity']) . ' kom na ' . $repair['operation_code']
                . ' (poz. ' . $repair['position'] . ') ' . ($repair['work_done_at'] === null ? 'nije završena.' : 'čeka ponovnu kontrolu.');
        }

        return $blockers;
    }

    /**
     * Nalaz kontrole za zaključivanje RN-a. Null znači da RN nema nijedan
     * nalaz, pa zaključivanje ostaje na ručno unesenim prijemima.
     * Inače: odobreno ide u 6100 (vp), škart u 7100 (scrap), a nepregledani
     * komadi i neriješena dorada blokiraju zaključivanje.
     */
    public function closingQuantities(string $workOrderKey, mixed $planQuantity): ?array
    {
        $key = trim($workOrderKey);
        $data = $this->store->read();
        $hasFindings = false;
        foreach ($data['findings'] as $finding) {
            if ($finding['work_order_key'] === $key) {
                $hasFindings = true;
                break;
            }
        }
        if (!$hasFindings) {
            return null;
        }

        $summary = $this->summarize($data, $key, $this->safeQuantity($planQuantity));
        $blocking = [];
        if (bccomp($summary['remaining'], '0', self::SCALE) > 0) {
            $blocking[] = 'Kontrola nije pregledala ' . self::display($summary['remaining']) . ' kom (pregledano '
                . self::display($summary['inspected']) . ' od ' . self::display($summary['plan']) . ').';
        }
        $blocking = array_merge($blocking, $this->closingBlockers($key));

        $receipts = [];
        if (bccomp($summary['approved'], '0', self::SCALE) > 0) {
            $receipts[] = ['target' => 'vp', 'quantity' => $summary['approved']];
        }
        if (bccomp($summary['scrap'], '0', self::SCALE) > 0) {
            $receipts[] = ['target' => 'scrap', 'quantity' => $summary['scrap']];
        }

        return ['summary' => $summary, 'receipts' => $receipts, 'blocking' => $blocking];
    }

    public function summarize(array $data, string $key, string $plan): array
    {
        $inspected = bcadd('0', '0', self::SCALE);
        $accepted = bcadd('0', '0', self::SCALE);
        $scrap = bcadd('0', '0', self::SCALE);
        $revision = 0;
        $lastAt = null;
        foreach ($data['findings'] as $finding) {
            if ($finding['work_order_key'] !== $key) {
                continue;
            }
            $revision++;
            if ($finding['kind'] === 'inspection') {
                $inspected = bcadd($inspected, $finding['inspected'], self::SCALE);
            }
            $accepted = bcadd($accepted, $finding['accepted'], self::SCALE);
            $scrap = bcadd($scrap, $finding['scrap'], self::SCALE);
            $lastAt = max((string) $lastAt, $finding['at']);
        }
        $inRepair = bcadd('0', '0', self::SCALE);
        $awaiting = bcadd('0', '0', self::SCALE);
        foreach ($data['repairs'] as $repair) {
            if ($repair['work_order_key'] !== $key || $repair['resolved_at'] !== null) {
                continue;
            }
            $inRepair = bcadd($inRepair, $repair['quantity'], self::SCALE);
            if ($repair['work_done_at'] !== null) {
                $awaiting = bcadd($awaiting, $repair['quantity'], self::SCALE);
            }
        }
        $remaining = bcsub($plan, $inspected, self::SCALE);
        if (bccomp($remaining, '0', self::SCALE) < 0) {
            $remaining = '0';
        }

        return [
            'plan' => bcadd($plan, '0', self::SCALE),
            'inspected' => $inspected,
            'remaining' => bcadd($remaining, '0', self::SCALE),
            'approved' => $accepted,
            'scrap' => $scrap,
            'in_repair' => $inRepair,
            'awaiting_reinspection' => $awaiting,
            'revision' => $revision,
            'last_at' => $lastAt,
        ];
    }

    public function repairStatus(array $repair): string
    {
        if ($repair['resolved_at'] !== null) {
            return 'resolved';
        }

        return $repair['work_done_at'] !== null ? 'awaiting_inspection' : 'open';
    }

    /** Zbirni tekst za stare prikaze: jedan razlog ili "Dorada: …; Škart: …". */
    private static function combinedReason(string $repairReason, string $scrapReason): string
    {
        if ($repairReason === '' || $scrapReason === '' || $repairReason === $scrapReason) {
            return $repairReason !== '' ? $repairReason : $scrapReason;
        }

        return 'Dorada: ' . $repairReason . '; Škart: ' . $scrapReason;
    }

    /** "95.000000" → "95", "2.500000" → "2,5" */
    public static function display(string $value): string
    {
        $value = rtrim(rtrim(bcadd($value, '0', self::SCALE), '0'), '.');

        return str_replace('.', ',', $value === '' || $value === '-0' ? '0' : $value);
    }

    private function repairIndex(array $data, string $key, string $repairId): int
    {
        foreach ($data['repairs'] as $index => $repair) {
            if ($repair['id'] === $repairId && $repair['work_order_key'] === $key) {
                return $index;
            }
        }

        throw new QualityException('Dorada nije pronađena na ovom radnom nalogu.', 404, 'repair_missing');
    }

    private function quantity(mixed $value, string $label, bool $allowZero = false): string
    {
        $text = str_replace(',', '.', trim((string) ($value ?? '')));
        if ($text === '' && $allowZero) {
            $text = '0';
        }
        if (!preg_match('/^\d{1,9}(\.\d{1,6})?$/', $text)) {
            throw new QualityException($label . ': unesite broj veći ili jednak nuli.');
        }

        return bcadd($text, '0', self::SCALE);
    }

    private function safeQuantity(mixed $value): string
    {
        $text = str_replace(',', '.', trim((string) ($value ?? '0')));
        if (!is_numeric($text) || (float) $text <= 0) {
            return '0';
        }

        return bcadd(number_format((float) $text, self::SCALE, '.', ''), '0', self::SCALE);
    }
}
