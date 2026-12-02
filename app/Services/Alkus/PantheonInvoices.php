<?php

namespace App\Services\Alkus;

use Illuminate\Database\Connection;
use Illuminate\Support\Arr;
use RuntimeException;

class PantheonInvoices
{
    public const TYPES = [
        '1000' => 'Nabavka robe i materijala',
        '1200' => 'Računi troškova',
    ];
    public const DATES = ['document' => 'adDate', 'invoice' => 'adDateDoc1', 'posting' => 'adDateInv', 'vat' => 'adDateVAT', 'due' => 'adDateDue'];
    public const SORT = ['date' => 'adDate', 'key' => 'acKey', 'supplier' => 'acIssuer', 'reference' => 'acDoc1',
        'type' => 'acDocType', 'currency' => 'acCurrency', 'amount' => 'anForPay', 'vat' => 'anVATIn', 'status' => 'acVerifyStatus'];

    private ?Connection $connection = null;

    public function __construct(private AlkusEnvironment $environment)
    {
    }

    public function page(array $filters)
    {
        return $this->filteredList($filters)->simplePaginate(25);
    }

    public function export(array $filters)
    {
        return $this->filteredList($filters)->limit(10001)->get();
    }

    public function options(): array
    {
        $options = $this->headers()->select('acCurrency', 'acVerifyStatus')->distinct()->get();
        return [
            'currencies' => $options->pluck('acCurrency')->map(fn ($value) => trim((string) $value))->filter()->unique()->sort()->values(),
            'statuses' => $options->pluck('acVerifyStatus')->map(fn ($value) => trim((string) $value))->filter()->unique()->sort()->values(),
        ];
    }

    private function filteredList(array $filters)
    {
        $query = $this->matchingHeaders($filters['type'] ?? null, $filters['q'] ?? '')
            ->addSelect('acReceiver', 'acVerifyStatus', 'adDateDoc1', 'adDateInv', 'adDateVAT', 'adDateDue');
        if (isset($filters['key'])) {
            $pattern = $this->contains($filters['key']);
            $query->where(fn ($field) => $field->where('acKey', 'like', $pattern)->orWhere('acKeyView', 'like', $pattern));
        }
        foreach (['supplier' => 'acIssuer', 'reference' => 'acDoc1', 'warehouse' => 'acReceiver'] as $key => $column) {
            if (isset($filters[$key])) {
                $query->where($column, 'like', $this->contains($filters[$key]));
            }
        }
        foreach (['currency' => 'acCurrency', 'status' => 'acVerifyStatus'] as $key => $column) {
            if (isset($filters[$key])) {
                $query->where($column, $filters[$key]);
            }
        }
        foreach (['amount' => 'anForPay', 'vat' => 'anVATIn'] as $prefix => $column) {
            foreach (['Min' => '>=', 'Max' => '<='] as $suffix => $operator) {
                if (isset($filters[$prefix.$suffix])) {
                    $query->where($column, $operator, $filters[$prefix.$suffix]);
                }
            }
        }
        $dateColumn = self::DATES[$filters['dateBy'] ?? 'document'];
        if (isset($filters['from'])) {
            $query->where($dateColumn, '>=', str_replace('-', '', $filters['from']));
        }
        if (isset($filters['to'])) {
            $query->where($dateColumn, '<', (new \DateTimeImmutable($filters['to']))->modify('+1 day')->format('Ymd'));
        }
        if (isset($filters['referenceState'])) {
            $operator = $filters['referenceState'] === 'has' ? '<>' : '=';
            $query->whereRaw("COALESCE(LTRIM(RTRIM(acDoc1)), '') {$operator} ''");
        }
        if (isset($filters['item']) || isset($filters['vatRate']) || isset($filters['discount'])) {
            $query->whereExists(function ($item) use ($filters) {
                $item->selectRaw('1')->from('dbo.tHE_MoveItem as item')->whereColumn('item.anMoveQId', 'tHE_Move.anQId');
                if (isset($filters['item'])) {
                    $pattern = $this->contains($filters['item']);
                    $item->where(fn ($field) => $field->where('item.acIdent', 'like', $pattern)->orWhere('item.acName', 'like', $pattern));
                }
                if (isset($filters['vatRate'])) {
                    $item->where('item.anVAT', $filters['vatRate']);
                }
                if (isset($filters['discount'])) {
                    $item->where('item.anRebate', $filters['discount'] === 'has' ? '>' : '=', 0);
                }
            });
        }
        if (isset($filters['linked'])) {
            $query->whereExists(fn ($link) => $link->selectRaw('1')->from('dbo.tHE_MoveItem as item')
                ->join('dbo.tHE_LinkMoveItemOrderItem as link', 'link.anMoveItemQId', '=', 'item.anQId')
                ->whereColumn('item.anMoveQId', 'tHE_Move.anQId'), 'and', $filters['linked'] === 'none');
        }

        $sort = self::SORT[$filters['sort'] ?? 'date'];
        $query->orderBy($sort, $filters['dir'] ?? 'desc');

        return $sort === 'acKey' ? $query : $query->orderByDesc('acKey');
    }

    public function recent(?string $type, string $search)
    {
        return $this->matchingHeaders($type, $search)->orderByDesc('adDate')->orderByDesc('acKey')->limit(12)->get();
    }

