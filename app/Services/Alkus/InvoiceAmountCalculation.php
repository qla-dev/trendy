<?php

namespace App\Services\Alkus;

class InvoiceAmountCalculation
{
    public static function fill(array $line): array
    {
        $net = $line['lineNet'] ?? null;
        $gross = $line['lineGross'] ?? null;
        $rate = $line['vatPct'] ?? null;
        if ($net === null) {
            if (isset($line['quantity'], $line['unitPrice'], $line['discountPct'])) {
                $net = round($line['quantity'] * $line['unitPrice'] * (1 - $line['discountPct'] / 100), 4);
            } elseif ($gross !== null && $rate !== null && $rate >= 0) {
                $net = round($gross / (1 + $rate / 100), 2);
            }
            if ($net !== null) {
                $line['lineNet'] = $net;
                $line['lineNetCalculated'] = true;
            }
        }
        if ($gross === null && $net !== null && $rate !== null && $rate >= 0) {
            $line['lineGross'] = round($net * (1 + $rate / 100), 2);
            $line['lineGrossCalculated'] = true;
        }

        return $line;
    }
}
