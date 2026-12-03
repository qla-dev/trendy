<?php

namespace App\Services\Alkus;

use App\Models\Product;
use Illuminate\Database\Connection;
use Illuminate\Validation\ValidationException;

class PantheonInvoiceArticles
{
    private const ITEM_CODE_PREFIX = 'MAT';

    public function __construct(private PantheonInvoices $pantheon)
    {
    }

    public function check(array $lines, ?Connection $db = null): array
    {
        return $this->matchNames($db ?? $this->pantheon->db(), $lines);
    }

    public function search(string $query, int $page): array
    {
        $search = $this->normalizeName($query);
        $articleSearch = $this->normalizeDiameter($search);
        $terms = array_unique(preg_split('/[^\p{L}\p{N}]+/u', $articleSearch, -1, PREG_SPLIT_NO_EMPTY));
        $items = $this->pantheon->db()->table('dbo.tHE_SetItem')->whereNotNull('acName')
            ->orderBy('acName')->orderBy('acIdent')->get(['acIdent', 'acName', 'acUM']);
        $ranked = [];
        foreach ($items as $row) {
            $code = trim($row->acIdent);
            $name = trim($row->acName);
            if ($name === '') {
                continue;
            }
            $normalized = $this->normalizeName($name);
            $articleName = $this->normalizeDiameter($normalized);
            $itemCode = $this->normalizeName($code);
            $score = count(array_filter($terms, fn ($term) => str_contains($articleName, $term)));
            if ($search === $normalized || $search === $itemCode) {
                $score += count($terms) + 4;
            } elseif ($articleSearch === $articleName) {
                $score += count($terms) + 3;
            } elseif ($search !== '' && (str_contains($articleName, $articleSearch) || str_starts_with($itemCode, $search))) {
                $score += count($terms) + 1;
            }
            if ($search === '' || $score > 0) {
                $ranked[] = ['score' => $score, 'id' => $code, 'name' => $name, 'unit' => trim((string) $row->acUM)];
            }
        }
        usort($ranked, fn ($left, $right) => $right['score'] <=> $left['score']);
        $offset = ($page - 1) * 25;

        return [
            'articles' => array_map(fn ($item) => array_diff_key($item, ['score' => true]), array_slice($ranked, $offset, 25)),
            'page' => $page,
            'hasMore' => count($ranked) > $offset + 25,
        ];
    }

    public function canCreate(): bool
    {
        return $this->pantheon->db()->getDatabaseName() === PantheonInvoices::TEST_DATABASE;
    }

