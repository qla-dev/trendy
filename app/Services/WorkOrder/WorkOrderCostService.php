<?php

namespace App\Services\WorkOrder;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class WorkOrderCostService
{
    public function __construct(private WorkOrderScrapStore $store, private WorkOrderCostCalculator $calculator) {}

    public function show(string $locator): array
    {
        $order = $this->workOrder($locator);
        $key = trim($order['acKey']);
        $view = $this->projection($order, $this->store->read($key));
        return $view + ['work_order_key' => $key, 'estimates' => $this->estimates($order, $view['documents'])];
    }

    private function estimates(array $order, array $documents): array
    {
        $types = array_column($documents, 'type');
        $plannedQuantity = WorkOrderClosingCalculator::decimal($order['anPlanQty'] ?? null);
        if (bccomp($plannedQuantity, '0', 6) <= 0 || (in_array('6400', $types, true) && in_array('6600', $types, true))) {
            return [];
        }

        $key = trim($order['acKey']);
        $db = $this->connection();
        $calculator = new WorkOrderClosingCalculator();
        $estimates = [];
        if (!in_array('6400', $types, true)) {
            $warehouse = trim((string) config('work_order_closing.raw_material_warehouse', 'Skladište sirovina'));
            $materials = $db->table('dbo.tHF_WOExItem as i')
                ->leftJoin('dbo.tHE_SetItem as item', 'item.acIdent', '=', 'i.acIdent')
                ->leftJoin('dbo.tHE_Stock as stock', function ($join) use ($warehouse) {
                    $join->on('stock.acIdent', '=', 'item.acIdent')->where('stock.acWarehouse', $warehouse);
                })
                ->where('i.acKey', $key)->where('i.acOperationType', 'M')->orderBy('i.anNo')
                ->get(['i.acIdent as code', 'item.acName as name', 'item.acUM as unit',
                    'i.anPlanQty as per_unit', 'stock.anLastPrice as rate'])->all();
            $estimates['material'] = $this->estimateLines($materials, $plannedQuantity, $calculator);
        }
        if (!in_array('6600', $types, true)) {
            $operations = array_filter($this->operations($key), fn ($op) => $op['billable']);
            $resources = $db->table('dbo.tHF_WOExItemResources')
                ->whereIn('anWOExItemQId', array_column($operations, 'item_qid'))
                ->groupBy('anWOExItemQId')->havingRaw('COUNT(*) = 1')
                ->selectRaw('anWOExItemQId, MAX(anPlanQty) AS minutes_per_piece')->pluck('minutes_per_piece', 'anWOExItemQId');
            $labor = array_map(fn ($op) => (object) [
                'code' => $op['code'], 'name' => $op['name'], 'unit' => 'min',
                'per_unit' => $resources[$op['item_qid']] ?? null, 'rate' => $op['rate'],
            ], $operations);
            $estimates['labor'] = $this->estimateLines($labor, $plannedQuantity, $calculator);
        }
        return $estimates;
    }

    private function estimateLines(array $items, string $plannedQuantity, WorkOrderClosingCalculator $calculator): array
    {
        $lines = [];
        foreach ($items as $item) {
            $perUnit = WorkOrderClosingCalculator::decimal($item->per_unit);
            $rate = $item->rate === null ? null : WorkOrderClosingCalculator::decimal($item->rate);
            $quantity = bccomp($perUnit, '0', 6) > 0 ? $calculator->multiply($perUnit, $plannedQuantity) : null;
            $value = $quantity !== null && $rate !== null && bccomp($rate, '0', 6) >= 0
                ? $calculator->multiply($quantity, $rate) : null;
            $lines[] = ['code' => trim($item->code), 'name' => trim($item->name ?? ''), 'unit' => trim($item->unit ?? ''),
                'quantity' => $quantity, 'rate' => $value === null ? null : $rate, 'value' => $value];
        }
        $values = array_column($lines, 'value');
        $complete = $values !== [] && !in_array(null, $values, true);
        return ['lines' => $lines, 'total' => $complete ? $calculator->add(...$values) : null];
    }

