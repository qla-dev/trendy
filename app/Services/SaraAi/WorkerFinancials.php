<?php

namespace App\Services\SaraAi;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WorkerFinancials
{
    public const DENIED = 'Nažalost, nemate dovoljno privilegija za ovo pitanje. Podaci o platama i maržama radnika dostupni su samo administratorima.';

    public static function allowed(): bool
    {
        $user = auth()->user();

        return $user && $user->isAdmin() && !$user->isAppleReviewer();
    }

    public static function denied(): array
    {
        return ['answer' => self::DENIED, 'sources' => [], 'suggestions' => [], 'charts' => []];
    }

    public static function topic(string $question): ?string
    {
        $text = strtolower(Str::ascii($question));
        $workers = preg_match('/\b(radni[kc]\w*|zaposlen\w*|uposlen\w*|djelatni[kc]\w*|osoblj\w*|ljudi|covjek\w*|worker\w*)\b/', $text);
        $payments = preg_match('/\b(kup\w*|klijent\w*|faktur\w*|racun\w*|dobavljac\w*)\b/', $text);
        if (preg_match('/\b(plat(?:a|u|om|ama)|plac(?:u|om|ama)|platn\w*\s+list\w*|payroll|salar(?:y|ies)|licn\w* primanj\w*)\b/', $text)
            || ((!$payments || $workers) && preg_match('/\b(plate|placa|place)\b/', $text))
            || ($workers && preg_match('/\b(netto|neto|brutto|bruto|primanj\w*|zarad\w*|plati)\b/', $text))) {
            return 'payroll';
        }

        $margin = $workers && preg_match('/\b(marz\w*|profit\w*|dobit\w*|margin\w*)\b/', $text);

        return ($margin || str_contains($text, 'worker_margin')) ? 'worker_margin' : null;
    }

    public function payroll(string $question): array
    {
        abort_unless(self::allowed(), 403);
        $reply = ['adminOnly' => true, 'sources' => [], 'suggestions' => [], 'charts' => []];
        $text = strtolower(Str::ascii(trim($question, " .?!\t\r\n")));
        $prompt = 'Prikaži spisak neto plata za posljednji knjiženi mjesec';
        $month = preg_match('/\b(20\d\d-(?:0[1-9]|1[0-2]))$/', $text, $match) ? $match[1] : null;
        $unspecified = !preg_match('/\b(za|od|do|u|iz|mjesec\w*|godin\w*|\d+)\b/', $text);
        if ((!$month && !$unspecified && $text !== strtolower(Str::ascii($prompt)))
            || (!$month && !preg_match('/\b(spisak|lista|listu|sve|svih|pregled)\b/', $text))
            || preg_match('/\b(brutto|bruto)\b/', $text)) {
            $reply['suggestions'][] = ['label' => 'Posljednji obračun', 'prompt' => $prompt];
            return $reply + ['answer' => 'Mogu prikazati spisak neto plata za jedan knjiženi mjesec. Napišite, na primjer, „Spisak neto plata za 2026-11“ ili odaberite posljednji obračun.'];
        }

        $db = DB::connection(config('services.work_order.target_connection') ?: 'work_order_target');
        $query = $db->table('tHR_SlryCalcSum as s')
            ->join('tHR_SlryPrep as h', 'h.acKey', '=', 's.acKey')
            ->where('s.acDocType', 'P000')->where('h.acPosted', 'T')->where('s.acValid', 'T');
        $month ??= (clone $query)->max('s.acPeriod');
        $rows = $query->where('s.acPeriod', $month)
            ->leftJoin('tHR_SlryCalcPrsn as p', function ($join) {
                $join->on('p.acKey', '=', 's.acKey')->on('p.acWorker', '=', 's.acWorker');
            })->orderBy('p.acSurname')->orderBy('p.acName')
            ->get(['s.acWorker', 'p.acName', 'p.acSurname', 's.anNet']);
        if (!$month || $rows->isEmpty()) {
            return $reply + ['answer' => 'Nema knjiženog obračuna plata za traženi period.'];
        }
        if ($rows->duplicatesStrict('acWorker')->isNotEmpty()
            || $rows->contains(fn ($row) => !is_numeric($row->anNet) || !$row->acName || !$row->acSurname)) {
            return $reply + ['answer' => 'Obračun za '.$month.' ima nepotpune ili ponovljene stavke. Provjerite ga u Pantheonu.'];
        }
        $table = "**Neto plate za $month**\n\n| Radnik | Neto plata (KM) |\n| --- | ---: |";
        foreach ($rows as $row) {
            $name = str_replace('|', '\\|', Str::squish($row->acName.' '.$row->acSurname));
            $table .= "\n| $name | ".number_format($row->anNet, 2, ',', '.').' |';
        }

        return $reply + ['answer' => $table, 'payrollMonth' => $month];
    }
}
