<?php

namespace App\Services\SaraAi;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;

class SalesDeliveryValue
{
    public function build(ConnectionInterface $db, string $from, Carbon $end): array
    {
        $totals = collect($db->select(<<<'SQL'
            WITH Lines AS (
                SELECT CONVERT(char(7), due.delivery_date, 120) AS period, h.acStatus,
                    i.anQty, i.anQtyDispDoc, i.anPVVATBase,
                    CASE WHEN h.acCurrency = 'KM' THEN 1 ELSE NULLIF(fx.anRate, 0) END AS rate
                FROM dbo.tHE_Order h
                JOIN dbo.tHE_OrderItem i ON i.acKey = h.acKey
                CROSS APPLY (VALUES (COALESCE(i.adDeliveryDeadline, i.adDeliveryDate, h.adDeliveryDeadline, h.adDeliveryDate))) due(delivery_date)
                CROSS JOIN (SELECT TOP 1 acBankPrimarySufix AS bank,
                    CASE acBankPrimaryPrefix WHEN 'M' THEN 0 WHEN 'B' THEN 1 ELSE 2 END AS rate_type
                    FROM dbo.tPA_SysParam) settings
                OUTER APPLY dbo.fPA_Currency_Exchange(h.adDate, settings.bank, h.acCurrency,
                    settings.rate_type, settings.bank, 'KM', settings.rate_type) fx
                WHERE h.acDocType = '0110' AND h.acStatus IN ('2','E','Z')
                    AND due.delivery_date >= ? AND due.delivery_date < ? AND i.anQty > 0
            )
            SELECT period, SUM(anPVVATBase * rate) AS ordered_km,
                SUM(CASE WHEN acStatus = 'Z' OR anQtyDispDoc >= anQty THEN 0
                    WHEN COALESCE(anQtyDispDoc, 0) <= 0 THEN anPVVATBase * rate
                    ELSE anPVVATBase * rate * (anQty - anQtyDispDoc) / anQty END) AS pending_km,
                SUM(CASE WHEN rate IS NULL AND anPVVATBase <> 0 THEN 1 ELSE 0 END) AS missing_rates,
                COUNT(*) AS lines
            FROM Lines
            GROUP BY period
            SQL, [str_replace('-', '', $from), $end->format('Ymd')]))->keyBy('period');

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
            'scope' => 'Narudžbe 0110 po roku isporuke, bez PDV-a, u KM po kursu na datum narudžbe. Obuhvat: potvrđene, ekspresne i zaključene narudžbe. Preostala vrijednost prati količinu evidentiranu na otpremnim dokumentima i izuzima zaključene narudžbe.',
        ];
    }
}
