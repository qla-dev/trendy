<?php

namespace App\Services\SaraAi;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class Mj2Report
{
    public const REPORTS = ['mj2', 'a2i', 'worker_activity', 'worker_margin'];

    public static function productFilter(?string $search): string
    {
        $search = trim($search ?? '');

        return preg_match('/^(?:(?:MJ|JM)\s*2|4B3|A2I|Postkalkulacija\s*-\s*Lejla)$/iuD', $search) ? '' : $search;
    }

    public function build(string $report, string $from, string $to, string $search = ''): array
    {
        abort_if($report === 'worker_margin' && !WorkerFinancials::allowed(), 403, WorkerFinancials::DENIED);
        $connection = trim((string) config('services.work_order.target_connection')) ?: 'work_order_target';
        $db = DB::connection($connection);
        $cacheKey = 'sara-ai.mj2.v3.'.hash('sha256', json_encode([$db->getConfig('host'), $db->getDatabaseName(), $report, $from, $to, $search]));

        return Cache::store('file')->remember($cacheKey, now()->addMinutes(10), function () use ($db, $report, $from, $to, $search) {
            $binding = [str_replace('-', '', $from), Carbon::parse($to)->addDay()->format('Ymd'), $search, $search];
            if ($report === 'a2i' || $report === 'worker_activity') {
                return $this->detailReport($db, $report, $from, $to, $binding);
            }

            $products = $this->products($db, $binding);
            $sheets = [['name' => 'MJ2', 'columns' => ['Šifra', 'Naziv', 'Izrada (KM)', 'Prodaja po narudžbi (KM)', 'Razlika (KM)', 'Izrađeno', 'MJ', 'Proizvedeno MJ2', 'MJ2'],
                'rows' => array_map(fn ($product) => [$product->product, trim($product->name), round((float) $product->cost, 2),
                    round((float) $product->sales, 2), round((float) $product->sales - (float) $product->cost, 2),
                    (float) $product->quantity, $product->unit, $product->quantity_mj2 === null ? null : (float) $product->quantity_mj2, $product->unit_mj2], $products)]];

            $margin = $report === 'worker_margin' ? (new WorkerMargin())->calculate($db, $binding) : null;
            if ($margin !== null) {
                $sheets = array_merge($sheets, $margin['sheets']);
            }
            $sheets[] = ['name' => 'Obuhvat', 'columns' => ['Stavka', 'Vrijednost'], 'rows' => [
                ['Period otvaranja radnih naloga', "$from – $to"], ['Proizvod', $search === '' ? 'Svi proizvodi' : $search],
                ['MJ2', 'Zaključeni nalozi s prijemom 6100 do kraja perioda. Prodajna cijena iz narudžbe s rabatom. Trošak iz povezanih utrošaka. Valuta KM.'],
                ['Druga jedinica mjere', 'Količina podijeljena konverterom iz šifranta. Prazno polje znači da druga jedinica ili konverter nedostaju.'],
                ...($margin['scope'] ?? []),
            ]];

            return ['sheets' => $sheets, 'summary' => $margin['summary'] ?? ['products' => count($products)],
                'filename' => ($report === 'worker_margin' ? 'Marza_po_radniku' : 'MJ2')."_{$from}_{$to}.xlsx"];
        });
    }

