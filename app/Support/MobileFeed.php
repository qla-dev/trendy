<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class MobileFeed
{
    public const SIZE = 50;

    // Match the displayed badge and pill labels as well as the stored Pantheon/scan codes.
    private const STATUS_LABELS = [
        'orders' => [
            'otvorena otvorene' => ['1', '2', 'e', 'u obradi', 'otvorena'],
            'prenesena prenesene' => ['preneseno', 'transferred'],
            'zavrsena zavrsene' => ['z', 'završeno', 'completed'],
        ],
        'workOrders' => [
            'otvoren otvoreni' => ['o'], 'raspisan raspisani' => ['d', 's'],
            'u radu' => ['e', 'p'], 'djelomicno zakljucen djelomicno zakljuceni' => ['r'],
            'zakljucen zakljuceni' => ['z', 'i', 'f'], 'nov novi' => ['n'], 'otkazan otkazani' => ['c'],
        ],
        'scans' => [
            'u obradi' => ['uploaded', 'pending', 'queued', 'processing', 'extracting', 'transferring'],
            'zavrsen zavrseni' => ['completed', 'done', 'success'],
            'prenesen preneseni' => ['transferred'], 'greska greske' => ['failed', 'error'],
        ],
    ];

    private function __construct(
        public ?Cursor $cursor,
        public ?string $supplier,
        public array $statuses,
        private array $words,
    ) {}

    public static function from(Request $request, array $keys): self
    {
        $input = $request->validate([
            'cursor' => 'nullable|string|max:1024',
            'status' => 'nullable|string|max:512',
            'supplier' => 'nullable|string|max:255',
            'q' => 'nullable|string|max:160',
        ]);
        $cursor = null;
        if (isset($input['cursor'])) {
            try {
                $cursor = Cursor::fromEncoded($input['cursor']);
                $valid = $cursor && $cursor->pointsToNextItems()
                    && count(array_filter($cursor->parameters($keys), 'is_scalar')) === count($keys);
            } catch (Throwable) {
                $valid = false;
            }
            if (! $valid) {
                throw ValidationException::withMessages(['cursor' => 'Nevažeći nastavak liste.']);
            }
        }

        return new self($cursor, $input['supplier'] ?? null,
            isset($input['status']) ? explode(',', $input['status']) : [],
            preg_split('/\s+/u', trim($input['q'] ?? ''), -1, PREG_SPLIT_NO_EMPTY));
    }

    public function filterExamples(array $items): array
    {
        return array_values(array_filter($items, function ($item) {
            if ($this->statuses && ! in_array($item['status'], $this->statuses, true)) {
                return false;
            }
            $text = Str::lower(Str::ascii(implode(' ', $item)));
            foreach (self::STATUS_LABELS['scans'] as $label => $codes) {
                if (in_array($item['status'], $codes, true)) {
                    $text .= ' '.$label;
                }
            }
            foreach ($this->words as $word) {
                if (! str_contains($text, Str::lower(Str::ascii($word)))) {
                    return false;
                }
            }

            return true;
        }));
    }

    /** Only the controller supplies column expressions. Every user term is bound separately. */
    public function search(Builder $query, array $columns, string $status, string $kind): void
    {
        if (! $this->words) {
            return;
        }
        $driver = $query->getConnection()->getDriverName();
        if ($kind === 'workOrders') {
            $columns[] = "'RN'";
            $columns[] = "'Narudžba:'";
        }
        $fields = array_map(fn ($column) => match ($driver) {
            'sqlsrv' => "CONVERT(nvarchar(4000), $column, 121) COLLATE Latin1_General_100_CI_AI",
            'mysql' => "CAST($column AS CHAR)",
            default => "CAST($column AS TEXT)",
        }, $columns);

        foreach (array_unique($this->words) as $word) {
            $term = Str::lower(Str::ascii($word));
            // Convert the local display formats to their stored numeric and date forms.
            if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})\.?$/', $word, $date)) {
                $word = "$date[3]-$date[2]-$date[1]";
            } elseif ($kind === 'orders' && preg_match('/^[\d.]+,\d+$/', $word)) {
                $word = str_replace(',', '.', str_replace('.', '', $word));
            }
            $pattern = '%'.strtr($word, ['!' => '!!', '%' => '!%', '_' => '!_', '[' => '![']).'%';
            $query->where(function (Builder $group) use ($fields, $pattern, $term, $kind, $status) {
                foreach ($fields as $field) {
                    $group->orWhereRaw("$field LIKE ? ESCAPE '!'", [$pattern]);
                }
                foreach (self::STATUS_LABELS[$kind] as $label => $codes) {
                    if ($term !== '' && str_contains($label, $term)) {
                        $group->orWhereIn($group->raw("LOWER(LTRIM(RTRIM($status)))"), $codes);
                    }
                }
            });
        }
    }
}