    /** Integration for tasks 01/02/05: total NET minutes, not minutes per piece.
     * The caller owns the canonical work/finding record and supplies its immutable reference.
     * This method is deliberately not exposed as an arbitrary HTTP repair-entry endpoint.
     */
    public function recordWork(string $locator, array $data, User $user): array
    {
        if (!$user->isAdmin() && !in_array($user->getRole(), [User::ROLE_PROIZVODNJA, User::ROLE_USER, User::ROLE_BRAVARIJA], true)) {
            throw new AuthorizationException();
        }
        return $this->mutate($locator, $data, $user, 'work', function (array &$state, array $order) use ($data, $user) {
            if ($this->hasFinalDocuments($order)) throw new RuntimeException('RN ima završne dokumente; novi rad se ne dodaje kroz obračun troška.');
            $reference = trim((string) ($data['source_reference'] ?? ''));
            if ($reference === '' || mb_strlen($reference) > 160) throw new InvalidArgumentException('Nedostaje referenca izvornog radnog intervala.');
            $kind = $data['kind'] ?? '';
            if (!in_array($kind, ['regular', 'repair'], true)) throw new InvalidArgumentException('Vrsta rada nije podržana.');
            if ($kind === 'repair' && trim((string) ($data['finding_id'] ?? '')) === '') throw new InvalidArgumentException('Dorada mora imati vezu na izvorni nalaz.');
            foreach ($state['cost_work'] ?? [] as $entry) {
                if ($entry['source_reference'] === $reference) throw new RuntimeException('Trošak ovog radnog intervala već je evidentiran.');
            }
            foreach ($state['replacements'] as $batch) {
                if (in_array($reference, array_column($batch['operations'], 'id'), true)) throw new RuntimeException('Referenca pripada zamjenskoj operaciji.');
            }
            $operation = $this->operation(trim($order['acKey']), (int) ($data['operation_qid'] ?? 0));
            if (!$operation['billable'] || $operation['rate'] === null) throw new RuntimeException('Operacija nema podržanu Pantheon cijenu obračuna.');
            $state['cost_work'][] = [
                'source_reference' => $reference, 'kind' => $kind, 'operation_qid' => $operation['item_qid'],
                'net_minutes' => $this->quantity($data['net_minutes'] ?? null, true),
                'processed_quantity' => $this->quantity($data['processed_quantity'] ?? null),
                'finding_id' => $data['finding_id'] ?? null, 'price_per_minute' => $operation['rate'],
                'audit' => $this->audit($user),
            ];
            return ['source_reference' => $reference];
        });
    }

    /** Admin attribution only: consumes an existing document line; never creates stock or cost. */
    public function allocate(string $locator, array $data, User $user): array
    {
        if (!$user->isAdmin()) throw new AuthorizationException();
        return $this->mutate($locator, $data, $user, 'allocate', function (array &$state, array $order) use ($data, $user) {
            $view = $this->projection($order, $state);
            $reference = (string) ($data['source_reference'] ?? '');
            $source = collect($view['additional_work'])->firstWhere('source_reference', $reference);
            if (!$source) throw new RuntimeException('Izvor dodatnog rada nije pronađen na ovom RN-u.');
            $id = (int) ($data['item_qid'] ?? 0);
            $line = collect(array_merge($view['material_lines'], $view['labor_lines']))->firstWhere('item_qid', $id);
            if (!$line) throw new RuntimeException('Stavka razduženja ili 6600 nije povezana s ovim RN-om.');
            $quantity = $this->quantity($data['quantity'] ?? null);
            if (bccomp(bcadd($line['allocated_quantity'], $quantity, 6), $line['quantity'], 6) > 0) {
                throw new RuntimeException('Raspodjela prelazi preostalu količinu stavke dokumenta.');
            }
            if ($line['type'] === '6600') {
                if (!in_array($source['operation_qid'], $line['operation_qids'], true)) throw new RuntimeException('6600 stavka pripada drugoj operaciji.');
                if ($source['minutes'] === null || bccomp(bcadd($source['allocated_minutes'], $quantity, 6), $source['minutes'], 6) > 0) {
                    throw new RuntimeException('Raspodjela prelazi evidentirane neto minute dodatnog rada.');
                }
            }
            $allocation = ['id' => (string) Str::uuid(), 'source_reference' => $reference,
                'item_qid' => $id, 'quantity' => $quantity, 'audit' => $this->audit($user)];
            $state['cost_allocations'][] = $allocation;
            // A new material attribution requires a fresh completeness declaration.
            if ($line['type'] === '6400') unset($state['cost_material_confirmations'][$reference]);
            return ['allocation_id' => $allocation['id']];
        });
    }

