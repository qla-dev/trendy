<?php

namespace App\Services\SaraAi;

use Illuminate\Database\ConnectionInterface;

class WorkerMargin
{
    private const COHORT = <<<'SQL'
        WITH Cohort AS (
            SELECT w.acKey, w.acKeyView, w.acIdent, w.acUM, w.anProducedQty, o.anQId AS order_item_id
            FROM dbo.tHF_WOEx w
            JOIN dbo.tHE_OrderItem o ON o.acKey = w.acLnkKey AND o.anNo = w.anLnkNo AND o.acIdent = w.acIdent
            WHERE w.adDate >= ? AND w.adDate < ? AND w.acDocType IN ('6000','6001')
                AND w.acStatusMF IN ('F','I','Z') AND w.anProducedQty > 0 AND (? = '' OR w.acIdent = ?)
        )
        SQL;

    public function calculate(ConnectionInterface $db, array $binding): array
    {
        $orders = $db->select(self::COHORT.<<<'SQL'
            SELECT c.*, (
                SELECT COUNT(*) FROM dbo.tHF_WOEx w
                JOIN dbo.tHE_OrderItem o ON o.acKey = w.acLnkKey AND w.anLnkNo = o.anNo
                WHERE o.anQId = c.order_item_id AND w.acDocType IN ('6000','6001') AND w.acStatusMF <> 'C'
            ) AS order_count
            FROM Cohort c
            WHERE NOT EXISTS (
                SELECT 1 FROM dbo.tHF_LinkWOExOrderItem l
                WHERE l.anOrderItemQId = c.order_item_id AND l.acKey <> c.acKey
            )
            SQL, $binding);
        $receipts = collect($db->select(self::COHORT.<<<'SQL'
            SELECT DISTINCT c.acKey, i.anQId, m.adDate, i.anQty,
                CAST(i.anWOPrice * i.anQty AS decimal(20,6)) AS cost
            FROM Cohort c JOIN dbo.tHF_LinkMoveWOEx l ON l.acLnkKey = c.acKey
            JOIN dbo.tHE_Move m ON m.acKey = l.acKey AND m.acDocType = '6100' AND m.acCurrency = 'KM' AND m.adDate < ?
            JOIN dbo.tHE_MoveItem i ON i.acKey = m.acKey AND i.acIdent = c.acIdent AND i.acUM = c.acUM
            SQL, [...$binding, $binding[1]]));
        $invoices = collect($db->select(self::COHORT.<<<'SQL'
            SELECT DISTINCT c.acKey, i.anQId, m.adDate, m.acPosted, m.acStornoType, i.acIdent, i.acUM, i.anQty,
                i.anPVOCVATBase AS revenue, l.anQty AS link_qty,
                (SELECT COUNT(DISTINCT x.anOrderItemQId) FROM dbo.tHE_LinkMoveItemOrderItem x
                    WHERE x.anMoveItemQId = i.anQId) AS order_count,
                CASE WHEN EXISTS (
                    SELECT 1 FROM dbo.tHE_LinkMoveItemMoveItem x
                    JOIN dbo.tHE_MoveItem ci ON ci.anQId = x.anMoveItemChildQId
                    JOIN dbo.tHE_Move cm ON cm.acKey = ci.acKey AND cm.acDocType IN ('3040','3050') AND cm.adDate < ?
                    WHERE x.anMoveItemParentQId = i.anQId
                ) THEN 1 ELSE 0 END AS has_credit
            FROM Cohort c JOIN dbo.tHE_LinkMoveItemOrderItem l ON l.anOrderItemQId = c.order_item_id
            JOIN dbo.tHE_MoveItem i ON i.anQId = l.anMoveItemQId
            JOIN dbo.tHE_Move m ON m.acKey = i.acKey AND m.acDocType = '3910' AND m.adDate < ?
            SQL, [...$binding, $binding[1], $binding[1]]));
        $work = collect($db->select(self::COHORT.<<<'SQL'
            SELECT c.acKey, RTRIM(LTRIM(x.acWorker)) AS worker, x.anTime, x.anMoveItemQId,
                LTRIM(RTRIM(CONCAT(p.acName, ' ', p.acSurname))) AS worker_name,
                CASE WHEN m.acDocType = '6600' AND m.acCurrency = 'KM' AND EXISTS (
                    SELECT 1 FROM dbo.tHF_LinkMoveWOEx l WHERE l.acKey = m.acKey AND l.acLnkKey = c.acKey
                ) THEN mi.anPVOCVATBase END AS operation_cost
            FROM Cohort c JOIN dbo.tHF_WOExItem i ON i.acKey = c.acKey
            JOIN dbo.tHF_WOExItemWork x ON x.anWOExItemQid = i.anQId
            LEFT JOIN dbo.tHR_Prsn p ON p.acWorker = x.acWorker
            LEFT JOIN dbo.tHE_MoveItem mi ON mi.anQId = x.anMoveItemQId
            LEFT JOIN dbo.tHE_Move m ON m.acKey = mi.acKey
            WHERE x.anTime > 0 AND x.adDate < ?
            SQL, [...$binding, $binding[1]]));

        return $this->allocate($orders, $receipts, $invoices, $work, $binding[0]);
    }