    public function preview(string $report, array $result): string
    {
        if ($report === 'worker_margin') {
            $summary = $result['summary'];
            $percent = $summary['margin_percent'] === null ? '—' : $this->number($summary['margin_percent']).' %';

            $totals = implode("\n", [
                '| Obračun | Vrijednost |', '| --- | ---: |',
                '| Radni nalozi | '.$summary['orders'].' |', '| Radnici | '.$summary['workers'].' |',
                '| Fakturisano bez PDV-a (KM) | '.$this->number($summary['revenue']).' |',
                '| Trošak proizvodnje (KM) | '.$this->number($summary['cost']).' |',
                '| Proizvodna marža (KM) | '.$this->number($summary['margin']).' |',
                '| Proizvodna marža (%) | '.$percent.' |',
                '', 'Marža je prikazana prije neraspoređenih knjižnih odobrenja, stvarnih plaća i režije.',
            ]);

            return $this->table($result['sheets'][1], null, 'Nema obračunate marže po radniku.')."\n\n".$totals;
        }

        if ($report === 'worker_activity') {
            return $this->table($result['sheets'][0], 25, 'Nema evidentiranih minuta rada za odabrani obuhvat.');
        }

        if ($report === 'a2i') {
            $preview = $this->table($result['sheets'][0], 5, 'Nema zaključenih naloga s prijemom za A2I.');
            if ($result['summary']['orders'] > 0) {
                $totals = $result['summary'];
                $preview .= "\n\nUkupno: izrada ".$this->number($totals['cost']).' KM, prodaja '
                    .$this->number($totals['sales']).' KM, razlika '.$this->number($totals['margin']).' KM.';
                $preview .= "\n\n".$this->table($result['sheets'][1], 25, 'Nema evidentiranih radnika u ovom izvještaju.');
            }

            return $preview;
        }

        $rows = $result['sheets'][0]['rows'];
        if ($rows === []) {
            return 'Za odabrani period i proizvod nema zaključenih naloga s prijemom za MJ2.';
        }
        $lines = ['| Šifra | Izrađeno | Proizvedeno MJ2 | Izrada (KM) | Prodaja po narudžbi (KM) | Razlika (KM) |',
            '| --- | ---: | ---: | ---: | ---: | ---: |'];
        foreach (array_slice($rows, 0, 5) as [$code, , $cost, $sales, $margin, $quantity, $unit, $quantityMj2, $unitMj2]) {
            $primary = $this->number($quantity, 6).' '.$this->inlineText((string) $unit);
            $secondary = $quantityMj2 === null ? '—' : $this->number($quantityMj2, 6).' '.$this->inlineText((string) $unitMj2);
            $lines[] = '| '.$this->inlineText($code).' | '.implode(' | ', [$primary, $secondary, $this->number($cost),
                $this->number($sales), $this->number($margin)]).' |';
        }
        if (count($rows) > 5) {
            $lines[] = "\nPrvih 5 od ".count($rows).' proizvoda. Potpuni ispis je u Excelu.';
        }

        return implode("\n", $lines);
    }

    private function number(float $value, int $decimals = 2): string
    {
        $formatted = number_format($value, $decimals, ',', '.');

        return $decimals === 2 ? $formatted : rtrim(rtrim($formatted, '0'), ',');
    }

    public function inlineText(string $value): string
    {
        return preg_replace_callback('/[[:punct:]]/', static fn ($match) => '&#'.ord($match[0]).';',
            trim(str_replace(["\r", "\n"], ' ', $value)));
    }

    private function table(array $sheet, ?int $limit, string $empty): string
    {
        $rows = $sheet['rows'];
        if ($rows === []) {
            return $empty;
        }

        $lines = ['| '.implode(' | ', $sheet['columns']).' |', '|'.str_repeat(' --- |', count($sheet['columns']))];
        foreach (array_slice($rows, 0, $limit) as $row) {
            $cells = array_map(fn ($value) => match (true) {
                $value === null => '—',
                is_float($value) => $this->number($value),
                default => $this->inlineText((string) $value),
            }, $row);
            $lines[] = '| '.implode(' | ', $cells).' |';
        }
        if ($limit !== null && count($rows) > $limit) {
            $lines[] = "\nPrikazano $limit od ".count($rows).' redova. Potpuni ispis je u Excelu.';
        }

        return implode("\n", $lines);
    }

