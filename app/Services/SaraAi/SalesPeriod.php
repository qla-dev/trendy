<?php

namespace App\Services\SaraAi;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class SalesPeriod
{
    /** Resolve only a single unambiguous period. Comparisons need separate tool calls. */
    public static function fromQuestion(string $question, CarbonImmutable $today): ?array
    {
        $text = strtolower(Str::ascii($question));
        if (preg_match('/\b(upored\w*|uspored\w*|poredjen\w*|razlik\w*|naspram|u odnosu|vs)\b/', $text)) {
            return null;
        }

        // The sales follow-up buttons carry the actual dates of the source report.
        if (preg_match_all('/\b\d{4}-\d{2}-\d{2}\b/', $text) === 2
            && preg_match('/\bod (\d{4}-\d{2}-\d{2}) do (\d{4}-\d{2}-\d{2})\b/', $text, $range)) {
            return ['from' => $range[1], 'to' => $range[2]];
        }

        if (preg_match_all('/\b(?:kvartal\w*|q\s*[1-4])\b/', $text) !== 1
            || preg_match_all('/\b20\d{2}\b/', $text) > 1
            || preg_match('/\b(?:od|do)\s+\d{1,2}[.\/-]\d{1,2}/', $text)) {
            return null;
        }

        if (preg_match('/\b(?:posljednj|poslednj|zadnj|prethodn|prosl)\w*\s+(?:zavrsen\w*|okoncan\w*)\s+kvartal\w*\b/', $text)) {
            $start = $today->startOfQuarter()->subQuarter();
            if (preg_match('/\b(20\d{2})\b/', $text, $year)) {
                if ((int) $year[1] > $start->year) {
                    return null;
                }
                if ((int) $year[1] < $start->year) {
                    $start = $today->setDate((int) $year[1], 10, 1);
                }
            }
        } elseif (preg_match('/\b(?:posljednj|poslednj|zadnj)\w*\s+kvartal\w*\s+(?:u\s+)?(20\d{2}|ove godine|tekuce godine)\b/', $text, $last)) {
            $year = is_numeric($last[1]) ? (int) $last[1] : $today->year;
            $start = $today->setDate($year, 10, 1);
        } elseif (preg_match('/\b(?:q\s*([1-4])|([1-4])\.?\s+kvartal\w*)[\s.\/-]+(20\d{2})\b/', $text, $quarter)) {
            $number = (int) ($quarter[1] ?: $quarter[2]);
            $start = $today->setDate((int) $quarter[3], 3 * $number - 2, 1);
        } elseif (preg_match('/\b(prv|drug|trec|cetvrt)\w*\s+kvartal\w*\s+(20\d{2})\b/', $text, $quarter)) {
            $month = ['prv' => 1, 'drug' => 4, 'trec' => 7, 'cetvrt' => 10][$quarter[1]];
            $start = $today->setDate((int) $quarter[2], $month, 1);
        } else {
            return null;
        }

        return ['from' => $start->toDateString(), 'to' => $start->endOfQuarter()->toDateString()];
    }

    public static function label(array $period, CarbonImmutable $today): string
    {
        $from = CarbonImmutable::parse($period['from'], $today->timezone)->locale('bs');
        $to = CarbonImmutable::parse($period['to'], $today->timezone)->locale('bs');
        $quarter = $from->isSameDay($from->startOfQuarter()) && $to->isSameDay($from->endOfQuarter());
        if (!$quarter) {
            return '**'.$from->format('d.m.Y.').' – '.$to->format('d.m.Y.').'**';
        }

        $months = $from->translatedFormat('F').'–'.$to->translatedFormat('F');
        $label = "**{$from->quarter}. kvartal {$from->year}. ($months)**";
        if ($today->betweenIncluded($from, $to->endOfDay())) {
            $label .= ' Kvartal je u toku. Stanje na '.$today->format('d.m.Y.');
        }

        return $label;
    }
}