    public function totals(string $from, string $until, ?string $type, string $search)
    {
        return $this->matchingHeaders($type, $search)
            ->where('adDate', '>=', str_replace('-', '', $from))->where('adDate', '<', str_replace('-', '', $until))
            ->select(['acDocType', 'acCurrency'])
            ->selectRaw('COUNT(*) AS document_count, SUM(anVATIn) AS input_vat, SUM(anForPay) AS payable')
            ->groupBy('acDocType', 'acCurrency')->orderBy('acDocType')->orderBy('acCurrency')->get();
    }

    public function quantities(array $keys)
    {
        $documents = $this->matchingHeaders('1000', '')->whereIn('acKey', $keys)->select(['anQId', 'acKey'])->get();
        $items = $this->db()->table('dbo.tHE_MoveItem')
            ->whereIn('anMoveQId', $documents->pluck('anQId'))
            ->select(['acIdent', 'acUM'])
            ->selectRaw('MAX(acName) AS item_name, SUM(anQty) AS quantity')
            ->groupBy('acIdent', 'acUM')->orderBy('acIdent')->orderBy('acUM')->limit(51)->get();

        return [
            'document_keys' => $documents->pluck('acKey')->map(fn ($key) => trim($key))->all(),
            'items' => $items->take(50)->values()->all(),
            'truncated' => $items->count() > 50,
        ];
    }

    private function matchingHeaders(?string $type, string $search)
    {
        $query = $this->headers();
        if ($type !== null) {
            $query->where('acDocType', $type);
        }
        if ($search !== '') {
            $pattern = $this->contains($search);
            $query->where(fn ($query) => $query->where('acKey', 'like', $pattern)
                ->orWhere('acKeyView', 'like', $pattern)->orWhere('acDoc1', 'like', $pattern)->orWhere('acIssuer', 'like', $pattern));
        }

        return $query;
    }

    private function contains(string $value): string
    {
        return '%'.strtr($value, ['[' => '[[]', '%' => '[%]', '_' => '[_]']).'%';
    }

    public function document(string $key, ?int $lineLimit = null): ?array
    {
        $invoice = $this->headers()->where(str_contains($key, '-') ? 'acKeyView' : 'acKey', $key)->first();
        if ($invoice === null) {
            return null;
        }

        $lines = $this->db()->table('dbo.tHE_MoveItem')->where('anMoveQId', $invoice->anQId)
            ->orderBy('anNo')->when($lineLimit, fn ($query) => $query->limit($lineLimit + 1))
            ->get(['anQId', 'anNo', 'acIdent', 'acName', 'anQty', 'acUM', 'anPrice', 'anRebate', 'acVATCode', 'anVAT']);
        if ($lineLimit !== null) {
            return [
                'invoice' => $invoice,
                'lines' => $lines->take($lineLimit)->values(),
                'truncated' => $lines->count() > $lineLimit,
            ];
        }
        $links = $this->db()->table('dbo.tHE_MoveItem as item')
            ->join('dbo.tHE_LinkMoveItemOrderItem as link', 'link.anMoveItemQId', '=', 'item.anQId')
            ->where('item.anMoveQId', $invoice->anQId)
            ->orderBy('item.anNo')->orderBy('link.acLnkKey')->orderBy('link.anLnkNo')
            ->get(['item.anQId', 'link.acLnkKey', 'link.anLnkNo', 'link.anQty'])->groupBy('anQId');

        return ['invoice' => $invoice, 'lines' => $lines, 'links' => (object) $links->all()];
    }

    private function headers()
    {
        return $this->db()->table('dbo.tHE_Move')
            ->select(['anQId', 'acKey', 'acKeyView', 'acDocType', 'acDoc1', 'acIssuer', 'adDate', 'acCurrency', 'anForPay', 'anVATIn'])
            ->whereIn('acDocType', array_map('strval', array_keys(self::TYPES)));
    }

    private function db(): Connection
    {
        if ($this->connection !== null) {
            return $this->connection;
        }

        $env = $this->environment->load();
        if (($env['DB_CONNECTION'] ?? null) !== 'sqlsrv' || stripos($env['DB_DATABASE'] ?? '', 'alkus') === false
            || empty($env['DB_HOST']) || empty($env['DB_USERNAME'])) {
            throw new RuntimeException('Alkus Pantheon connection is not configured.');
        }

        // Use the existing driver configuration without inheriting Trendy's URL or credentials.
        $config = Arr::except(config('database.connections.sqlsrv'), ['url']);
        return $this->connection = app('db.factory')->make(array_replace($config, [
            'host' => $env['DB_HOST'],
            'port' => $env['DB_PORT'] ?? '1433',
            'database' => $env['DB_DATABASE'],
            'username' => $env['DB_USERNAME'],
            'password' => $env['DB_PASSWORD'] ?? '',
            'encrypt' => filter_var($env['DB_ENCRYPT'] ?? false, FILTER_VALIDATE_BOOL) ? 'yes' : 'no',
            'trust_server_certificate' => filter_var($env['DB_TRUST_SERVER_CERTIFICATE'] ?? true, FILTER_VALIDATE_BOOL),
            'login_timeout' => (int) ($env['DB_LOGIN_TIMEOUT'] ?? 10),
        ]), 'alkus_pantheon');
    }
}