    private function detailReport(ConnectionInterface $db, string $report, string $from, string $to, array $binding): array
    {
        $a2i = $report === 'a2i';
        $sheets = [];
        $summary = [];
        if ($a2i) {
            $orders = $db->select($this->calculationSql().' '.<<<'SQL'
                SELECT RTRIM(w.acKeyView) AS work_order, RTRIM(w.acIdent) AS product, RTRIM(s.acName) AS name,
                    a.quantity, RTRIM(s.acUM) AS unit,
                    CASE WHEN s.anUMToUM2 > 0 THEN a.quantity / s.anUMToUM2 END AS quantity_mj2,
                    NULLIF(RTRIM(s.acUM2),'') AS unit_mj2,
                    a.cost, a.quantity * p.anPrice AS sales
                FROM Orders w
                JOIN Amounts a ON a.acKey = w.acKey AND a.quantity > 0
                JOIN dbo.tHE_SetItem s ON s.acIdent = w.acIdent
                CROSS APPLY dbo.fHF_PostCalcGetSalePrice_ITF(w.acIdent,w.anLnkNo,w.acLnkKey,'KM',0,1) p
                ORDER BY a.quantity * p.anPrice - a.cost DESC, w.acKey
                SQL, [...$binding, 1, $binding[1]]);
            $cost = array_sum(array_column($orders, 'cost'));
            $sales = array_sum(array_column($orders, 'sales'));
            $summary = ['orders' => count($orders), 'cost' => round($cost, 2), 'sales' => round($sales, 2), 'margin' => round($sales - $cost, 2)];
            $sheets[] = ['name' => 'A2I', 'columns' => ['Radni nalog', 'Šifra', 'Naziv', 'Izrađeno', 'MJ', 'Proizvedeno MJ2', 'MJ2', 'Izrada (KM)', 'Prodaja (KM)', 'Razlika (KM)'],
                'rows' => array_map(fn ($row) => [$row->work_order, $row->product, $row->name, (float) $row->quantity, $row->unit,
                    $row->quantity_mj2 === null ? null : (float) $row->quantity_mj2, $row->unit_mj2,
                    round((float) $row->cost, 2), round((float) $row->sales, 2), round($row->sales - $row->cost, 2)], $orders)];
        }

        $workers = $this->workerRows($db, $binding, $a2i);
        $sheets[] = ['name' => 'Evidencija rada', 'columns' => ['Radni nalog', 'Šifra proizvoda', 'Radnik', 'Minute'],
            'rows' => array_map(fn ($row) => [$row->work_order, $row->product, $row->worker_name ?: ($row->worker ?: 'Neraspoređeno'),
                (float) $row->minutes], $workers)];
        $sheets[] = ['name' => 'Obuhvat', 'columns' => ['Stavka', 'Vrijednost'], 'rows' => [
            ['Period otvaranja radnih naloga', "$from – $to"],
            ['Filter', $binding[2] === '' ? 'Svi proizvodi' : $binding[2]],
            ['Metoda', $a2i
                ? 'Zaključeni nalozi s prijemom do kraja perioda. Izrada iz povezanih utrošaka. Izrađeno uključuje evidentirani otpad i kalo prema postavkama proizvodnje. Radnici i minute iz evidencije rada na tim nalozima.'
                : 'Pozitivne evidentirane minute do kraja perioda na neotkazanim radnim nalozima. Imena iz šifranta radnika.'],
        ]];
        $summary['worker_entries'] = count($workers);
        $summary['workers'] = count(array_unique(array_filter(array_column($workers, 'worker'), fn ($code) => $code !== null && $code !== '')));
        $filename = $a2i ? 'A2I' : 'Evidencija_rada';

        return ['sheets' => $sheets, 'summary' => $summary, 'filename' => "{$filename}_{$from}_{$to}.xlsx"];
    }

    private function workerRows(ConnectionInterface $db, array $binding, bool $a2i): array
    {
        if ($a2i) {
            $orders = $this->calculationSql();
            $cohort = 'Orders w JOIN Amounts a ON a.acKey = w.acKey AND a.quantity > 0';
            $work = 'JOIN dbo.vHF_WOExItemWork x ON x.acKey = w.acKey';
            $binding = [...$binding, 1, $binding[1]];
        } else {
            $key = PantheonReports::workOrderKey($binding[2]);
            $orders = <<<'SQL'
                WITH Orders AS (
                    SELECT acKey, acKeyView, acIdent FROM dbo.tHF_WOEx
                    WHERE adDate >= ? AND adDate < ? AND acDocType IN ('6000','6001')
                        AND acStatusMF <> 'C' AND (? = '' OR acIdent = ? OR acKey = ?)
                )
                SQL;
            $cohort = 'Orders w';
            $work = 'JOIN dbo.tHF_WOExItem i ON i.acKey = w.acKey JOIN dbo.tHF_WOExItemWork x ON x.anWOExItemQid = i.anQId';
            $binding[] = $key;
        }

        return $db->select("$orders ".<<<SQL
            SELECT RTRIM(w.acKeyView) AS work_order, RTRIM(w.acIdent) AS product,
                LTRIM(RTRIM(x.acWorker)) AS worker,
                LTRIM(RTRIM(CONCAT(MAX(p.acName), ' ', MAX(p.acSurname)))) AS worker_name,
                SUM(x.anTime) AS minutes
            FROM $cohort
            $work
            LEFT JOIN dbo.tHR_Prsn p ON p.acWorker = x.acWorker
            WHERE x.adDate < ? AND x.anTime > 0
            GROUP BY w.acKey, w.acKeyView, w.acIdent, LTRIM(RTRIM(x.acWorker))
            ORDER BY w.acKey, minutes DESC, worker
            SQL, [...$binding, $binding[1]]);
    }