    public function create(array $lines, ?callable $progress = null): array
    {
        abort_unless($this->canCreate(), 403, 'Upis artikala je dostupan samo u Alkus testnoj bazi.');
        $db = $this->pantheon->db();
        abort_unless($db->selectOne('SELECT DB_NAME() AS db')->db === PantheonInvoices::TEST_DATABASE, 403);

        return $db->transaction(function () use ($db, $lines, $progress) {
            $lock = $db->selectOne(
                "DECLARE @result int; EXEC @result = sys.sp_getapplock
                @Resource = 'alkus-invoice-articles', @LockMode = 'Exclusive',
                @LockOwner = 'Transaction', @LockTimeout = 10000; SELECT @result AS result;"
            );
            abort_if(!$lock || (int) $lock->result < 0, 503, 'Pantheon katalog je zauzet. Pokušaj ponovo.');

            $matches = $this->matchNames($db, $lines);
            if ($matches['missing'] === []) {
                return $matches;
            }
            if ($matches['ambiguous'] !== []) {
                $this->invalid($matches['ambiguous'][0], 'Naziv odgovara više artikala. Unesi puni Pantheon naziv.');
            }

            $items = [];
            $units = $db->table('dbo.tHE_SetUM')->pluck('acUM')
                ->mapWithKeys(fn ($unit) => [$this->normalizeName($unit) => trim($unit)]);
            foreach ($matches['missing'] as $index) {
                $line = $lines[$index];
                $name = trim((string) ($line['name'] ?? ''));
                $unit = $units->get($this->normalizeName($line['unit'] ?? ''));
                if ($name === '' || mb_strlen($name) > 80) {
                    $this->invalid($index, 'Unesi naziv do 80 znakova.');
                }
                if (!$unit) {
                    $this->invalid($index, 'Unesi jedinicu mjere iz Pantheon kataloga.');
                }
                $vat = $line['vatPct'] ?? null;
                if ($vat === null || !in_array((float) $vat, [0.0, 17.0], true)) {
                    $this->invalid($index, 'Unesi PDV od 0% ili 17%.');
                }
                $key = $this->normalizeDiameter($this->normalizeName($name));
                $item = [
                    'product_name' => $name, 'product_um' => $unit, 'product_set' => '101',
                    'vat_code' => (float) $vat === 0.0 ? 'NN' : 'P1', 'vat_rate' => (float) $vat,
                ];
                if (isset($items[$key])) {
                    if ($items[$key]['product_um'] !== $unit || $items[$key]['vat_rate'] !== (float) $vat) {
                        $this->invalid($index, 'Isti naziv ima različitu jedinicu mjere ili PDV.');
                    }
                    continue;
                }
                $items[$key] = $item;
            }

            $sequence = $db->selectOne("
                SELECT MAX(TRY_CONVERT(bigint, SUBSTRING(RTRIM(acIdent), 4, 13))) AS last_number
                FROM dbo.tHE_SetItem WITH (UPDLOCK, HOLDLOCK)
                WHERE acIdent LIKE 'MAT[0-9][0-9][0-9][0-9][0-9]%'
                    AND SUBSTRING(RTRIM(acIdent), 4, 13) NOT LIKE '%[^0-9]%'
            ");
            $next = (int) ($sequence->last_number ?? 0);
            $createdCodes = [];
            $total = count($items);
            if ($progress !== null) {
                $progress(0, $total);
            }
            foreach ($items as $item) {
                $code = self::ITEM_CODE_PREFIX.str_pad((string) ++$next, 5, '0', STR_PAD_LEFT);
                $result = Product::ensureCatalogProduct($item + ['product_code' => $code], null, $db);
                abort_unless($result['created'], 409, 'Pantheon šifra je u međuvremenu zauzeta. Pokušaj ponovo.');
                $createdCodes[] = $code;
                if ($progress !== null) {
                    $progress(count($createdCodes), $total);
                }
            }

            return $this->matchNames($db, $lines) + ['createdCodes' => $createdCodes];
        });
    }

    private function matchNames(Connection $db, array $lines): array
    {
        $exact = [];
        $unqualified = [];
        $diameterAliases = [];
        foreach ($db->table('dbo.tHE_SetItem')->whereNotNull('acName')->get(['acIdent', 'acName']) as $item) {
            $name = $this->normalizeName($item->acName);
            if ($name === '') {
                continue;
            }
            $code = trim($item->acIdent);
            $exact[$name][] = $code;
            $diameterAliases[$this->normalizeDiameter($name)][] = $code;
            // Pantheon appends supplier names in parentheses. Keep dimensions and other numeric qualifiers.
            $base = preg_replace('/\s+\([\p{L}\p{M} .\'’&-]+\)$/u', '', $name);
            if ($base !== $name) {
                $unqualified[$base][] = $code;
                $diameterAliases[$this->normalizeDiameter($base)][] = $code;
            }
        }

        $codes = [];
        $missing = [];
        $missingNames = [];
        $ambiguous = [];
        foreach ($lines as $index => $line) {
            $name = $this->normalizeName($line['name'] ?? '');
            $diameterName = $this->normalizeDiameter($name);
            $candidates = $exact[$name] ?? $unqualified[$name] ?? $diameterAliases[$diameterName] ?? [];
            $selected = trim((string) ($line['pantheonCode'] ?? ''));
            if ($selected !== '' && in_array($selected, $exact[$name] ?? [], true)) {
                $candidates = [$selected];
            }
            if (count($candidates) === 1) {
                $codes[] = $candidates[0];
                continue;
            }
            $codes[] = null;
            $missing[] = $index;
            $missingNames[$name === '' ? "row:$index" : "name:$diameterName"] = true;
            if (count($candidates) > 1) {
                $ambiguous[] = $index;
            }
        }

        return ['codes' => $codes, 'missing' => $missing, 'missingCount' => count($missingNames), 'ambiguous' => $ambiguous];
    }

    private function normalizeName(?string $value): string
    {
        $name = mb_strtolower((string) $value);
        $name = preg_replace('/[\p{Pd}−]/u', '-', $name) ?? $name;
        $name = preg_replace('/\s+/u', ' ', $name) ?? $name;

        return trim(preg_replace('/\s*([-,\/:])\s*/u', '$1', $name) ?? $name);
    }

    private function normalizeDiameter(string $name): string
    {
        $name = preg_replace('/(?<![\p{L}\p{N}])(?:fi|[ø⌀φϕ])\s*(?=[0-9])/u', 'fi', $name) ?? $name;

        // Pantheon can omit the millimetre suffix from a diameter–thickness pair.
        return preg_replace('/(?<![\p{L}\p{N}])(fi[0-9]+(?:[.,][0-9]+)?-[0-9]+(?:[.,][0-9]+)?)\s*mm(?![\p{L}\p{N}])/u', '$1', $name) ?? $name;
    }

    private function invalid(int $index, string $message): never
    {
        throw ValidationException::withMessages(['lines' => 'Stavka '.($index + 1).': '.$message]);
    }
}
