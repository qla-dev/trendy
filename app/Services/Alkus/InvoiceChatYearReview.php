<?php

namespace App\Services\Alkus;

use Illuminate\Support\Collection;

class InvoiceChatYearReview
{
    public function __construct(private PantheonInvoices $pantheon)
    {
    }

    public function forQuestion(string $question, int $year): ?array
    {
        if (preg_match('/^uporedi iste mjesece posljednje dvije završene godine za nabavke po valuti(?:\. provjeri jesu li se vrhunci ponovili u oba perioda i navedi koliko su bili iznad mjesečnog prosjeka)?[.?!]?$/iu', $question)) {
            return $this->purchaseSeason($year - 1, $year);
        }

        $period = '(?:prošle (?:kalendarske )?godine|(?<year>(?:19|20)\d{2})\.? godine)';
        if (preg_match("/^uporedi dva polugodišta $period po tipu i valuti(?:\. pokaži je li promjena iznosa za plaćanje praćena istim smjerom promjene broja faktura)?[.?!]?$/iu", $question, $match)) {
            return $this->halfYears((int) (($match['year'] ?? '') ?: $year));
        }

        if (preg_match("/^(?:uporedi|prikaži) fakture po tipu i valuti za svaki mjesec {$period}[.?!]?$/iu", $question, $match)) {
            return $this->monthly((int) (($match['year'] ?? '') ?: $year));
        }

        return null;
    }

