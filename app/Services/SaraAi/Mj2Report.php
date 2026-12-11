<?php

namespace App\Services\SaraAi;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class Mj2Report
{
    public const REPORTS = ['mj2', 'worker_margin'];

    public static function productFilter(?string $search): string
    {
        $search = trim($search ?? '');

        return preg_match('/^(?:(?:MJ|JM)\s*2|4B3)$/iD', $search) ? '' : $search;
    }

    public function build(string $report, string $from, string $to, string $search = ''): array
    {
        $connection = trim((string) config('services.work_order.target_connection')) ?: 'work_order_target';
        $db = DB::connection($connection);
        $cacheKey = 'sara-ai.mj2.v1.'.hash('sha256', json_encode([$db->getConfig('host'), $db->getDatabaseName(), $report, $from, $to, $search]));

        return Cache::store('file')->remember($cacheKey, now()->addMinutes(10), function () use ($db, $report, $from, $to, $search) {
            $binding = [str_replace('-', '', $from), Carbon::parse($to)->addDay()->format('Ymd'), $search, $search];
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
                'filename' => "MJ2_{$from}_{$to}.xlsx"];
        });
    }

    public function preview(string $report, array $result): string
    {
        if ($report === 'worker_margin') {
            $summary = $result['summary'];
            $percent = $summary['margin_percent'] === null ? '—' : $this->number($summary['margin_percent']).' %';

            return implode("\n", [
                '| Obračun | Vrijednost |', '| --- | ---: |',
                '| Radni nalozi | '.$summary['orders'].' |', '| Radnici | '.$summary['workers'].' |',
                '| Fakturisano bez PDV-a (KM) | '.$this->number($summary['revenue']).' |',
                '| Trošak proizvodnje (KM) | '.$this->number($summary['cost']).' |',
                '| Proizvodna marža (KM) | '.$this->number($summary['margin']).' |',
                '| Proizvodna marža (%) | '.$percent.' |',
                '', 'Marža je prikazana prije neraspoređenih knjižnih odobrenja, stvarnih plaća i režije. Raspodjela po radniku i nalogu je u Excelu.',
            ]);
        }

        $rows = $result['sheets'][0]['rows'];
        if ($rows === []) {
            return 'Za odabrani period i proizvod nema zaključenih naloga s prijemom za MJ2.';
        }
        $lines = ['| Šifra | Izrađeno | Proizvedeno MJ2 | Izrada (KM) | Prodaja po narudžbi (KM) | Razlika (KM) |',
            '| --- | ---: | ---: | ---: | ---: | ---: |'];
        foreach (array_slice($rows, 0, 5) as [$code, , $cost, $sales, $margin, $quantity, $unit, $quantityMj2, $unitMj2]) {
            $primary = $this->number($quantity, 6).' '.$this->inlineText((string) $unit);
            $secondary = $quantityMj2 === null ? '—' : $this->number($quantityMj2, 6).' '.$this->inlineText($unitMj2);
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

    private function inlineText(string $value): string
    {
        return preg_replace_callback('/[[:punct:]]/', static fn ($match) => '&#'.ord($match[0]).';',
            trim(str_replace(["\r", "\n"], ' ', $value)));
    }

    private function products(ConnectionInterface $db, array $binding): array
    {
        return $db->select(<<<'SQL'
            WITH Orders AS (
                SELECT w.acKey, w.acIdent, w.acLnkKey, w.anLnkNo
                FROM dbo.tHF_WOEx w
                WHERE w.adDate >= ? AND w.adDate < ? AND w.acDocType IN ('6000','6001')
                    AND w.acStatusMF IN ('F','I','Z') AND (? = '' OR w.acIdent = ?)
            ), Documents AS (
                SELECT DISTINCT w.acKey, l.acKey AS document_key, l.acType
                FROM Orders w JOIN dbo.tHF_LinkMoveWOEx l ON l.acLnkKey = w.acKey
                WHERE l.acType IN ('M','P')
            ), Amounts AS (
                SELECT d.acKey,
                    SUM(CASE WHEN d.acType = 'M' THEN i.anQty ELSE 0 END) AS quantity,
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
                WHERE m.adDate < ? AND (d.acType = 'P' OR (m.acDocType = '6100' AND m.acReceiverStock = 'Y'))
                GROUP BY d.acKey
            )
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
            SQL, [...$binding, $binding[1]]);
    }
}
