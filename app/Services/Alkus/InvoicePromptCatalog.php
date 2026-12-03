<?php

namespace App\Services\Alkus;

use Illuminate\Support\Str;

class InvoicePromptCatalog
{
    public static function profiles(): array
    {
        return json_decode(file_get_contents(resource_path('alkus/invoice-optimizations.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    public static function instructions(?string $selection): string
    {
        $blocks = [];
        foreach (self::eligible($selection) as $profile) {
            $names = implode(', ', $profile['aliases']);
            $blocks[] = "Primijeni samo kad je stvarni izdavalac {$profile['supplier']} ($names):\n- "
                .implode("\n- ", $profile['rules']);
        }

        return $blocks === [] ? '' : "\n\nOptimizacije prompta po izdavaocu fakture:\n"
            ."Prvo odredi stvarnog izdavaoca iz zaglavlja, razlikuj ga od kupca, proizvođača artikla i drugog papira na fotografiji. "
            ."Primijeni najviše jednu odgovarajuću grupu uputa. Ako izdavaoca ne možeš prepoznati ili se nijedna grupa ne podudara, koristi opće upute i zabilježi nejasnoću kada je potrebno. "
            ."Upute opisuju raspored i značenje polja, a vrijednosti uvijek pročitaj iz trenutnog dokumenta.\n\n"
            .implode("\n\n", $blocks);
    }

    public static function matchedProfile(?string $supplier, ?string $selection): ?string
    {
        return self::findProfile($supplier ?? '', self::eligible($selection));
    }

    public static function findProfile(string $supplier, array $profiles): ?string
    {
        $issuer = self::normalize($supplier);
        foreach ($profiles as $id => $profile) {
            foreach ($profile['aliases'] as $alias) {
                $normalized = self::normalize($alias);
                if ($issuer === $normalized || str_starts_with($issuer, $normalized.' ')) {
                    return $id;
                }
            }
        }

        return null;
    }

    private static function eligible(?string $selection): array
    {
        $profiles = self::profiles();

        return $selection === null ? $profiles : array_intersect_key($profiles, [$selection => true]);
    }

    private static function normalize(string $value): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii($value))));
    }
}