    private function purchaseSeason(int $firstYear, int $secondYear): array
    {
        $months = $this->pantheon->totals("$firstYear-01-01", ($secondYear + 1).'-01-01', '1000', '', true);
        if ($months->isEmpty()) {
            return ['answer' => "U Pantheonu nema faktura nabavke za $firstYear. i $secondYear. godinu."];
        }

        $labels = ['Jan', 'Feb', 'Mar', 'Apr', 'Maj', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dec'];
        $peaks = [];
        $rows = [];
        $charts = [];
        foreach ($months->groupBy(fn ($row) => trim((string) $row->acCurrency)) as $currency => $records) {
            $currency = (string) $currency;
            $byMonth = $records->keyBy('month');
            $first = $this->yearAmounts($byMonth, $firstYear);
            $second = $this->yearAmounts($byMonth, $secondYear);
            $firstPeak = $this->peak($first, $labels);
            $secondPeak = $this->peak($second, $labels);
            $repeated = array_intersect($firstPeak['months'], $secondPeak['months']);
            $peaks[] = [
                $currency ?: '—', $firstPeak['label'], $firstPeak['above'], $secondPeak['label'], $secondPeak['above'],
                !$firstPeak['months'] || !$secondPeak['months'] ? '—' : ($repeated ? implode(', ', $repeated) : 'Ne'),
            ];
            foreach ($labels as $index => $label) {
                $a = $first[$index];
                $b = $second[$index];
                $rows[] = [$label, $currency ?: '—', $this->money($a), $this->money($b),
                    $this->money($a !== null && $b !== null ? $b - $a : null)];
            }
            if ($currency !== '' && count($charts) < 2) {
                $charts[] = ['type' => 'line', 'title' => 'Sezona nabavke', 'unit' => $currency, 'labels' => $labels,
                    'series' => [['name' => (string) $firstYear, 'values' => $first], ['name' => (string) $secondYear, 'values' => $second]]];
            }
        }

        return [
            'answer' => "Poređenje nabavke za $firstYear. i $secondYear. godinu obuhvata iznose za plaćanje po valuti. "
                .'U godinama s evidentiranim fakturama mjeseci bez faktura računaju se kao nula. Za nedostajuće iznose prikazana je crtica.',
            'tables' => [...$this->tables($peaks, ['Valuta', "Vrhunac $firstYear", 'Iznad prosjeka', "Vrhunac $secondYear", 'Iznad prosjeka', 'Ponovljeni mjeseci']),
                ...$this->tables($rows, ['Mjesec', 'Valuta', (string) $firstYear, (string) $secondYear, 'Razlika'])],
            'charts' => $charts,
        ];
    }

    private function yearAmounts(Collection $byMonth, int $year): array
    {
        $hasInvoices = $byMonth->keys()->contains(fn ($month) => str_starts_with($month, "$year-"));

        return array_map(function ($month) use ($byMonth, $year, $hasInvoices) {
            if (!$hasInvoices) {
                return null;
            }
            $record = $byMonth->get(sprintf('%d-%02d', $year, $month));
            if ($record === null) {
                return 0;
            }

            return $record->payable !== null && (int) $record->payable_count === (int) $record->document_count
                ? round((float) $record->payable, 2) : null;
        }, range(1, 12));
    }

    private function peak(array $amounts, array $labels): array
    {
        if (in_array(null, $amounts, true)) {
            return ['months' => [], 'label' => '—', 'above' => '—'];
        }

        $peak = max($amounts);
        $average = array_sum($amounts) / count($amounts);
        $above = $peak - $average;
        $months = array_intersect_key($labels, array_filter($amounts, fn ($amount) => $amount == $peak));

        return ['months' => $months, 'label' => implode(', ', $months).' · '.$this->money($peak),
            'above' => $this->money($above).($average > 0 ? ' ('.$this->money($above / $average * 100).'%)' : '')];
    }

    private function halfYears(int $year): array
    {
        $first = $this->pantheon->totals("$year-01-01", "$year-07-01", null, '')->keyBy($this->groupKey(...));
        $second = $this->pantheon->totals("$year-07-01", ($year + 1).'-01-01', null, '')->keyBy($this->groupKey(...));
        $groups = $first->keys()->merge($second->keys())->unique()->sort();
        $rows = [];

        foreach ($groups as $group) {
            $h1 = $first->get($group);
            $h2 = $second->get($group);
            $record = $h1 ?? $h2;
            $currency = trim((string) $record->acCurrency);
            $count1 = (int) ($h1->document_count ?? 0);
            $count2 = (int) ($h2->document_count ?? 0);
            $amount1 = $h1 === null ? 0 : $h1->payable;
            $amount2 = $h2 === null ? 0 : $h2->payable;
            $direction = '—';
            if ($amount1 !== null && $amount2 !== null) {
                $amountChange = round((float) $amount2 - (float) $amount1, 2) <=> 0;
                $countChange = $count2 <=> $count1;
                $direction = $amountChange !== $countChange ? 'Ne' : ($amountChange === 0 ? 'Bez promjene' : 'Da');
            }
            $rows[] = [
                $this->type($record), $currency ?: '—', (string) $count1, (string) $count2,
                $this->money($amount1), $this->money($amount2), $direction,
            ];
        }

        return [
            'answer' => $rows === [] ? "U Pantheonu nema ulaznih faktura za $year. godinu."
                : "Tokom $year. godine prvi dio godine imao je {$first->sum('document_count')} ulaznih faktura, a drugi {$second->sum('document_count')}. Tabela poredi smjer promjene broja i iznosa po tipu i valuti.",
            'tables' => $this->tables($rows, ['Tip fakture', 'Valuta', 'Broj I–VI', 'Broj VII–XII', 'Za plaćanje I–VI', 'Za plaćanje VII–XII', 'Isti smjer']),
            'suggestions' => $this->suggestions($year, true),
        ];
    }

    private function monthly(int $year): array
    {
        $months = $this->pantheon->totals("$year-01-01", ($year + 1).'-01-01', null, '', true);
        $rows = $months->map(fn ($row) => [
            $row->month, $this->type($row), trim((string) $row->acCurrency) ?: '—',
            (string) $row->document_count, $this->money($row->input_vat), $this->money($row->payable),
        ])->all();
        $charts = [];
        $labels = array_map(fn ($month) => sprintf('%d-%02d', $year, $month), range(1, 12));
        foreach ($months->groupBy(fn ($row) => trim((string) $row->acCurrency)) as $currency => $records) {
            $series = [];
            foreach ($records->groupBy('acDocType') as $group) {
                $byMonth = $group->keyBy('month');
                $series[] = [
                    'name' => $this->type($group->first()),
                    'values' => array_map(fn ($label) => isset($byMonth[$label]->payable) ? (float) $byMonth[$label]->payable : null, $labels),
                ];
            }
            $charts[] = ['type' => 'line', 'title' => "Mjesečni iznos za plaćanje u $year.", 'unit' => (string) $currency, 'labels' => $labels, 'series' => $series];
            if (count($charts) === 2) break;
        }

        return [
            'answer' => $rows === [] ? "U Pantheonu nema ulaznih faktura za $year. godinu."
                : "Za $year. godinu pronađeno je {$months->sum('document_count')} ulaznih faktura. Iznosi i ulazni PDV prikazani su po mjesecu, tipu i valuti.",
            'tables' => $this->tables($rows, ['Mjesec', 'Tip fakture', 'Valuta', 'Broj faktura', 'Ulazni PDV', 'Za plaćanje']),
            'charts' => $charts,
            'suggestions' => $this->suggestions($year, false),
        ];
    }

    private function groupKey(object $row): string
    {
        return trim((string) $row->acDocType).'/'.trim((string) $row->acCurrency);
    }

    private function type(object $row): string
    {
        return PantheonInvoices::TYPES[trim((string) $row->acDocType)] ?? trim((string) $row->acDocType);
    }

    private function money(mixed $value): string
    {
        return $value === null ? '—' : number_format((float) $value, 2, ',', '.');
    }

    private function tables(array $rows, array $headers): array
    {
        return array_map(fn ($chunk) => ['title' => '', 'headers' => $headers, 'rows' => $chunk], array_chunk($rows, 40));
    }

    private function suggestions(int $year, bool $halfYears): array
    {
        $prompts = [
            $halfYears ? ['Mjesečni trend', "Prikaži fakture po tipu i valuti za svaki mjesec $year. godine."]
                : ['Poređenje polugodišta', "Uporedi dva polugodišta $year. godine po tipu i valuti."],
            ['Najveće odstupanje', "Koji mjesec $year. je najviše odstupao od mjesečnog prosjeka iznosa za plaćanje, po tipu i valuti?"],
            ['Koncentracija nabavke', "Uporedi udio vodeća tri dobavljača nabavke u dva polugodišta $year, odvojeno po valutama."],
            ['Utjecaj negativnih iznosa', "Koliko su negativni iznosi umanjili zbir pozitivnih iznosa u svakom polugodištu $year, po tipu i valuti?"],
        ];

        return array_map(fn ($pair) => ['label' => $pair[0], 'prompt' => $pair[1]], $prompts);
    }
}
