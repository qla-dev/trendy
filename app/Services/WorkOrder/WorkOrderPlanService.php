<?php

namespace App\Services\WorkOrder;

use App\Models\User;
use App\Services\Production\ProtectionExecutionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class WorkOrderPlanService
{
    public function __construct(private WorkOrderScrapStore $store, private PantheonRemainderGateway $gateway, private WorkOrderScrapService $scrap, private ProtectionExecutionService $protection) {}

    public function show(string $locator, ?string $quantity = null): array
    {
        $order = $this->gateway->order($locator); $key = trim($order['acKey']);
        return $this->preview($order, $this->store->read($key), $quantity === null ? PantheonRemainderGateway::number($order['anPlanQty']) : self::quantity($quantity));
    }

    public function change(string $locator, array $data, User $user): array
    {
        if (!$user->isAdmin()) throw new AuthorizationException();
        $id = (string) ($data['request_id'] ?? ''); if (!Str::isUuid($id)) throw new InvalidArgumentException('Identitet zahtjeva mora biti UUID.');
        ksort($data); $fingerprint = hash('sha256', json_encode([(int) $user->id, $data], JSON_THROW_ON_ERROR));
        return $this->gateway->connection()->transaction(function () use ($locator, $data, $user, $id, $fingerprint) {
            $order = $this->gateway->order($locator, true); $key = trim($order['acKey']);
            return $this->store->update($key, function (array &$state) use ($order, $key, $data, $user, $id, $fingerprint) {
                if (isset($state['plan_requests'][$id])) {
                    $saved = $state['plan_requests'][$id];
                    if (!hash_equals($saved['fingerprint'], $fingerprint)) throw new RuntimeException('Zahtjev je već upotrijebljen s drugim sadržajem ili korisnikom.');
                    if (bccomp(PantheonRemainderGateway::number($order['anPlanQty']), $saved['quantity'], 6) !== 0) {
                        $last = end($state['plan_changes']);
                        if ($last['request_id'] !== $id || $this->signature($order) !== $saved['before_signature']) throw new RuntimeException('RN je naknadno izmijenjen; raniji zahtjev neće prepisati novo stanje.');
                        $view = $this->preview($order, $state, $saved['quantity'], true);
                        if ($view['blockers']) throw new RuntimeException(implode(' ', $view['blockers']));
                        $repaired = $this->gateway->updatePlan($order, $saved['quantity'], $saved['planned_scrap'], (int) $user->id);
                        $state['plan_requests'][$id]['after_signature'] = $this->signature($repaired);
                    }
                    return $saved['result'];
                }
                $quantity = self::quantity($data['quantity'] ?? null);
                $view = $this->preview($order, $state, $quantity);
                if (!hash_equals($view['preview_token'], (string) ($data['preview_token'] ?? ''))) throw new RuntimeException('Podaci su promijenjeni od pregleda. Ponovo pregledajte uticaj izmjene.');
                if ($view['blockers']) throw new RuntimeException(implode(' ', $view['blockers']));
                if (bccomp($quantity, $view['current_quantity'], 6) === 0) throw new InvalidArgumentException('Nova količina je jednaka postojećoj.');
                $reason = trim((string) ($data['reason'] ?? ''));
                if ($reason === '' || mb_strlen($reason) > 1000) throw new InvalidArgumentException('Navedite razlog izmjene, do 1000 znakova.');
                $before = $this->signature($order);
                $updated = $this->gateway->updatePlan($order, $quantity, $view['planned_scrap_quantity'], (int) $user->id);
                $change = ['id' => (string) Str::uuid(), 'request_id' => $id, 'before_quantity' => $view['current_quantity'],
                    'after_quantity' => $quantity, 'reason' => $reason, 'by' => (int) $user->id, 'name' => $user->name, 'at' => now()->toIso8601String(),
                    'impact' => ['gross_before' => $view['gross_before'], 'gross_after' => $view['gross_after'], 'deliveries' => $view['deliveries'], 'items' => $view['items']]];
                $state['plan_changes'][] = $change;
                $result = ['change_id' => $change['id'], 'quantity' => $quantity, 'gross_quantity' => $view['gross_after']];
                $state['plan_requests'][$id] = ['fingerprint' => $fingerprint, 'before_signature' => $before, 'after_signature' => $this->signature($updated),
                    'quantity' => $quantity, 'planned_scrap' => $view['planned_scrap_quantity'], 'result' => $result];
                return $result;
            });
        });
    }

    private function preview(array $order, array $state, string $quantity, bool $recovering = false): array
    {
        $key = trim($order['acKey']); $current = PantheonRemainderGateway::number($order['anPlanQty']);
        $before = $this->scrap->productionQuantities($order, $state); $after = $this->scrap->productionQuantities(array_replace($order, ['anPlanQty' => $quantity]), $state);
        $readiness = $this->protection->packingReadiness([$key])[$key]; $items = $this->gateway->items($key);
        $deliveries = $this->gateway->deliveries($key, $quantity); $sources = $this->gateway->sources($key); $blockers = []; $warnings = [];
        if (trim($order['acStatusMF'] ?? '') === 'Z' || $this->gateway->finalDocuments($key)) $blockers[] = 'RN je zaključen ili ima završne dokumente; potrebna je odobrena korekcija.';
        if (bccomp($quantity, $readiness['approved_quantity'], 6) < 0 || bccomp($quantity, $readiness['sent_quantity'], 6) < 0) $blockers[] = 'Nova količina je manja od već odobrene ili poslane količine; prvo uskladiti kontrolu i zaštitu.';
        if (($state['scraps'] || $state['replacements']) && bccomp($quantity, $current, 6) !== 0) $blockers[] = 'RN ima evidenciju škarta/zamjene; promjena plana zahtijeva prethodno usklađenje tih količina i troška.';
        if (!$recovering && ($changes = $state['plan_changes'] ?? [])) {
            $last = end($changes); $request = $state['plan_requests'][$last['request_id']] ?? null;
            if ($request && bccomp($current, $last['after_quantity'], 6) !== 0) {
                $blockers[] = 'Prethodna izmjena nije potvrđena u bazi; ponovite izvorni zahtjev prije nove izmjene.';
            }
        }
        $impacts = [];
        foreach ($items as $item) {
            $prepared = $issued = '0.000000';
            foreach ($sources as $source) {
                if (count($source['material_item_ids']) !== 1 || $source['material_item_ids'][0] !== $item['id']) continue;
                if ($source['document_type'] === '2005') $prepared = bcadd($prepared, $source['quantity'], 6);
                else $issued = bcadd($issued, $source['quantity'], 6);
            }
            $afterTotal = $item['basis'] === 0 ? bcmul($item['norm'], $after['gross_production_quantity'], 6) : null;
            if (!$item['operation'] && $afterTotal !== null && bccomp($issued, $afterTotal, 6) > 0) $warnings[] = 'Materijal ' . $item['code'] . ' već je razdužen iznad nove procjene; provjeriti stvarnu potrošnju i eventualnu korekciju.';
            if ($item['operation'] && ($item['finished'] ?? false) && bccomp($after['gross_production_quantity'], $before['gross_production_quantity'], 6) > 0) $warnings[] = 'Operacija ' . $item['code'] . ' je označena završenom; dodatna količina zahtijeva novi rad i kontrolu, bez brisanja prethodnog rada.';
            $impacts[] = $item + ['before_total' => $item['basis'] === 0 ? bcmul($item['norm'], $before['gross_production_quantity'], 6) : null,
                'after_total' => $afterTotal, 'prepared_quantity' => $prepared, 'issued_quantity' => $issued];
        }
        $token = hash('sha256', json_encode([$this->signature($order), $quantity, $items, $sources, $deliveries, $readiness,
            array_column($state['plan_changes'] ?? [], 'id'), $state['remainders'] ?? []], JSON_THROW_ON_ERROR));
        return ['work_order_key' => $key, 'current_quantity' => $current, 'quantity' => $quantity,
            'gross_before' => $before['gross_production_quantity'], 'gross_after' => $after['gross_production_quantity'],
            'planned_scrap_quantity' => $after['planned_scrap_quantity'], 'items' => $impacts, 'deliveries' => $deliveries,
            'blockers' => $blockers, 'warnings' => $warnings, 'preview_token' => $token, 'history' => $state['plan_changes'] ?? []];
    }

    private function signature(array $order): string
    {
        return hash('sha256', json_encode(array_intersect_key($order, array_flip(['acKey', 'anPlanQty', 'anPlanScrapQty', 'anPlanWasteQty', 'anProducedQty', 'acStatusMF', 'adTimeChg', 'anUserChg'])), JSON_THROW_ON_ERROR));
    }

    public static function quantity(mixed $value, bool $zero = false): string
    {
        $raw = str_replace(',', '.', trim((string) ($value ?? '')));
        if (!preg_match('/^(?:\d{1,12}(?:\.\d{1,6})?|\.\d{1,6})$/', $raw) || bccomp($raw, '0', 6) < ($zero ? 0 : 1)) throw new InvalidArgumentException('Količina mora biti ' . ($zero ? 'nenegativna' : 'pozitivna') . ', s najviše šest decimala.');
        return bcadd($raw, '0', 6);
    }
}
