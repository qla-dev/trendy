<?php

namespace App\Services\WorkOrder;

use App\Services\Production\ProtectionExecutionService;
use RuntimeException;

class WorkOrderReadinessService
{
    public function __construct(private WorkOrderScrapStore $store, private PantheonRemainderGateway $gateway,
        private WorkOrderScrapService $scrap, private ProtectionExecutionService $protection) {}

    public function show(string $locator): array { return $this->status($this->gateway->order($locator)); }

    public function status(array $order): array
    {
        $key = trim($order['acKey']); $state = $this->store->read($key);
        $ready = $this->protection->packingReadiness([$key])[$key]; $quantities = $this->scrap->productionQuantities($order, $state);
        $enforced = (bool) ($state['scraps'] || $state['replacements'] || ($state['plan_changes'] ?? []) || ($state['remainders'] ?? [])
            || ($state['cost_work'] ?? []) || $ready['quality'] || bccomp($ready['sent_quantity'], '0', 6) > 0);
        $blockers = [];
        if ($enforced) {
            if (!$ready['quality'] || bccomp($ready['approved_quantity'], $quantities['good_target_quantity'], 6) < 0) $blockers[] = 'Kontrola nije odobrila dovoljnu jedinstvenu ispravnu količinu za cijeli RN.';
            if ($ready['hold_reason'] !== null) $blockers[] = $ready['hold_reason'];
            if (trim($order['acCostDrv'] ?? '') !== '' && bccomp($ready['packing_ready_quantity'], $quantities['good_target_quantity'], 6) < 0) $blockers[] = 'Nije potvrđen povrat dovoljne odobrene količine sa zaštite.';
            $scrap = $this->scrap->view($state);
            if (bccomp($scrap['unreceived_quantity'], '0', 6) > 0) $blockers[] = 'Skladište još nije preuzelo sav evidentirani škart.';
            if (bccomp($scrap['missing_replacement_quantity'], '0', 6) > 0 || bccomp($scrap['pending_replacement_quantity'], '0', 6) > 0) $blockers[] = 'Nedostaje završena i odobrena zamjenska izrada.';
            foreach ($state['remainders'] ?? [] as $entry) {
                if ($entry['status'] === 'cancelled') continue;
                if ($entry['status'] !== 'posted') $blockers[] = $entry['reference'] . ': ' . match ($entry['status']) {
                    'requested' => 'čeka fizičku potvrdu skladišta.', 'awaiting_correction' => 'čeka potvrđenu korekciju zalihe i vrijednosti.',
                    default => 'fizički povrat je potvrđen, a 1U00 još nije knjižen.',
                };
                elseif (!$this->gateway->findReturnDocument($key, $entry['id'])) $blockers[] = $entry['reference'] . ': knjiženje nije potvrđeno u Pantheonu; ponoviti zahtjev.';
            }
            $changes = $state['plan_changes'] ?? [];
            if ($changes && bccomp(end($changes)['after_quantity'], PantheonRemainderGateway::number($order['anPlanQty']), 6) !== 0) $blockers[] = 'Plan RN-a nije usklađen s posljednjom evidentiranom izmjenom.';
            foreach ($this->gateway->items($key) as $item) {
                if (!$item['operation'] || !$item['checkpoint'] || $item['finished']) continue;
                if (str_contains(mb_strtolower($item['name']), 'kontrol') || strtoupper($item['code']) === 'OP60') {
                    if ($ready['quality'] && bccomp($ready['approved_quantity'], $quantities['good_target_quantity'], 6) >= 0) continue;
                }
                $blockers[] = 'Nije završena obavezna kontrolna operacija: ' . $item['code'] . ' ' . $item['name'];
            }
        }
        return ['work_order_key' => $key, 'enforced' => $enforced, 'closed' => trim($order['acStatusMF'] ?? '') === 'Z',
            'blockers' => array_values(array_unique($blockers)), 'good_target_quantity' => $quantities['good_target_quantity'],
            'approved_quantity' => $ready['approved_quantity'], 'packing_ready_quantity' => $ready['packing_ready_quantity'],
            'review' => ['Materijal, stvarne količine i dostupna zaliha provjeravaju se pri zaključivanju.',
                'Za obavezne radne operacije potrebno je unijeti ili preuzeti stvarne minute i radnika.']];
    }

