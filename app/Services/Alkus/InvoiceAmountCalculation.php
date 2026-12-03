<?php

namespace App\Services\Alkus;

class InvoiceAmountCalculation
{
    public static function historyTotals(array $draft): array
    {
        $net = self::amount($draft['net'] ?? null);
        $vat = self::amount($draft['vat'] ?? null);
        $lines = array_map(static fn ($line) => is_array($line) ? self::fill($line) : [], $draft['lines'] ?? []);

        return [
            'currency' => $draft['currency'] ?? null,
            'net' => $net,
            'total' => self::amount($draft['total'] ?? null),
            'expectedNet' => self::sumLines($lines, 'lineNet'),
            'expectedTotal' => self::sumLines($lines, 'lineGross') ?? ($net !== null && $vat !== null ? $net + $vat : null),
        ];
    }

    private static function amount(mixed $value): ?float
    {
        return is_numeric($value) && is_finite((float) $value) ? (float) $value : null;
    }

    private static function sumLines(array $lines, string $field): ?float
    {
        if ($lines === []) {
            return null;
        }

        $total = 0.0;
        foreach ($lines as $line) {
            $amount = self::amount($line[$field] ?? null);
            if ($amount === null) {
                return null;
            }
            $total += $amount;
        }

        return $total;
    }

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