    public function confirmMaterial(string $locator, array $data, User $user): array
    {
        if (!$user->isAdmin()) throw new AuthorizationException();
        return $this->mutate($locator, $data, $user, 'confirm_material', function (array &$state, array $order) use ($data, $user) {
            $reference = (string) ($data['source_reference'] ?? '');
            $projection = $this->projection($order, $state);
            $source = collect($projection['additional_work'])->firstWhere('source_reference', $reference);
            if (!$source) throw new RuntimeException('Izvor dodatnog rada nije pronađen.');
            if ($source['kind'] === 'replacement' && !$source['completed']) throw new RuntimeException('Prvo završite zamjensku operaciju.');
            $reason = trim((string) ($data['reason'] ?? ''));
            if ($reason === '' || mb_strlen($reason) > 1000) throw new InvalidArgumentException('Navedite napomenu o raspodijeljenom materijalu ili razlog zašto ga nema.');
            $state['cost_material_confirmations'][$reference] = $this->audit($user)
                + ['reason' => $reason, 'document_signature' => $projection['material_signature']];
            return ['source_reference' => $reference];
        });
    }

    public function recordReplacementTime(string $locator, array $data, User $user): array
    {
        if (!$user->isAdmin()) throw new AuthorizationException();
        return $this->mutate($locator, $data, $user, 'replacement_time', function (array &$state, array $order) use ($data, $user) {
            foreach ($state['replacements'] as &$batch) {
                foreach ($batch['operations'] as &$operation) {
                    if ($operation['id'] !== ($data['source_reference'] ?? '')) continue;
                    if (!$operation['completed']) throw new RuntimeException('Operacija još nije završena. Minute unesite pri završetku operacije.');
                    if (isset($operation['completed']['net_minutes'])) throw new RuntimeException('Vrijeme je već evidentirano; postojeći zapis se ne zamjenjuje.');
                    $catalog = $this->operation(trim($order['acKey']), (int) $operation['item_qid']);
                    if ($catalog['rate'] === null) throw new RuntimeException('Pantheon cijena nije dostupna.');
                    $operation['completed']['net_minutes'] = $this->quantity($data['net_minutes'] ?? null, true);
                    $operation['completed']['price_per_minute'] = $catalog['billable'] ? $catalog['rate'] : '0.000000';
                    $operation['completed']['cost_recorded'] = $this->audit($user);
                    return ['source_reference' => $operation['id']];
                }
                unset($operation);
            }
            unset($batch);
            throw new RuntimeException('Izvorna zamjenska operacija nije pronađena.');
        });
    }

    protected function connection(): ConnectionInterface
    {
        return DB::connection(config('services.work_order.target_connection', 'work_order_target'));
    }

    protected function workOrder(string $locator, bool $lock = false): array
    {
        $key = preg_replace('/\D+/', '', $locator);
        if (strlen($key) !== 13) throw new InvalidArgumentException('Ključ radnog naloga nije ispravan.');
        $hint = $lock ? ' WITH (UPDLOCK, HOLDLOCK)' : '';
        $row = $this->connection()->selectOne("SELECT TOP 1 * FROM dbo.tHF_WOEx$hint WHERE acKey=? OR REPLACE(REPLACE(acKeyView,'-',''),' ','')=?", [$key, $key]);
        if (!$row) throw new RuntimeException('Radni nalog nije pronađen.');
        return (array) $row;
    }

