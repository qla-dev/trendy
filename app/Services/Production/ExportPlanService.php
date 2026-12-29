<?php

namespace App\Services\Production;

use App\Models\User;
use App\Services\Procurement\ProcurementAccess;
use Illuminate\Support\Carbon;

class ExportPlanService
{
    public function __construct(private PantheonExportSource $source, private ProductionExecutionStore $store, private ProtectionExecutionService $protection) {}

    public function canPack(User $user): bool
    {
        return !$user->hasRole(User::ROLE_SUPPLIER) && ($user->isAdmin() || $user->hasRole(User::ROLE_PROIZVODNJA) || app(ProcurementAccess::class)->can($user, 'receive'));
    }

    public function overview(array $filters, bool $allRows = false): array
    {
        $limit = (int) ($filters['per_page'] ?? 50);
        $needsProjection = !empty($filters['status']) || !empty($filters['late_only'])
            || !empty($filters['rn']) || !empty($filters['provider']);
        $state = $this->store->read();
        if ($needsProjection || $allRows) {
            $positions = $this->source->positions($filters);
        } else {
            ['positions' => $positions, 'total' => $total, 'page' => $page] = $this->source->page($filters, $limit);
        }
        $bindings = $this->source->bindings($positions);
        $keys = array_values(array_unique(array_merge([], ...array_values($bindings))));
        $ready = $this->protection->packingReadiness($keys, $state); $units = $this->source->units($keys); $rows = [];
        foreach ($positions as $position) {
            $row = $this->project($position, $bindings[$position['reference']] ?? [], $ready, $units, $state);
            if (($filters['status'] ?? '') !== '' && $filters['status'] !== $row['status']) continue;
            if (!empty($filters['late_only']) && !$row['late']) continue;
            if (!empty($filters['rn']) && !array_filter($row['work_orders'], fn ($w) => str_contains(str_replace('-', '', $w['number']), str_replace('-', '', $filters['rn'])))) continue;
            if (!empty($filters['provider']) && !in_array((int) $filters['provider'], array_column($row['providers'], 'id'), true)) continue;
            $rows[] = $row;
        }
        $group = $filters['group'] ?? 'none';
        if ($allRows) {
            $total = count($rows);
            $page = 1;
        } elseif ($needsProjection) {
            $total = count($rows);
            $page = min(max(1, (int) ($filters['page'] ?? 1)), max(1, (int) ceil($total / $limit)));
            $rows = array_slice($rows, ($page - 1) * $limit, $limit);
        }
        $providers = [];
        foreach ($state['handovers'] as $handover) $providers[$handover['provider']['id']] = $handover['provider'];
        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'per_page' => $limit,
            'group' => $group, 'providers' => array_values($providers), 'today' => now()->timezone('Europe/Sarajevo')->toDateString(),
            'request_namespace' => hash('sha256', $this->store->directory())];
    }

    /** Caller supplies one consistent ledger snapshot, already locked for mutations. */
    public function project(array $position, array $keys, array $ready, array $units, array $state): array
    {
        $keys = array_values(array_unique($keys)); sort($keys, SORT_STRING);
        $packing = $state['packing'][$position['reference']] ?? ['events' => [], 'closures' => []];
        $reserved = []; $packed = '0'; $holds = []; $warnings = []; $orders = []; $providers = []; $totalReady = $available = '0';
        foreach ($state['packing'] ?? [] as $entry) foreach ($entry['events'] as $event) foreach ($event['allocations'] as $allocation)
            $reserved[$allocation['work_order_key']] = bcadd($reserved[$allocation['work_order_key']] ?? '0', $allocation['quantity'], 6);
        foreach ($packing['events'] as $event) $packed = bcadd($packed, $event['quantity'], 6);
        $original = $packing['identity'] ?? null;
        if ($original && ($original['id'] !== $position['id'] || $original['code'] !== $position['code'] || $original['unit'] !== $position['unit'])) $holds[] = 'Identitet, artikal ili jedinica pozicije promijenjeni su nakon pakovanja; potrebna je provjera.';
        $eligible = [];
        foreach (array_values(array_unique($keys)) as $key) {
            $r = $ready[$key] ?? null; $wo = $r['work_order'] ?? null;
            $hold = $r['hold_reason'] ?? null;
            if (!$wo) $hold = 'Povezani RN nije dostupan.';
            elseif (count($wo['order_positions']) !== 1 || $wo['order_positions'][0]['order_key'] !== $position['order_key'] || $wo['order_positions'][0]['position'] !== $position['position']) $hold = 'RN je vezan za više/drugu poziciju; prvo potvrditi raspodjelu količine.';
            elseif (mb_strtoupper($wo['product_code']) !== mb_strtoupper($position['code']) || mb_strtoupper($units[$key] ?? '') !== mb_strtoupper($position['unit'])) $hold = 'Artikal ili jedinica RN-a ne odgovara poziciji; nema automatske konverzije.';
            $quantity = $hold === null ? $r['packing_ready_quantity'] : '0.000000';
            if (bccomp($reserved[$key] ?? '0', $quantity, 6) > 0) $hold = 'Već zapakovano s RN-a prelazi trenutno potvrđenu spremnu količinu; provjeriti kontrolu/zaštitu.';
            if ($hold !== null) $warnings[] = ($wo['number'] ?? $key) . ': ' . $hold;
            $free = $hold === null ? bcsub($quantity, $reserved[$key] ?? '0', 6) : '0.000000';
            $totalReady = bcadd($totalReady, $quantity, 6); $available = bcadd($available, $free, 6);
            $orders[] = ['key' => (string) $key, 'number' => $wo['number'] ?? (string) $key, 'status' => $wo['status'] ?? '',
                'ready_quantity' => $quantity, 'allocated_quantity' => $reserved[$key] ?? '0.000000', 'available_quantity' => $free, 'hold_reason' => $hold];
            $eligible[$key] = $hold === null;
        }
        if (!$keys) $warnings[] = 'Pozicija nema povezan RN.';
        foreach ($packing['events'] as $event) foreach ($event['allocations'] as $allocation) {
            if (!in_array($allocation['work_order_key'], $keys, true) || !($eligible[$allocation['work_order_key']] ?? false)) $holds[] = 'Ranije pakovanje više nema potvrđen izvor spremne količine.';
        }
        foreach ($state['handovers'] as $handover) foreach ($handover['lines'] as $line) if (in_array($line['work_order']['key'], $keys, true)) $providers[$handover['provider']['id']] = $handover['provider'];
        if (bccomp($packed, $position['required_quantity'], 6) > 0) $holds[] = 'Tražena količina smanjena je ispod već zapakovane; potrebna je provjera.';
        if (bccomp($position['dispatched_quantity'], $packed, 6) > 0) $holds[] = 'Pantheon otprema prelazi evidentirano pakovanje; prvo uskladiti historiju pakovanja.';
        $holds = array_values(array_unique($holds)); $full = bccomp($packed, $position['required_quantity'], 6) === 0;
        $closures = $packing['closures']; $last = $closures ? end($closures) : null;
        $closed = $last && $last['item_id'] === $position['id'] && bccomp($last['required_quantity'], $position['required_quantity'], 6) === 0 && $full && !$holds;
        $shipped = bccomp($position['dispatched_quantity'], $position['required_quantity'], 6) >= 0;
        $today = now()->timezone('Europe/Sarajevo')->startOfDay();
        $late = !$closed && !$shipped && $position['deadline'] !== null && Carbon::parse($position['deadline'], 'Europe/Sarajevo')->startOfDay()->lt($today);
        $status = $closed ? 'closed' : ($shipped ? 'shipped' : ($holds ? 'review' : ($full ? 'ready_to_close' : (bccomp($packed, '0', 6) > 0 ? 'packing' : (bccomp($available, '0', 6) > 0 ? 'ready' : 'waiting')))));
        $remaining = bcsub($position['required_quantity'], $packed, 6); if (bccomp($remaining, '0', 6) < 0) $remaining = '0.000000';
        $token = hash('sha256', json_encode([$position, $orders, $packing], JSON_THROW_ON_ERROR));
        return $position + ['work_orders' => $orders, 'providers' => array_values($providers), 'ready_quantity' => $totalReady,
            'available_quantity' => $available, 'packed_quantity' => $packed, 'remaining_quantity' => $remaining, 'status' => $status,
            'packing_closed' => (bool) $closed, 'can_close' => $full && !$holds && !$closed, 'closed_by' => $closed ? $last : null,
            'holds' => $holds, 'source_warnings' => array_values(array_unique($warnings)), 'waiting_reason' => $holds ? implode(' ', $holds) : ($full ? ($closed ? 'Pakovanje potvrđeno; stvarna otprema prati se odvojeno.' : 'Cijela tražena količina je zapakovana; čeka potvrdu zatvaranja.') : (bccomp($available, $remaining, 6) < 0 ? ('Nije spremna cijela preostala količina; čeka proizvodnju, kontrolu ili povrat zaštite. ' . implode(' ', $warnings)) : 'Spremno za pakovanje.')),
            'late' => $late, 'late_days' => $late ? Carbon::parse($position['deadline'], 'Europe/Sarajevo')->startOfDay()->diffInDays($today) : 0,
            'events' => $packing['events'], 'closures' => $closures, 'snapshot_token' => $token];
    }
}
