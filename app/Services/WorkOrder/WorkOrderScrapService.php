<?php

namespace App\Services\WorkOrder;

use App\Models\User;
use App\Services\Procurement\ProcurementAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class WorkOrderScrapService
{
    public function __construct(private WorkOrderScrapStore $store) {}

    public function permissions(User $user): array
    {
        return [
            'report' => $user->isAdmin() || $user->hasRole(User::ROLE_KONTROLA),
            'receive' => app(ProcurementAccess::class)->can($user, 'receive'),
            'replace' => $user->isAdmin(),
            'complete' => $user->isAdmin() || in_array($user->getRole(), [User::ROLE_PROIZVODNJA, User::ROLE_USER, User::ROLE_BRAVARIJA], true),
            'inspect' => $user->isAdmin() || $user->hasRole(User::ROLE_KONTROLA),
            'sync_plan' => $user->isAdmin(),
        ];
    }

    public function show(string $locator): array
    {
        $workOrder = $this->workOrder($locator, false);
        $key = trim($workOrder['acKey']);
        $state = $this->store->read($key);
        return $this->view($state) + $this->productionQuantities($workOrder, $state) + [
            'work_order_key' => $key,
            'plan_quantity' => $this->quantity($workOrder['anPlanQty'], false),
            'closed' => $this->closed($workOrder),
            'operations' => $this->operations($key),
            'reasons' => $this->scrapReasons(),
            'documents' => $this->connection()->table('dbo.tHE_Move as m')
                ->join('dbo.tHF_LinkMoveWOEx as l', 'l.acKey', '=', 'm.acKey')
                ->where('l.acLnkKey', $key)->whereIn('m.acDocType', ['6100', '7100'])
                ->get(['m.acKey', 'm.acKeyView', 'm.acDocType'])->all(),
        ];
    }

    /** Shared entry point for production-quality task 04 and replacement work task 01. */
    public function act(string $locator, string $action, array $data, User $user): array
    {
        if (!($this->permissions($user)[$action] ?? false)) throw new AuthorizationException();
        $autoReplace = false;
        if ($action === 'report') {
            $flag = $data['auto_replace'] ?? false;
            if (!in_array($flag, [false, true, 0, 1, '0', '1'], true)) throw new InvalidArgumentException('Opcija automatske zamjene nije ispravna.');
            $autoReplace = in_array($flag, [true, 1, '1'], true);
            if ($autoReplace && !$user->isAdmin()) throw new AuthorizationException();
        }
        $request = (string) ($data['request_id'] ?? '');
        if (!Str::isUuid($request)) throw new InvalidArgumentException('Identitet zahtjeva mora biti UUID.');
        // Bind retries to both the actor and the complete payload. No silent reuse.
        $fingerprintData = $data;
        ksort($fingerprintData);
        $fingerprint = hash('sha256', json_encode([$action, (int) $user->id, $fingerprintData], JSON_THROW_ON_ERROR));
        return $this->connection()->transaction(function () use ($locator, $action, $data, $user, $request, $fingerprint, $autoReplace) {
            $workOrder = $this->workOrder($locator, true);
            $key = trim($workOrder['acKey']);
            return $this->store->update($key, function (array &$state) use ($workOrder, $key, $action, $data, $user, $request, $fingerprint, $autoReplace) {
                if (isset($state['requests'][$request])) {
                    $previous = $state['requests'][$request];
                    if (!hash_equals($previous['fingerprint'], $fingerprint)) throw new RuntimeException('Zahtjev je već upotrijebljen s drugim sadržajem.');
                    // Repair the absolute planned allowance after an ambiguous
                    // SQL commit. Never add the same replacement twice.
                    if (!$this->closed($workOrder)) $this->syncProductionPlan($workOrder, $state, (int) $user->id);
                    return $previous['result'];
                }
                if ($this->closed($workOrder)) throw new RuntimeException('RN ima završne dokumente ili je zaključen. Korekciju uraditi odobrenim Pantheon postupkom.');
                $audit = ['by' => (int) $user->id, 'name' => (string) $user->name, 'at' => now()->toIso8601String()];
                $id = (string) Str::uuid();
                $autoReplacement = null;
                switch ($action) {
                    case 'sync_plan':
                        break;
                    case 'report':
                        $reference = trim((string) ($data['source_reference'] ?? $request));
                        if ($reference === '' || mb_strlen($reference) > 160) throw new InvalidArgumentException('Referenca nalaza nije ispravna.');
                        foreach ($state['scraps'] as $previous) {
                            if ($previous['replacement_id'] === null && $previous['source_reference'] === $reference) {
                                throw new RuntimeException('Škart za ovaj nalaz je već evidentiran.');
                            }
                        }
                        $quantity = $this->quantity($data['quantity'] ?? null);
                        $reasonEntry = null;
                        if (isset($data['reason_id']) && $data['reason_id'] !== '') {
                            $reasonId = filter_var($data['reason_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                            $reasonEntry = collect($this->scrapReasons())->firstWhere('id', $reasonId);
                            if ($reasonId === false || $reasonEntry === null) throw new RuntimeException('Odabrani razlog škarta više nije aktivan ili ne postoji. Osvježite razloge.');
                        }
                        $description = trim((string) ($data['reason'] ?? ''));
                        $reason = $this->reason($description !== '' ? $description : ($reasonEntry['name'] ?? ''));
                        $operation = isset($data['operation_qid']) && $data['operation_qid'] !== '' ? (int) $data['operation_qid'] : null;
                        $operationContext = $operation === null ? null : $this->selectedOperations($key, [$operation])[0];
                        $original = $this->view($state)['original_scrap_quantity'];
                        if (bccomp(bcadd($original, $quantity, 6), $this->quantity($workOrder['anPlanQty'], false), 6) > 0) {
                            throw new RuntimeException('Izvorni škart ne može biti veći od planirane količine RN-a.');
                        }
                        $state['scraps'][] = compact('id', 'quantity', 'reason') + [
                            'operation_qid' => $operation, 'source_reference' => $reference,
                            'replacement_id' => null, 'reported' => $audit, 'receipts' => [],
                            'reason_id' => $reasonEntry['id'] ?? null,
                            'reason_code' => $reasonEntry['code'] ?? null,
                            'reason_name' => $reasonEntry['name'] ?? null,
                            'cost_basis_quantity' => $this->quantity($workOrder['anPlanQty'], false),
                            'cost_operation_qids' => $operationContext === null ? null : array_map('intval', array_column(array_values(array_filter(
                                $this->operations($key), fn ($op) => $op['position'] <= $operationContext['position']
                            )), 'item_qid')),
                        ];
                        if ($autoReplace) {
                            // No explicit selection means all current RN operations.
                            // An explicit empty/invalid selection is rejected before
                            // the store writes either the finding or replacement.
                            $qids = $data['operation_qids'] ?? array_column($this->operations($key), 'item_qid');
                            $autoReplacement = $this->approveReplacement($state, $key, $quantity, $qids, $reason, $audit, $id);
                        }
                        break;
                    case 'receive':
                        $index = $this->index($state['scraps'], (string) ($data['scrap_id'] ?? ''));
                        $quantity = $this->quantity($data['quantity'] ?? null);
                        $scrap = $state['scraps'][$index];
                        $received = $this->sum(array_column($scrap['receipts'], 'quantity'));
                        if (bccomp(bcadd($received, $quantity, 6), $scrap['quantity'], 6) > 0) throw new RuntimeException('Prijem je veći od preostale količine škarta.');
                        $state['scraps'][$index]['receipts'][] = compact('id', 'quantity') + $audit;
                        break;
                    case 'replace':
                        $quantity = $this->quantity($data['quantity'] ?? null);
                        $id = $this->approveReplacement($state, $key, $quantity, $data['operation_qids'] ?? [], $this->reason($data['reason'] ?? ''), $audit);
                        break;
                    case 'complete':
                        $index = $this->index($state['replacements'], (string) ($data['replacement_id'] ?? ''));
                        $batch = &$state['replacements'][$index];
                        if ($batch['inspection'] !== null) throw new RuntimeException('Zamjena je već pregledana.');
                        $position = $this->index($batch['operations'], (string) ($data['operation_id'] ?? ''));
                        if ($batch['operations'][$position]['completed'] !== null) throw new RuntimeException('Ponovljena operacija je već završena.');
                        $completion = $audit;
                        if (isset($data['net_minutes']) && $data['net_minutes'] !== '') {
                            $completion['net_minutes'] = $this->quantity($data['net_minutes'], false);
                            $completion['price_per_minute'] = $this->operationCostRate($key, (int) $batch['operations'][$position]['item_qid']);
                        }
                        $batch['operations'][$position]['completed'] = $completion;
                        unset($batch);
                        break;
                    case 'inspect':
                        $index = $this->index($state['replacements'], (string) ($data['replacement_id'] ?? ''));
                        $batch = &$state['replacements'][$index];
                        if ($batch['inspection'] !== null) throw new RuntimeException('Zamjena je već pregledana.');
                        foreach ($batch['operations'] as $operation) {
                            if ($operation['completed'] === null) throw new RuntimeException('Prvo završiti sve odabrane operacije zamjene.');
                        }
                        $accepted = $this->quantity($data['accepted_quantity'] ?? null, false);
                        $scrapQuantity = bcsub($batch['quantity'], $accepted, 6);
                        if (bccomp($scrapQuantity, '0', 6) < 0) throw new RuntimeException('Odobrena količina je veća od količine zamjene.');
                        $reason = bccomp($scrapQuantity, '0', 6) > 0 ? $this->reason($data['reason'] ?? '') : trim((string) ($data['reason'] ?? ''));
                        $batch['inspection'] = compact('accepted', 'reason') + $audit;
                        if (bccomp($scrapQuantity, '0', 6) > 0) {
                            $operation = isset($data['operation_qid']) && $data['operation_qid'] !== '' ? (int) $data['operation_qid'] : null;
                            if ($operation !== null && !in_array($operation, array_column($batch['operations'], 'item_qid'), true)) {
                                throw new RuntimeException('Operacija škarta nije dio zamjenske izrade.');
                            }
                            $state['scraps'][] = ['id' => $id, 'quantity' => $scrapQuantity, 'reason' => $reason,
                                'operation_qid' => $operation, 'source_reference' => $request, 'replacement_id' => $batch['id'],
                                'reported' => $audit, 'receipts' => []];
                        }
                        unset($batch);
                        break;
                }
                $result = ['event_id' => $id, 'request_id' => $request];
                $this->syncProductionPlan($workOrder, $state, (int) $user->id);
                if ($autoReplacement !== null) $result['replacement_id'] = $autoReplacement;
                $state['requests'][$request] = compact('fingerprint', 'result');
                return $result;
            });
        });
    }

    /** Called with the RN SQL lock held; mutations use the same lock order. */
    public function closingReceipts(string $key, string $plan, ?array $submitted): ?array
    {
        $view = $this->view($this->store->read($key));
        if ($view['scraps'] === []) return $submitted; // Legacy RN compatibility.
        if (bccomp($view['unreceived_quantity'], '0', 6) > 0) throw new RuntimeException('Skladište još nije potvrdilo sav škart.');
        if (bccomp($view['missing_replacement_quantity'], '0', 6) > 0 || bccomp($view['pending_replacement_quantity'], '0', 6) > 0) {
            throw new RuntimeException('Nedostaju ispravni zamjenski komadi ili ponovna kontrola.');
        }
        // Existing modal data is deliberately not trusted as the ledger source.
        return [['target' => 'vp', 'quantity' => $plan], ['target' => 'scrap', 'quantity' => $view['received_quantity']]];
    }

    public function confirmedScrapQuantity(string $key): ?string
    {
        $view = $this->view($this->store->read($key));
        return $view['scraps'] === [] ? null : $view['received_quantity'];
    }

    /** Net target remains the deliverable quantity; Pantheon adds planned scrap
     * and waste to obtain the gross quantity required for production. Existing
     * allowances are retained and can cover approved replacements. */
    public function productionQuantities(array $workOrder, ?array $state = null): array
    {
        $state ??= $this->store->read(trim($workOrder['acKey']));
        $net = $this->quantity($workOrder['anPlanQty'] ?? 0, false);
        $nativeScrap = $this->quantity($workOrder['anPlanScrapQty'] ?? 0, false);
        $waste = $this->quantity($workOrder['anPlanWasteQty'] ?? 0, false);
        $replacement = $this->sum(array_column($state['replacements'], 'quantity'));
        $scrap = bccomp($replacement, $nativeScrap, 6) > 0 ? $replacement : $nativeScrap;
        return [
            'good_target_quantity' => $net, 'approved_replacement_quantity' => $replacement,
            'planned_scrap_quantity' => $scrap, 'planned_waste_quantity' => $waste,
            'gross_production_quantity' => bcadd(bcadd($net, $scrap, 6), $waste, 6),
            'plan_sync_required' => bccomp($scrap, $nativeScrap, 6) > 0,
        ];
    }

    /** Closing already holds the RN SQL lock. Includes older approved batches. */
    public function ensureProductionPlan(array $workOrder, int $userId): array
    {
        return $this->syncProductionPlan($workOrder, $this->store->read(trim($workOrder['acKey'])), $userId);
    }

    private function syncProductionPlan(array $workOrder, array $state, int $userId): array
    {
        $quantities = $this->productionQuantities($workOrder, $state);
        if ($quantities['plan_sync_required']) {
            $this->persistPlannedScrap(trim($workOrder['acKey']), $quantities['planned_scrap_quantity'], $userId);
            $quantities['plan_sync_required'] = false;
        }
        return $quantities;
    }

    protected function persistPlannedScrap(string $key, string $quantity, int $userId): void
    {
        $this->connection()->table('dbo.tHF_WOEx')->where('acKey', $key)->update([
            'anPlanScrapQty' => $quantity, 'adTimeChg' => now(), 'anUserChg' => $userId,
        ]);
    }

    public function view(array $state): array
    {
        $total = $original = $received = $accepted = $pending = '0.000000';
        foreach ($state['scraps'] as $index => $scrap) {
            $total = bcadd($total, $scrap['quantity'], 6);
            if ($scrap['replacement_id'] === null) $original = bcadd($original, $scrap['quantity'], 6);
            $scrapReceived = $this->sum(array_column($scrap['receipts'], 'quantity'));
            $received = bcadd($received, $scrapReceived, 6);
            $state['scraps'][$index]['received_quantity'] = $scrapReceived;
            $state['scraps'][$index]['remaining_quantity'] = bcsub($scrap['quantity'], $scrapReceived, 6);
        }
        foreach ($state['replacements'] as $batch) {
            if ($batch['inspection'] === null) $pending = bcadd($pending, $batch['quantity'], 6);
            else $accepted = bcadd($accepted, $batch['inspection']['accepted'], 6);
        }
        $missing = bcsub($original, $accepted, 6);
        return [
            'scraps' => $state['scraps'], 'replacements' => $state['replacements'],
            'scrap_quantity' => $total, 'original_scrap_quantity' => $original, 'received_quantity' => $received,
            'unreceived_quantity' => bcsub($total, $received, 6), 'accepted_replacement_quantity' => $accepted,
            'missing_replacement_quantity' => $missing, 'pending_replacement_quantity' => $pending,
            'unassigned_replacement_quantity' => bcsub($missing, $pending, 6),
        ];
    }

    protected function connection(): ConnectionInterface
    {
        return DB::connection(config('services.work_order.target_connection', 'work_order_target'));
    }

    protected function workOrder(string $locator, bool $lock): array
    {
        $normalized = preg_replace('/\D+/', '', $locator);
        if (strlen($normalized) !== 13) throw new InvalidArgumentException('Ključ radnog naloga nije ispravan.');
        $hint = $lock ? ' WITH (UPDLOCK, HOLDLOCK)' : '';
        $row = $this->connection()->selectOne("SELECT TOP 1 * FROM dbo.tHF_WOEx$hint
            WHERE LTRIM(RTRIM(acKey)) = ? OR LTRIM(RTRIM(acKeyView)) = ?
            OR REPLACE(REPLACE(LTRIM(RTRIM(acKeyView)), '-', ''), ' ', '') = ?", [$locator, $locator, $normalized]);
        if (!$row) throw new RuntimeException('Radni nalog nije pronađen.');
        return (array) $row;
    }

    protected function closed(array $workOrder): bool
    {
        return strtoupper(trim($workOrder['acStatusMF'] ?? '')) === 'Z'
            || $this->connection()->table('dbo.tHF_LinkMoveWOEx as l')
                ->join('dbo.tHE_Move as m', 'm.acKey', '=', 'l.acKey')
                ->where('l.acLnkKey', trim($workOrder['acKey']))->whereIn('m.acDocType', ['6100', '6600', '7100', '7300'])->exists();
    }

    protected function operations(string $key): array
    {
        return $this->connection()->table('dbo.tHF_WOExItem as wi')
            ->leftJoin('dbo.tHE_SetItem as si', 'si.acIdent', '=', 'wi.acIdent')
            ->where('wi.acKey', $key)->where(fn ($q) => $q->whereIn('wi.acOperationType', ['D', 'O'])->orWhere('si.acSetOfItem', 'OPR'))
            ->orderBy('wi.anNo')->get(['wi.anQId as item_qid', 'wi.anNo as position', 'wi.acIdent as code', 'wi.acDescr as name'])
            ->map(fn ($row) => (array) $row)->all();
    }

    /** Read the existing Pantheon catalogue; never invent or insert reason codes. */
    protected function scrapReasons(): array
    {
        return $this->connection()->table('dbo.tHF_SetScraps')
            ->where('abActive', true)->whereRaw("LTRIM(RTRIM(acKey)) <> ''")
            ->orderBy('acKey')->get(['anQId', 'acKey', 'acName'])
            ->map(fn ($row) => [
                'id' => (int) $row->anQId, 'code' => trim((string) $row->acKey),
                'name' => trim((string) $row->acName),
            ])->all();
    }

    protected function operationCostRate(string $key, int $qid): string
    {
        $row = $this->connection()->table('dbo.tHF_WOExItem as i')->join('dbo.tHE_SetItem as s', 's.acIdent', '=', 'i.acIdent')
            ->where('i.acKey', $key)->where('i.anQId', $qid)->first(['i.acIdent', 'i.acDescr', 's.anPrStPrice']);
        if (!$row) throw new RuntimeException('Pantheon operacija nije dostupna.');
        $name = mb_strtolower($row->acDescr ?? '');
        if (in_array(strtoupper(trim($row->acIdent)), ['OP50', 'OP60'], true) || str_contains($name, 'bravar') || str_contains($name, 'kontrol')) return '0.000000';
        if ($row->anPrStPrice === null) throw new RuntimeException('Pantheon cijena ponovljene operacije nije dostupna.');
        $price = bcadd(WorkOrderClosingCalculator::decimal($row->anPrStPrice), '0', 6);
        if (bccomp($price, '0', 6) < 0) throw new RuntimeException('Pantheon cijena operacije nije ispravna.');
        return $price;
    }

    private function approveReplacement(array &$state, string $key, string $quantity, array $qids, string $reason, array $audit, ?string $sourceScrap = null): string
    {
        if (bccomp($quantity, $this->view($state)['unassigned_replacement_quantity'], 6) > 0) {
            throw new RuntimeException('Zamjena je veća od nepokrivenog manjka.');
        }
        $selected = $this->selectedOperations($key, $qids);
        $id = (string) Str::uuid();
        $operations = array_map(fn ($op) => $op + ['id' => (string) Str::uuid(), 'completed' => null], $selected);
        $state['replacements'][] = compact('id', 'quantity', 'operations', 'reason') + [
            'approved' => $audit, 'inspection' => null, 'source_scrap_id' => $sourceScrap,
        ];
        return $id;
    }

    private function selectedOperations(string $key, array $qids): array
    {
        $qids = array_values(array_unique(array_map('intval', $qids)));
        if (!$qids || count($qids) > 100) throw new RuntimeException('Odabrati najmanje jednu operaciju za ponavljanje.');
        $selected = array_values(array_filter($this->operations($key), fn ($op) => in_array((int) $op['item_qid'], $qids, true)));
        if (count($selected) !== count($qids)) throw new RuntimeException('Operacija ne pripada ovom RN-u.');
        return $selected;
    }

    private function index(array $items, string $id): int
    {
        foreach ($items as $index => $item) if ($item['id'] === $id) return $index;
        throw new RuntimeException('Zapis ne pripada ovom radnom nalogu.');
    }

    private function quantity(mixed $value, bool $positive = true): string
    {
        $value = str_replace(',', '.', trim((string) $value));
        if (str_starts_with($value, '.')) $value = '0' . $value;
        if (!preg_match('/^(?:0|[1-9]\d{0,11})(?:\.\d{1,6})?$/D', $value)) throw new InvalidArgumentException('Količina mora biti broj s najviše šest decimala.');
        if (bccomp($value, '0', 6) < ($positive ? 1 : 0)) throw new InvalidArgumentException($positive ? 'Količina mora biti veća od nule.' : 'Količina ne smije biti negativna.');
        return bcadd($value, '0', 6);
    }

    private function reason(mixed $value): string
    {
        $value = trim((string) $value);
        if ($value === '' || mb_strlen($value) > 1000) throw new InvalidArgumentException('Razlog je obavezan, do 1000 znakova.');
        return $value;
    }

    private function sum(array $values): string
    {
        return array_reduce($values, fn ($sum, $value) => bcadd($sum, $value, 6), '0.000000');
    }
}