    protected function operations(string $key): array
    {
        $intervals = $this->connection()->table('dbo.tHF_WOExItemWork as w')
            ->join('dbo.tHF_WOExItem as wi', 'wi.anQId', '=', 'w.anWOExItemQId')
            ->where('wi.acKey', $key)
            ->whereRaw("ISNULL(w.anMoveItemQId, 0) = 0 AND NULLIF(LTRIM(RTRIM(w.acLnkKey)), '') IS NULL")
            ->whereRaw('w.adEndTime > w.adBeginTime AND w.anHoldUp >= 0')
            ->whereRaw('DATEDIFF_BIG(second, w.adBeginTime, w.adEndTime) < 86400')
            ->whereRaw('DATEDIFF_BIG(second, w.adBeginTime, w.adEndTime) >= w.anHoldUp * 60')
            ->groupBy('w.anWOExItemQId')
            ->selectRaw('w.anWOExItemQId, SUM(CAST(DATEDIFF_BIG(second, w.adBeginTime, w.adEndTime) / 60.0 - w.anHoldUp AS decimal(20,6))) AS net_minutes');

        return $this->connection()->table('dbo.tHF_WOExItem as i')
            ->leftJoin('dbo.tHE_SetItem as s', 's.acIdent', '=', 'i.acIdent')
            ->leftJoinSub($intervals, 'work', 'work.anWOExItemQId', '=', 'i.anQId')
            ->where('i.acKey', $key)->where(fn ($q) => $q->whereIn('i.acOperationType', ['D', 'O'])->orWhere('s.acSetOfItem', 'OPR'))
            ->orderBy('i.anNo')->get(['i.anQId', 'i.anNo', 'i.acIdent', 'i.acDescr', 's.anPrStPrice', 'work.net_minutes'])
            ->map(function ($row) {
                $code = strtoupper(trim($row->acIdent));
                $billable = !in_array($code, ['OP50', 'OP60'], true)
                    && !str_contains(mb_strtolower($row->acDescr ?? ''), 'bravar') && !str_contains(mb_strtolower($row->acDescr ?? ''), 'kontrol');
                $rate = $row->anPrStPrice === null ? null : bcadd(WorkOrderClosingCalculator::decimal($row->anPrStPrice), '0', 6);
                if ($rate !== null && bccomp($rate, '0', 6) < 0) $rate = null;
                return ['item_qid' => (int) $row->anQId, 'position' => (int) $row->anNo,
                    'code' => $code, 'name' => trim($row->acDescr ?? ''), 'billable' => $billable,
                    'rate' => $rate, 'native_minutes' => $row->net_minutes];
            })->all();
    }