    private function calculationSql(): string
    {
        return <<<'SQL'
            WITH Orders AS (
                SELECT w.acKey, w.acKeyView, w.acIdent, w.acLnkKey, w.anLnkNo
                FROM dbo.tHF_WOEx w
                WHERE w.adDate >= ? AND w.adDate < ? AND w.acDocType IN ('6000','6001')
                    AND w.acStatusMF IN ('F','I','Z') AND (? = '' OR w.acIdent = ?)
            ), Documents AS (
                SELECT DISTINCT w.acKey, l.acKey AS document_key, l.acType
                FROM Orders w JOIN dbo.tHF_LinkMoveWOEx l ON l.acLnkKey = w.acKey
                WHERE l.acType IN ('M','P','O')
            ), ReportOptions AS (
                SELECT CAST(? AS bit) AS include_scrap
            ), Amounts AS (
                SELECT d.acKey,
                    SUM(CASE WHEN d.acType = 'M' AND m.acDocType = '6100' THEN i.anQty
                        WHEN m.acDocType = '7100' AND d.acType IN ('M','O') THEN i.anQty ELSE 0 END) AS quantity,
                    SUM(CASE WHEN d.acType = 'P' AND i.acIdent <> w.acIdent
                        THEN i.anWOPrice * i.anQty * fx.anRate ELSE 0 END) AS cost
                FROM Documents d
                JOIN Orders w ON w.acKey = d.acKey
                JOIN dbo.tHE_Move m ON m.acKey = d.document_key
                JOIN dbo.tHE_MoveItem i ON i.acKey = m.acKey
                CROSS JOIN (SELECT TOP 1 acBankPrimarySufix AS bank,
                    CASE acBankPrimaryPrefix WHEN 'M' THEN 0 WHEN 'B' THEN 1 ELSE 2 END AS rate_type FROM dbo.tPA_SysParam) settings
                CROSS APPLY dbo.fPA_Currency_Exchange(m.adDate, settings.bank, m.acCurrency, settings.rate_type,
                    settings.bank, 'KM', settings.rate_type) fx
                CROSS JOIN ReportOptions options
                CROSS JOIN (SELECT TOP 1 acPrStUseScrap, acPrStUseWaste FROM dbo.tHF_SetParam) production
                WHERE m.adDate < ? AND (d.acType = 'P' OR (m.acReceiverStock = 'Y' AND (
                    (m.acDocType = '6100' AND d.acType = 'M') OR
                    (options.include_scrap = 1 AND m.acDocType = '7100' AND
                        (d.acType = 'M' AND production.acPrStUseScrap = 'D' OR d.acType = 'O' AND production.acPrStUseWaste = 'D'))
                )))
                GROUP BY d.acKey
            )
            SQL;
    }

    private function products(ConnectionInterface $db, array $binding): array
    {
        return $db->select($this->calculationSql().' '.<<<'SQL'
            SELECT RTRIM(w.acIdent) AS product, RTRIM(s.acName) AS name, NULLIF(RTRIM(s.acUM),'') AS unit,
                NULLIF(RTRIM(s.acUM2),'') AS unit_mj2, SUM(a.quantity) AS quantity,
                CASE WHEN NULLIF(RTRIM(s.acUM2),'') IS NOT NULL AND s.anUMToUM2 > 0
                    THEN SUM(a.quantity) / s.anUMToUM2 END AS quantity_mj2,
                SUM(a.cost) AS cost, SUM(a.quantity * p.anPrice) AS sales
            FROM Orders w
            JOIN Amounts a ON a.acKey = w.acKey AND a.quantity > 0
            JOIN dbo.tHE_SetItem s ON s.acIdent = w.acIdent
            CROSS APPLY dbo.fHF_PostCalcGetSalePrice_ITF(w.acIdent,w.anLnkNo,w.acLnkKey,'KM',0,1) p
            GROUP BY w.acIdent,s.acName,s.acUM,s.acUM2,s.anUMToUM2
            ORDER BY w.acIdent
            SQL, [...$binding, 0, $binding[1]]);
    }
}
