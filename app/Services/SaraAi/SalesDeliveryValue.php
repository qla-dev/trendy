<?php

namespace App\Services\SaraAi;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;

class SalesDeliveryValue
{
    public const CUSTOMER = "COALESCE(NULLIF(LTRIM(RTRIM(h.acConsignee)), ''), LTRIM(RTRIM(h.acReceiver)))";
    public const DEADLINE = 'COALESCE(i.adDeliveryDeadline, i.adDeliveryDate, h.adDeliveryDeadline, h.adDeliveryDate)';

    private const EXCHANGE = <<<'SQL'
        CROSS JOIN (SELECT TOP 1 acBankPrimarySufix AS bank,
            CASE acBankPrimaryPrefix WHEN 'M' THEN 0 WHEN 'B' THEN 1 ELSE 2 END AS rate_type
            FROM dbo.tPA_SysParam) settings
        OUTER APPLY dbo.fPA_Currency_Exchange(h.adDate, settings.bank, h.acCurrency,
            settings.rate_type, settings.bank, 'KM', settings.rate_type) fx
        SQL;

    public function byCustomer(ConnectionInterface $db, string $from, Carbon $end, string $search, int $top): array
    {
        $customer = self::CUSTOMER;
        $exchange = self::EXCHANGE;
        [$filter, $bindings] = $this->filters($from, $end, $search);

        // One header per order keeps the ranking and the net amounts on the same population.
        $rows = $db->select(<<<SQL
            WITH Orders AS (
                SELECT $customer AS kupac, h.anForPay - h.anVAT AS net,
                    CASE WHEN h.acCurrency = 'KM' THEN 1 ELSE NULLIF(fx.anRate, 0) END AS rate
                FROM dbo.tHE_Order h
                $exchange
                WHERE h.acDocType = '0110' AND h.adDate >= ? AND h.adDate < ? $filter
            )
            SELECT TOP 16 kupac, COUNT(*) AS broj, SUM(net * rate) AS ordered_km,
                SUM(CASE WHEN rate IS NULL AND net <> 0 THEN 1 ELSE 0 END) AS missing_rates
            FROM Orders
            GROUP BY kupac
            ORDER BY broj DESC, kupac
            SQL, $bindings);

        $selected = array_slice($rows, 0, $top);
        $total = array_sum(array_column($selected, 'ordered_km'));
        foreach ($selected as $row) {
            $row->broj = (int) $row->broj;
            $row->missing_rates = (int) $row->missing_rates;
            $row->ordered_km = round((float) $row->ordered_km, 2);
        }

        return [
            'rows' => $selected,
            'truncated' => count($rows) > $top,
            'returned_total_km' => round($total, 2),
            'missing_rates' => array_sum(array_column($selected, 'missing_rates')),
            'scope' => 'Sve narudžbe 0110 po datumu narudžbe, sortirane po broju narudžbi. Iznosi su bez PDV-a u KM po kursu na datum narudžbe. returned_total_km je zbir samo prikazanih kupaca.',
        ];
    }

    private function filters(string $from, Carbon $end, string $search): array
    {
        $bindings = [str_replace('-', '', $from), $end->format('Ymd')];
        if ($search === '') {
            return ['', $bindings];
        }

        return ['AND '.self::CUSTOMER.' = ?', [...$bindings, $search]];
    }

    public function build(ConnectionInterface $db, string $from, Carbon $end, string $search = ''): array
    {
        $deadline = self::DEADLINE;
        $exchange = self::EXCHANGE;
        [$filter, $bindings] = $this->filters($from, $end, $search);
        $totals = collect($db->select(<<<SQL
            WITH Lines AS (
                SELECT CONVERT(char(7), due.delivery_date, 120) AS period, h.acStatus,
                    i.anQty, i.anQtyDispDoc, i.anPVVATBase,
                    CASE WHEN h.acCurrency = 'KM' THEN 1 ELSE NULLIF(fx.anRate, 0) END AS rate
                FROM dbo.tHE_Order h
                JOIN dbo.tHE_OrderItem i ON i.acKey = h.acKey
                CROSS APPLY (VALUES ($deadline)) due(delivery_date)
                $exchange
                WHERE h.acDocType = '0110' AND h.acStatus IN ('2','E','Z')
                    AND due.delivery_date >= ? AND due.delivery_date < ? AND i.anQty > 0 $filter
            )
            SELECT period, SUM(anPVVATBase * rate) AS ordered_km,
                SUM(CASE WHEN acStatus = 'Z' OR anQtyDispDoc >= anQty THEN 0
                    WHEN COALESCE(anQtyDispDoc, 0) <= 0 THEN anPVVATBase * rate
                    ELSE anPVVATBase * rate * (anQty - anQtyDispDoc) / anQty END) AS pending_km,
                SUM(CASE WHEN rate IS NULL AND anPVVATBase <> 0 THEN 1 ELSE 0 END) AS missing_rates,
                COUNT(*) AS lines
            FROM Lines
            GROUP BY period
            SQL, $bindings))->keyBy('period');

        $rows = [];
        for ($month = Carbon::parse($from)->startOfMonth(); $month->lt($end); $month->addMonth()) {
            $period = $month->format('Y-m');
            $row = $totals->get($period);
            $rows[] = [
                'period' => $period,
                'ordered_km' => round((float) ($row->ordered_km ?? 0), 2),
                'pending_km' => round((float) ($row->pending_km ?? 0), 2),
                'missing_rates' => (int) ($row->missing_rates ?? 0),
                'lines' => (int) ($row->lines ?? 0),
            ];
        }

        return [
            'rows' => $rows,
            'scope' => 'Narudžbe 0110 po roku isporuke, bez PDV-a, u KM po kursu na datum narudžbe. Obuhvat čine potvrđene, ekspresne i zaključene narudžbe. Preostala vrijednost izuzima zaključene narudžbe. Polje lines broji sve pozicije, uključujući isporučene i buduće. Za kašnjenje koristi sales_overdue.',
        ];
    }
}