    protected function documents(string $key, array $operations): array
    {
        $db = $this->connection();
        $headers = $db->table('dbo.tHE_Move as m')->whereIn('m.acDocType', ['6400', '6600', '7100'])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('dbo.tHF_LinkMoveWOEx as l')->whereColumn('l.acKey', 'm.acKey')->where('l.acLnkKey', $key))
            ->orderBy('m.adDate')->orderBy('m.acKey')->get(['m.acKey', 'm.acKeyView', 'm.acDocType', 'm.acCurrency', 'm.anValue']);
        if ($headers->isEmpty()) return [];
        $items = $db->table('dbo.tHE_MoveItem')->whereIn('acKey', $headers->pluck('acKey'))
            ->get(['anQId', 'acKey', 'anNo', 'acIdent', 'acName', 'acUM', 'anQty', 'anStockPrice', 'anPVValue']);
        $links = $db->table('dbo.tHF_LinkMoveItemWOExItem')->whereIn('anMoveItemQId', $items->pluck('anQId'))
            ->whereIn('anWOExItemQid', array_column($operations, 'item_qid'))->get(['anMoveItemQId', 'anWOExItemQid'])->groupBy('anMoveItemQId');
        return $headers->map(function ($header) use ($items, $links, $operations) {
            return ['key' => trim($header->acKey), 'number' => trim($header->acKeyView ?: $header->acKey),
                'type' => trim($header->acDocType), 'currency' => trim($header->acCurrency), 'value' => WorkOrderClosingCalculator::decimal($header->anValue),
                'items' => $items->where('acKey', $header->acKey)->map(function ($item) use ($links, $operations) {
                    $ids = isset($links[$item->anQId]) ? $links[$item->anQId]->pluck('anWOExItemQid')->map(fn ($id) => (int) $id)->unique()->values()->all() : [];
                    // Old manual 6600 rows can be identified by code only if exactly one RN operation has it.
                    if (!$ids) {
                        $matching = array_values(array_filter($operations, fn ($op) => $op['code'] === strtoupper(trim($item->acIdent))));
                        if (count($matching) === 1) $ids = [$matching[0]['item_qid']];
                    }
                    return ['item_qid' => (int) $item->anQId, 'position' => (int) $item->anNo, 'code' => trim($item->acIdent),
                        'name' => trim($item->acName), 'unit' => trim($item->acUM), 'quantity' => WorkOrderClosingCalculator::decimal($item->anQty),
                        'unit_price' => WorkOrderClosingCalculator::decimal($item->anStockPrice), 'value' => WorkOrderClosingCalculator::decimal($item->anPVValue),
                        'operation_qids' => $ids];
                })->values()->all()];
        })->all();
    }

    private function projection(array $order, array $state): array
    {
        $operations = $this->operations(trim($order['acKey']));
        $result = $this->calculator->calculate($order, $operations, $this->documents(trim($order['acKey']), $operations), $state);
        foreach ($result['additional_work'] as &$source) {
            $source['material_confirmed'] = ($state['cost_material_confirmations'][$source['source_reference']]['document_signature'] ?? null) === $result['material_signature'];
            $source['material_confirmation'] = $state['cost_material_confirmations'][$source['source_reference']] ?? null;
        }
        unset($source);
        return $result;
    }

    private function operation(string $key, int $id): array
    {
        $operation = collect($this->operations($key))->firstWhere('item_qid', $id);
        if (!$operation) throw new RuntimeException('Operacija nije pronađena na RN-u.');
        return $operation;
    }

    protected function hasFinalDocuments(array $order): bool
    {
        return trim($order['acStatusMF'] ?? '') === 'Z' || $this->connection()->table('dbo.tHF_LinkMoveWOEx as l')
            ->join('dbo.tHE_Move as m', 'm.acKey', '=', 'l.acKey')->where('l.acLnkKey', trim($order['acKey']))
            ->whereIn('m.acDocType', ['6100', '6600', '7100', '7300'])->exists();
    }

    private function mutate(string $locator, array $data, User $user, string $action, callable $callback): array
    {
        $request = (string) ($data['request_id'] ?? '');
        if (!Str::isUuid($request)) throw new InvalidArgumentException('Identitet zahtjeva mora biti UUID.');
        ksort($data);
        $fingerprint = hash('sha256', json_encode([$action, (int) $user->id, $data], JSON_THROW_ON_ERROR));
        return $this->connection()->transaction(function () use ($locator, $request, $fingerprint, $callback) {
            $order = $this->workOrder($locator, true);
            return $this->store->update(trim($order['acKey']), function (array &$state) use ($request, $fingerprint, $callback, $order) {
                if (isset($state['cost_requests'][$request])) {
                    $previous = $state['cost_requests'][$request];
                    if (!hash_equals($previous['fingerprint'], $fingerprint)) throw new RuntimeException('Zahtjev je već upotrijebljen s drugim sadržajem.');
                    return $previous['result'];
                }
                $result = $callback($state, $order);
                $state['cost_requests'][$request] = compact('fingerprint', 'result');
                return $result;
            });
        });
    }

    private function audit(User $user): array { return ['by' => (int) $user->id, 'name' => $user->name, 'at' => now()->toIso8601String()]; }
    private function quantity(mixed $value, bool $zero = false): string
    {
        $raw = str_replace(',', '.', trim((string) $value));
        if (!preg_match('/^\d{1,10}(?:\.\d{1,6})?$/', $raw) || bccomp($raw, '0', 6) < ($zero ? 0 : 1)) {
            throw new InvalidArgumentException('Unesite ' . ($zero ? 'nenegativnu' : 'pozitivnu') . ' količinu s najviše šest decimala.');
        }
        return bcadd($raw, '0', 6);
    }
}