    /** Called inside the closing SQL transaction, before document creation. */
    public function assertCanClose(array $order, array $operations, array $materials, ?array $receipts = null): void
    {
        $status = $this->status($order);
        if (!$status['enforced']) return; // Untracked legacy RN keeps its existing reviewed closing flow.
        $blockers = $status['blockers']; $key = trim($order['acKey']); $items = $this->gateway->items($key);
        $ops = array_column($operations, 'item_qid');
        foreach ($items as $item) if ($item['operation'] && !$item['checkpoint'] && !in_array($item['id'], $ops, true)) $blockers[] = 'Nedostaju stvarni podaci obavezne operacije: ' . $item['code'];
        if (!array_filter($items, fn ($i) => $i['operation'] && !$i['checkpoint']) && !$operations) $blockers[] = 'Nedostaje obavezna radna operacija za zaključivanje.';
        $byId = array_column($items, null, 'id'); $requested = [];
        foreach ($materials as $material) {
            $id = (int) ($material['item_qid'] ?? 0); $code = mb_strtoupper(trim($material['code']));
            if ($id > 0 && (!isset($byId[$id]) || mb_strtoupper($byId[$id]['code']) !== $code || $byId[$id]['operation'])) $blockers[] = 'Stavka materijala ne pripada ovom RN-u: ' . $material['code'];
            if (!($material['requires_close_time_preparation'] ?? false)) $requested[$code] = bcadd($requested[$code] ?? '0', $material['quantity'], 6);
        }
        $sources = $this->gateway->sources($key); $prepared = $issued = [];
        foreach ($sources as $source) {
            $code = mb_strtoupper($source['code']);
            if ($source['document_type'] === '2005' && $source['receiver'] === $this->gateway->wip() && $source['receiver_stock'] === 'Y') $prepared[$code] = bcadd($prepared[$code] ?? '0', $source['quantity'], 6);
            if ($source['document_type'] === '6400' && $source['issuer_stock'] === 'Y') $issued[$code] = bcadd($issued[$code] ?? '0', $source['quantity'], 6);
        }
        $materialCodes = array_map(fn ($material) => mb_strtoupper(trim($material['code'])), $materials);
        foreach ($items as $item) {
            if ($item['operation'] || bccomp($item['norm'], '0', 6) <= 0 || str_contains(strtoupper($item['statement']), 'EXCESS_STOCK')) continue;
            $code = mb_strtoupper($item['code']);
            if (!in_array($code, $materialCodes, true) && bccomp($issued[$code] ?? '0', '0', 6) <= 0) $blockers[] = 'Nedostaje potrošnja materijala: ' . $item['code'];
        }
        $state = $this->store->read($key); $returned = [];
        if ($receipts !== null) {
            $good = $bad = '0';
            foreach ($receipts as $receipt) {
                if (($receipt['target'] ?? '') === 'vp') $good = bcadd($good, PantheonRemainderGateway::number($receipt['quantity']), 6);
                elseif (($receipt['target'] ?? '') === 'scrap') $bad = bcadd($bad, PantheonRemainderGateway::number($receipt['quantity']), 6);
            }
            if (bccomp($good, $status['good_target_quantity'], 6) !== 0) $blockers[] = 'Prijem ispravnih komada mora odgovarati neto cilju RN-a.';
            if (bccomp($bad, '0', 6) > 0 && !$state['scraps']) $blockers[] = 'Škart mora biti evidentiran i fizički potvrđen prije prijema 7100.';
        }
        foreach ($state['remainders'] ?? [] as $entry) if ($entry['origin'] === 'wip' && $entry['status'] === 'posted') {
            $code = mb_strtoupper($entry['source']['code']); $returned[$code] = bcadd($returned[$code] ?? '0', $entry['quantity'], 6);
        }
        foreach ($prepared as $code => $quantity) {
            $balance = bcsub(bcsub(bcsub($quantity, $issued[$code] ?? '0', 6), $returned[$code] ?? '0', 6), $requested[$code] ?? '0', 6);
            if (bccomp($balance, '0', 6) > 0) $blockers[] = 'Preostaje ' . $balance . ' materijala ' . $code . ' u proizvodnji u toku; uskladite potrošnju ili povrat ostatka.';
            elseif (bccomp($balance, '0', 6) < 0) $blockers[] = 'Potrošnja materijala ' . $code . ' prelazi preostalu pripremu ovog RN-a.';
        }
        if ($blockers) throw new RuntimeException(implode(' ', array_values(array_unique($blockers))));
    }

    public function applyReturnedMaterialValues(array $order, string $warehouse, array $materials, \Illuminate\Support\Carbon $now, int $actor): void
    {
        $state = $this->store->read(trim($order['acKey']));
        foreach ($state['remainders'] ?? [] as $entry) if ($entry['status'] === 'posted' && $entry['origin'] === 'wip') {
            $this->gateway->reduceIssuedValue($warehouse, $materials, $now, $actor); return;
        }
    }
}