    private function allocate(array $orders, $receipts, $invoices, $work, string $start): array
    {
        $receiptUse = $receipts->countBy('anQId');
        $invoiceUse = $invoices->countBy('anQId');
        $operationUse = $work->groupBy('anMoveItemQId')->map(fn ($entries) => $entries->unique('acKey')->count());
        $receipts = $receipts->groupBy('acKey');
        $invoices = $invoices->groupBy('acKey');
        $work = $work->groupBy('acKey');
        $dateFrom = substr($start, 0, 4).'-'.substr($start, 4, 2).'-'.substr($start, 6, 2);
        $totals = ['orders' => 0, 'workers' => 0, 'revenue' => 0, 'cost' => 0, 'margin' => 0];
        $workerTotals = [];
        $orderRows = [];

        foreach ($orders as $order) {
            $key = $order->acKey;
            $received = $receipts->get($key, collect());
            $sold = $invoices->get($key, collect());
            $entries = $work->get($key, collect());
            $cost = $received->sum('cost');
            $quantity = (float) $order->anProducedQty;
            if ((int) $order->order_count !== 1 || $entries->isEmpty() || $cost <= 0 ||
                !$this->sameQuantity($received->sum('anQty'), $quantity) || !$this->sameQuantity($sold->sum('anQty'), $quantity) ||
                $received->contains(fn ($line) => $receiptUse[$line->anQId] !== 1) ||
                $sold->contains(fn ($line) => $invoiceUse[$line->anQId] !== 1 || (int) $line->order_count !== 1 ||
                    (int) $line->has_credit !== 0 || $line->acPosted !== 'T' || trim((string) $line->acStornoType) !== '' ||
                    $line->acIdent !== $order->acIdent || $line->acUM !== $order->acUM || $line->revenue <= 0 ||
                    $line->anQty <= 0 || !$this->sameQuantity($line->anQty, (float) $line->link_qty) || $line->adDate < $dateFrom) ||
                $received->max('adDate') > $sold->min('adDate')) {
                continue;
            }

            $revenue = $sold->sum('revenue');
            $minutes = $entries->sum('anTime');
            $operationCosts = $this->operationCosts($entries, $operationUse, $cost);
            $remainingCost = $cost - array_sum($operationCosts);
            foreach ($entries->groupBy('worker') as $worker => $workerEntries) {
                $workerMinutes = $workerEntries->sum('anTime');
                $share = $workerMinutes / $minutes;
                $workerTotals[$worker] ??= ['orders' => 0, 'minutes' => 0, 'revenue' => 0, 'cost' => 0];
                $workerTotals[$worker]['orders']++;
                $workerTotals[$worker]['minutes'] += $workerMinutes;
                $workerTotals[$worker]['revenue'] += $revenue * $share;
                $workerTotals[$worker]['cost'] += ($operationCosts[$worker] ?? 0) + $remainingCost * $share;
            }
            $totals['orders']++;
            $totals['revenue'] += $revenue;
            $totals['cost'] += $cost;
            $orderRows[] = [trim($order->acKeyView), trim($order->acIdent), $quantity, round($minutes, 2),
                round($revenue, 2), round($cost, 2), round($revenue - $cost, 2),
                $operationCosts === [] ? 'Minute' : 'Trošak operacija + minute'];
        }

        $totals['workers'] = count($workerTotals) - (int) array_key_exists('', $workerTotals);
        $totals['margin'] = round($totals['revenue'] - $totals['cost'], 2);
        $totals['margin_percent'] = $totals['revenue'] > 0 ? round(100 * $totals['margin'] / $totals['revenue'], 2) : null;
        $totals['revenue'] = round($totals['revenue'], 2);
        $totals['cost'] = round($totals['cost'], 2);
        uasort($workerTotals, fn ($a, $b) => ($b['revenue'] - $b['cost']) <=> ($a['revenue'] - $a['cost']));
        $workerRows = [];
        $workerNames = $work->collapse()->pluck('worker_name', 'worker');
        foreach ($workerTotals as $name => $values) {
            $hours = $values['minutes'] / 60;
            $margin = $values['revenue'] - $values['cost'];
            $workerRows[] = [$workerNames->get($name) ?: ((string) $name ?: 'Neraspoređeno'), $values['orders'], round($hours, 2),
                round($values['revenue'], 2), round($values['cost'], 2), round($margin, 2), round($margin / $hours, 2)];
        }
        usort($orderRows, fn ($a, $b) => $a[0] <=> $b[0]);

        return ['summary' => $totals, 'sheets' => [
            ['name' => 'Po radniku', 'columns' => ['Radnik', 'Nalozi', 'Sati', 'Udio fakture (KM)', 'Raspodijeljeni trošak (KM)',
                'Proizvodna marža (KM)', 'Marža po satu (KM)'], 'rows' => $workerRows],
            ['name' => 'Po nalogu', 'columns' => ['Radni nalog', 'Proizvod', 'Količina', 'Minute', 'Fakturisano bez PDV-a (KM)',
                'Trošak prijema (KM)', 'Marža (KM)', 'Raspodjela troška'], 'rows' => $orderRows],
        ], 'scope' => [
            ['Profitabilnost', 'Proknjižene fakture 3910 i prijem 6100 za cijelu količinu, uz jednoznačnu vezu s narudžbom.'],
            ['Raspodjela', 'Trošak 6600 pripisuje se radniku gdje je veza pouzdana. Prihod i ostatak troška raspoređuju se prema minutama po nalogu.'],
            ['Ograničenja', 'Proizvodna marža prije knjižnih odobrenja bez veze sa stavkom fakture, stvarnih plaća i režije.'],
        ]];
    }

    private function sameQuantity($left, float $right): bool
    {
        return abs((float) $left - $right) < 0.0000005;
    }

    private function operationCosts($entries, $operationUse, float $cost): array
    {
        $workers = [];
        foreach ($entries->groupBy('anMoveItemQId') as $id => $line) {
            $value = (float) $line->first()->operation_cost;
            if (!$id || $operationUse[$id] !== 1 || $value <= 0) {
                return [];
            }
            $minutes = $line->sum('anTime');
            foreach ($line as $entry) {
                $worker = $entry->worker;
                $workers[$worker] = ($workers[$worker] ?? 0) + $value * ($entry->anTime / $minutes);
            }
        }

        return array_sum($workers) <= $cost + 0.000001 ? $workers : [];
    }
}
