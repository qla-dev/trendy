<?php

namespace App\Services\Alkus;

class InvoiceChatYearReview
{
    public function __construct(private PantheonInvoices $pantheon)
    {
    }

    public function forQuestion(string $question, int $year): ?array
    {
        $period = '(?:prošle (?:kalendarske )?godine|(?<year>(?:19|20)\d{2})\.? godine)';
        if (preg_match("/^uporedi dva polugodišta $period po tipu i valuti(?:\. pokaži je li promjena iznosa za plaćanje praćena istim smjerom promjene broja faktura)?[.?!]?$/iu", $question, $match)) {
            return $this->halfYears((int) (($match['year'] ?? '') ?: $year));
        }

        if (preg_match("/^(?:uporedi|prikaži) fakture po tipu i valuti za svaki mjesec {$period}[.?!]?$/iu", $question, $match)) {
            return $this->monthly((int) (($match['year'] ?? '') ?: $year));
        }

        return null;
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
