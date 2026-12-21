<?php

namespace App\Services\Production;

use App\Models\User;
use App\Services\WorkOrder\WorkOrderPlanService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class ExportPackingService
{
    public function __construct(private PantheonExportSource $source, private ProductionExecutionStore $store,
        private ProtectionExecutionService $protection, private ExportPlanService $plan) {}

    public function act(string $action, array $data, User $user): array
    {
        if (!$this->plan->canPack($user)) throw new AuthorizationException();
        if (!in_array($action, ['pack', 'close'], true)) throw new InvalidArgumentException('Nepoznata radnja pakovanja.');
        $id = (string) ($data['request_id'] ?? ''); if (!Str::isUuid($id)) throw new InvalidArgumentException('Identitet zahtjeva mora biti UUID.');
        $key = (string) ($data['order_key'] ?? ''); $number = (int) ($data['position'] ?? 0);
        if (!preg_match('/^\d{13}$/', $key) || $number < 1) throw new InvalidArgumentException('Identitet pozicije nije ispravan.');
        $position = $this->source->position($key, $number); $keys = $this->source->bindings([$position])[$position['reference']] ?? []; sort($keys, SORT_STRING);
        ksort($data); $fingerprint = hash('sha256', json_encode([$action, (int) $user->id, $data], JSON_THROW_ON_ERROR));
        return $this->source->connection()->transaction(function () use ($action, $data, $user, $id, $key, $number, $keys, $fingerprint) {
            // Same lock order as QC/protection: native RN(s), then native order
            // position, then the one shared ledger. Never nest a ledger read.
            $this->source->lockWorkOrders($keys);
            $position = $this->source->position($key, $number, true);
            $freshKeys = $this->source->bindings([$position])[$position['reference']] ?? []; sort($freshKeys, SORT_STRING);
            if ($freshKeys !== $keys) throw new RuntimeException('Veze RN-a su promijenjene; osvježite pregled.');
            return $this->store->update(function (array &$state) use ($action, $data, $user, $id, $keys, $position, $fingerprint) {
                if (isset($state['packing_requests'][$id])) {
                    $saved = $state['packing_requests'][$id];
                    if (!hash_equals($saved['fingerprint'], $fingerprint)) throw new RuntimeException('Zahtjev je već upotrijebljen s drugim sadržajem ili korisnikom.');
                    return $saved['result'];
                }
                $ready = $this->protection->packingReadiness($keys, $state);
                $view = $this->plan->project($position, $keys, $ready, $this->source->units($keys), $state);
                if ((int) ($data['item_id'] ?? 0) !== $position['id'] || !hash_equals($view['snapshot_token'], (string) ($data['snapshot_token'] ?? ''))) throw new RuntimeException('Podaci su promijenjeni od pregleda. Osvježite količine prije potvrde.');
                if ($view['holds']) throw new RuntimeException(implode(' ', $view['holds']));
                if ($view['packing_closed']) throw new RuntimeException('Pakovanje pozicije je već zatvoreno.');
                $audit = ['by' => (int) $user->id, 'name' => $user->name, 'at' => now()->toIso8601String()];
                $state['packing'][$position['reference']] ??= ['identity' => ['id' => $position['id'], 'code' => $position['code'], 'unit' => $position['unit']], 'events' => [], 'closures' => []];
                $packing = &$state['packing'][$position['reference']];
                $eventId = (string) Str::uuid();
                if ($action === 'pack') {
                    $inputs = $data['allocations'] ?? [];
                    if (!is_array($inputs) || !$inputs || count($inputs) > 100) throw new InvalidArgumentException('Odaberite količinu s povezanih RN-ova (najviše 100 po potvrdi).');
                    $byKey = array_column($view['work_orders'], null, 'key'); $allocations = []; $total = '0'; $seen = [];
                    foreach ($inputs as $input) {
                        $rn = (string) ($input['work_order_key'] ?? '');
                        if (isset($seen[$rn]) || !isset($byKey[$rn])) throw new InvalidArgumentException('RN nije povezan s pozicijom ili je naveden više puta.');
                        $seen[$rn] = true; $quantity = WorkOrderPlanService::quantity($input['quantity'] ?? null);
                        if ($byKey[$rn]['hold_reason'] !== null || bccomp($quantity, $byKey[$rn]['available_quantity'], 6) > 0) throw new RuntimeException('Količina za RN ' . $rn . ' prelazi potvrđenu nezapakovanu količinu.');
                        $allocations[] = ['work_order_key' => $rn, 'quantity' => $quantity]; $total = bcadd($total, $quantity, 6);
                    }
                    if (bccomp($total, $view['remaining_quantity'], 6) > 0) throw new RuntimeException('Pakovanje prelazi preostalu traženu količinu kupčeve pozicije.');
                    $note = trim((string) ($data['note'] ?? '')); if (mb_strlen($note) > 1000) throw new InvalidArgumentException('Napomena može imati do 1000 znakova.');
                    $packing['events'][] = $audit + ['id' => $eventId, 'quantity' => $total, 'allocations' => $allocations, 'note' => $note];
                    $result = ['event_id' => $eventId, 'reference' => $position['reference'], 'quantity' => $total, 'packed_quantity' => bcadd($view['packed_quantity'], $total, 6)];
                } else {
                    if (!$view['can_close']) throw new RuntimeException('Zatvaranje je moguće tek kada je zapakovana cijela tražena količina pozicije.');
                    $closure = $audit + ['id' => $eventId, 'item_id' => $position['id'], 'required_quantity' => $position['required_quantity'], 'packed_quantity' => $view['packed_quantity']];
                    $packing['closures'][] = $closure; $result = ['reference' => $position['reference'], 'closure' => $closure];
                }
                unset($packing); $state['packing_requests'][$id] = ['fingerprint' => $fingerprint, 'result' => $result];
                return $result;
            });
        });
    }
}
