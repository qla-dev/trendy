<?php

namespace App\Services\Alkus;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class PantheonInvoices
{
    public const TEST_DATABASE = 'BA_ALKUSKRESEVO_TEST_CLONE';

    private const WAREHOUSE_COLUMNS = [
        'stock.anQId as id', 'item.acIdent as code', 'item.acName as name',
        'item.acUM as unit', 'stock.anStock as quantity',
    ];

    public const TYPES = [
        '1000' => 'Nabavka robe i materijala',
        '1200' => 'Računi troškova',
    ];
    public const DATES = ['entry' => 'adTimeIns', 'document' => 'adDate', 'invoice' => 'adDateDoc1', 'posting' => 'adDateInv', 'vat' => 'adDateVAT', 'due' => 'adDateDue'];
    public const SORT = ['date' => 'adTimeIns', 'key' => 'acKey', 'supplier' => 'acIssuer', 'reference' => 'acDoc1',
        'type' => 'acDocType', 'currency' => 'acCurrency', 'amount' => 'anForPay', 'vat' => 'anVATIn', 'status' => 'acVerifyStatus'];

    private ?Connection $connection = null;

    public function __construct(private AlkusEnvironment $environment)
    {
    }

    public function page(array $filters)
    {
        return $this->withScanMarker($this->filteredList($filters))->simplePaginate(25);
    }

    public function export(array $filters)
    {
        return $this->withScanMarker($this->filteredList($filters))->limit(10001)->get();
    }

    public function originCandidates(array $filters): \Illuminate\Support\LazyCollection
    {
        $query = $this->withScanMarker($this->filteredList($filters));
        if ($filters['origin'] === 'orderflow') {
            $query->whereRaw('LTRIM(acInternalNote) LIKE ?', [PantheonExpenseTransfer::SCAN_NOTE_PREFIX.'%']);
        }
        return $query->cursor();
    }

    public function scanDocuments(array $requestIds): array
    {
        if ($requestIds === []) {
            return [];
        }

        $prefix = PantheonExpenseTransfer::SCAN_NOTE_PREFIX;
        return $this->headers()
            ->addSelect('acInternalNote', 'acReceiver', 'adDateDoc1', 'adDateInv', 'adDateVAT', 'adDateDue')
            ->selectRaw('CASE WHEN EXISTS (SELECT 1 FROM dbo.tHE_MoveItem AS item
                JOIN dbo.tHE_LinkMoveItemOrderItem AS link ON link.anMoveItemQId = item.anQId
                WHERE item.anMoveQId = tHE_Move.anQId) THEN 1 ELSE 0 END AS linked')
            ->whereIn('acInternalNote', array_map(fn ($id) => $prefix.$id, $requestIds))
            ->get()->keyBy(fn ($row) => strtolower(substr(trim($row->acInternalNote), strlen($prefix))))->all();
    }

    public function options(): array
    {
        $options = $this->headers()->select('acCurrency', 'acVerifyStatus')->distinct()->get();
        return [
            'currencies' => $options->pluck('acCurrency')->map(fn ($value) => trim((string) $value))->filter()->unique()->sort()->values(),
            'statuses' => $options->pluck('acVerifyStatus')->map(fn ($value) => trim((string) $value))->filter()->unique()->sort()->values(),
        ];
    }

    public function supplierQuery(?string $search)
    {
        $query = $this->db()->table('dbo.tHE_SetSubj')->where('acSupplier', 'T')->where('acActive', 'T')
            ->whereRaw("NULLIF(LTRIM(RTRIM(acSubject)), '') IS NOT NULL");
        if ($search !== null && $search !== '') {
            $pattern = $this->contains($search);
            $query->where(fn ($fields) => $fields->where('acSubject', 'like', $pattern)
                ->orWhere('acCode', 'like', $pattern)->orWhere('acJIBCode', 'like', $pattern)
                ->orWhere('acName2', 'like', $pattern));
        }

        return $query->orderBy('acSubject')->orderBy('anQId')->select([
            'anQId', 'acSubject', 'acCode', 'acAddress', 'acPost', 'acCountry', 'acJIBCode',
        ]);
    }

    public function matchSupplier(?string $name): ?string
    {
        $name = trim($name ?? '');
        $normalized = $this->normalizeSupplier($name);
        if ($normalized === '') {
            return null;
        }

        $exact = $this->supplierQuery(null)->where('acSubject', $name)->select('acSubject')->pluck('acSubject')
            ->map(fn ($value) => trim($value))->first(fn ($value) => Str::lower($value) === Str::lower($name));
        if ($exact !== null) {
            return $exact;
        }

        $match = null;
        foreach ($this->supplierQuery(null)->select('acSubject', 'acName2')->cursor() as $row) {
            $candidate = trim($row->acSubject);
            if ($this->normalizeSupplier($candidate) !== $normalized && $this->normalizeSupplier((string) $row->acName2) !== $normalized) {
                continue;
            }
            if ($match !== null && $match !== $candidate) {
                return null;
            }
            $match = $candidate;
        }
        return $match;
    }

    private function normalizeSupplier(string $name): string
    {
        $words = trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($name))));
        return preg_replace('/ (?:d\s?o\s?o|d\s?d|a\s?d|d\s?n\s?o|s\s?p)$/', '', $words);
    }

    public function warehouseStock(?string $warehouse, string $search, int $page): array
    {
        [$warehouses, $warehouse] = $this->selectWarehouse($warehouse);
        $result = $this->warehouseSearch($warehouse, $search)->simplePaginate(50, self::WAREHOUSE_COLUMNS, 'page', $page);

        return [
            'warehouses' => $warehouses, 'warehouse' => $warehouse,
            'items' => $result->items(), 'hasMore' => $result->hasMorePages(),
        ];
    }

    public function exportWarehouseStock(?string $warehouse, string $search)
    {
        [, $warehouse] = $this->selectWarehouse($warehouse);

        return $this->warehouseSearch($warehouse, $search)->limit(10001)->get(self::WAREHOUSE_COLUMNS);
    }

    public function canAdjustWarehouseStock(): bool
    {
        return $this->db()->getDatabaseName() === self::TEST_DATABASE;
    }

    public function canModify(): bool
    {
        return $this->db()->getDatabaseName() === self::TEST_DATABASE;
    }

    /**
     * Resolve the Pantheon user id used for audit columns from the Alkus username,
     * falling back to the configured test user when it cannot be matched uniquely.
     */
    public function pantheonUserId(?string $username): int
    {
        $username = mb_strtolower(trim((string) $username));
        if ($username !== '') {
            $matches = $this->db()->table('dbo.tPA_User')->where('acActive', 'T')
                ->whereRaw('LOWER(LTRIM(RTRIM(acUserId))) = ?', [$username])->limit(2)->pluck('anUserId');
            if ($matches->count() === 1) {
                return (int) $matches->first();
            }
        }

        return (int) ($this->environment->load()['ALKUS_PANTHEON_TEST_USER_ID'] ?? 0);
    }

    /**
     * Flip the Pantheon verification flag (P = Potvrđen, N = Nepotvrđen) on an input
     * invoice. Test database only, idempotent and guarded by an application lock.
     */
    public function setVerifyStatus(string $key, ?string $status, ?string $username = null): array
    {
        abort_unless(in_array($status, ['P', 'N', null], true), 422, 'Status mora biti Potvrđen, Nepotvrđen ili bez statusa.');
        abort_unless($this->canModify(), 403, 'Promjena statusa je dostupna samo na Alkus testnoj bazi.');
        $db = $this->db();
        abort_unless($db->selectOne('SELECT DB_NAME() AS db')->db === self::TEST_DATABASE, 403);
        $actor = $this->pantheonUserId($username);

        return $db->transaction(function () use ($db, $key, $status, $actor) {
            abort_if(!$this->applock($db, 'alkus-invoice-status'), 503, 'Pantheon je zauzet. Pokušaj ponovo.');
            $column = str_contains($key, '-') ? 'acKeyView' : 'acKey';
            $row = $db->table('dbo.tHE_Move')->where($column, $key)
                ->whereIn('acDocType', array_map('strval', array_keys(self::TYPES)))
                ->lockForUpdate()->first(['acKey', 'acKeyView', 'acVerifyStatus']);
            abort_if($row === null, 404, 'Faktura nije pronađena.');

            if (trim((string) $row->acVerifyStatus) !== $status) {
                $db->table('dbo.tHE_Move')->where('acKey', $row->acKey)
                    ->update(['acVerifyStatus' => $status, 'anUserChg' => $actor, 'adTimeChg' => now()]);
                $saved = $db->table('dbo.tHE_Move')->where('acKey', $row->acKey)->value('acVerifyStatus');
                abort_if(trim((string) $saved) !== $status, 422, 'Pantheon nije sačuvao novi status.');
            }

            return ['key' => trim($row->acKey), 'number' => trim((string) $row->acKeyView), 'status' => $status];
        });
    }

    /**
     * Change a supplier's code (šifra dobavljača) in the Pantheon catalog. Test database
     * only, idempotent and guarded by an application lock.
     */
    public function updateSupplierCode(int $supplierId, string $code, ?string $username = null): array
    {
        abort_unless($this->canModify(), 403, 'Izmjena šifre dobavljača je dostupna samo na Alkus testnoj bazi.');
        $code = trim($code);
        abort_if($code === '' || mb_strlen($code) > 30, 422, 'Šifra dobavljača mora imati 1–30 znakova.');
        $db = $this->db();
        abort_unless($db->selectOne('SELECT DB_NAME() AS db')->db === self::TEST_DATABASE, 403);
        $actor = $this->pantheonUserId($username);

        return $db->transaction(function () use ($db, $supplierId, $code, $actor) {
            abort_if(!$this->applock($db, 'alkus-supplier-code'), 503, 'Pantheon je zauzet. Pokušaj ponovo.');
            $row = $db->table('dbo.tHE_SetSubj')->where('anQId', $supplierId)->where('acSupplier', 'T')
                ->lockForUpdate()->first(['anQId', 'acSubject', 'acCode']);
            abort_if($row === null, 404, 'Dobavljač nije pronađen.');

            if (trim((string) $row->acCode) !== $code) {
                $db->table('dbo.tHE_SetSubj')->where('anQId', $supplierId)
                    ->update(['acCode' => $code, 'anUserChg' => $actor, 'adTimeChg' => now()]);
                $saved = $db->table('dbo.tHE_SetSubj')->where('anQId', $supplierId)->value('acCode');
                abort_if(trim((string) $saved) !== $code, 422, 'Pantheon nije sačuvao šifru dobavljača.');
            }

            return ['id' => (string) $supplierId, 'name' => trim((string) $row->acSubject), 'code' => $code];
        });
    }

    /**
     * Create a supplier (dobavljač) in the Pantheon subject catalog. Test database only,
     * guarded by an application lock. acSubject is unique, so a duplicate name is rejected.
     */
    public function createSupplier(array $input, ?string $username = null): array
    {
        abort_unless($this->canModify(), 403, 'Dodavanje dobavljača je dostupno samo na Alkus testnoj bazi.');
        $name = trim((string) ($input['name'] ?? ''));
        $code = trim((string) ($input['code'] ?? ''));
        $address = trim((string) ($input['address'] ?? ''));
        $post = trim((string) ($input['post'] ?? ''));
        $country = trim((string) ($input['country'] ?? ''));
        $taxId = trim((string) ($input['taxId'] ?? ''));
        abort_if($name === '' || mb_strlen($name) > 30, 422, 'Naziv dobavljača mora imati 1–30 znakova.');
        abort_if(mb_strlen($code) > 20, 422, 'Šifra dobavljača može imati najviše 20 znakova.');
        abort_if(mb_strlen($address) > 256, 422, 'Adresa može imati najviše 256 znakova.');
        abort_if(mb_strlen($post) > 13, 422, 'Pošta može imati najviše 13 znakova.');
        abort_if(mb_strlen($country) > 60, 422, 'Država može imati najviše 60 znakova.');
        abort_if(mb_strlen($taxId) > 20, 422, 'JIB može imati najviše 20 znakova.');
        $db = $this->db();
        abort_unless($db->selectOne('SELECT DB_NAME() AS db')->db === self::TEST_DATABASE, 403);
        $actor = $this->pantheonUserId($username);

        return $db->transaction(function () use ($db, $name, $code, $address, $post, $country, $taxId, $actor) {
            abort_if(!$this->applock($db, 'alkus-supplier-create'), 503, 'Pantheon je zauzet. Pokušaj ponovo.');
            $exists = $db->table('dbo.tHE_SetSubj')
                ->whereRaw('LOWER(LTRIM(RTRIM(acSubject))) = ?', [mb_strtolower($name)])->exists();
            abort_if($exists, 422, 'Dobavljač s tim nazivom već postoji u Pantheon šifrarniku.');
            // acPost is a foreign key to the Pantheon post-code catalog; an unknown code would be
            // rejected by SQL Server, so validate it up front with a clear message.
            if ($post !== '') {
                $validPost = $db->table('dbo.tHE_SetPostCode')->whereRaw('LTRIM(RTRIM(acPost)) = ?', [$post])->exists();
                abort_if(!$validPost, 422, 'Poštanski broj nije u Pantheon šifrarniku. Ostavi polje prazno ili unesi postojeći broj.');
            }
            $now = now();
            $id = $db->table('dbo.tHE_SetSubj')->insertGetId([
                'acSubject' => $name, 'acName2' => $name, 'acSupplier' => 'T', 'acBuyer' => 'F', 'acActive' => 'T',
                'acCode' => $code, 'acAddress' => $address, 'acPost' => $post, 'acCountry' => $country, 'acJIBCode' => $taxId,
                'adTimeIns' => $now, 'anUserIns' => $actor, 'adTimeChg' => $now, 'anUserChg' => $actor,
            ], 'anQId');
            $row = $db->table('dbo.tHE_SetSubj')->where('anQId', $id)
                ->first(['anQId', 'acSubject', 'acCode', 'acAddress', 'acPost', 'acCountry', 'acJIBCode']);
            abort_if($row === null, 422, 'Pantheon nije sačuvao dobavljača.');

            return ['id' => (string) $row->anQId, 'name' => trim((string) $row->acSubject), 'code' => trim((string) $row->acCode),
                'address' => trim((string) $row->acAddress), 'post' => trim((string) $row->acPost),
                'country' => trim((string) $row->acCountry), 'taxId' => trim((string) $row->acJIBCode)];
        });
    }

    /**
     * Create a catalog article and register it in the chosen warehouse (stock 0) so it shows
     * up in the warehouse list. Test database only; the catalog write reuses PantheonInvoiceArticles.
     */
    public function createWarehouseArticle(array $input, PantheonInvoiceArticles $articles, ?string $username = null): array
    {
        abort_unless($this->canModify(), 403, 'Dodavanje artikla je dostupno samo na Alkus testnoj bazi.');
        $warehouse = trim((string) ($input['warehouse'] ?? ''));
        abort_if($warehouse === '', 422, 'Odaberi skladište.');
        $this->selectWarehouse($warehouse); // aborts 422 when the warehouse is not available
        $db = $this->db();
        abort_unless($db->selectOne('SELECT DB_NAME() AS db')->db === self::TEST_DATABASE, 403);
        $actor = $this->pantheonUserId($username);

        $article = $articles->createOne($input, $username);

        $db->transaction(function () use ($db, $warehouse, $article, $actor) {
            abort_if(!$this->applock($db, 'alkus-warehouse-stock'), 503, 'Pantheon skladište je zauzeto. Pokušaj ponovo.');
            $exists = $db->table('dbo.tHE_Stock')->where('acWarehouse', $warehouse)
                ->whereRaw('LTRIM(RTRIM(acIdent)) = ?', [$article['id']])->exists();
            if (!$exists) {
                $now = now();
                $db->table('dbo.tHE_Stock')->insert([
                    'acWarehouse' => $warehouse, 'acIdent' => $article['id'],
                    'adTimeIns' => $now, 'anUserIns' => $actor, 'adTimeChg' => $now, 'anUserChg' => $actor,
                ]);
            }
        });

        return $article + ['code' => $article['id'], 'warehouse' => $warehouse, 'quantity' => '0'];
    }

    private function applock(Connection $db, string $resource): bool
    {
        $lock = $db->selectOne(
            "DECLARE @result int; EXEC @result = sys.sp_getapplock
            @Resource = ?, @LockMode = 'Exclusive', @LockOwner = 'Transaction', @LockTimeout = 10000;
            SELECT @result AS result;",
            [$resource],
        );

        return $lock && (int) $lock->result >= 0;
    }

    public function warehouseHistory(WarehouseStockHistory $history, ?string $warehouse, string $search, string $source, int $page): array
    {
        [, $warehouse] = $this->selectWarehouse($warehouse);

        return $warehouse === null ? ['items' => [], 'hasMore' => false]
            : $history->page($this->db(), $warehouse, $search, $source, $page);
    }

    public function adjustWarehouseStock(
        int $id, string $warehouse, string $expected, string $target, string $adjustedBy, WarehouseStockHistory $history, ?array $rename = null
    ): array
    {
        abort_unless($this->canAdjustWarehouseStock(), 403, 'Korekcija je dostupna samo na testnoj bazi.');
        $db = $this->db();
        abort_unless($db->selectOne('SELECT DB_NAME() AS db')->db === self::TEST_DATABASE, 403);
        $actor = (int) ($this->environment->load()['ALKUS_PANTHEON_TEST_USER_ID'] ?? 0);
        abort_unless($db->table('dbo.tPA_User')->where('anUserId', $actor)->where('acActive', 'T')->exists(),
            503, 'Pantheon korisnik za testiranje nije podešen.');

        $entryId = null;
        $stock = $db->transaction(function () use ($db, $id, $warehouse, $expected, $target, $actor, $adjustedBy, $history, $rename, &$entryId) {
            $row = $db->table('dbo.tHE_Stock')->where('anQId', $id)->where('acWarehouse', $warehouse);
            $item = $row->lockForUpdate()->first(['acIdent', 'anStock']);
            abort_unless($item, 404, 'Artikal nije pronađen u odabranom skladištu.');

            $previous = (string) ($item->anStock ?? '0');
            abort_if(bccomp($previous, $expected, 6) !== 0, 409,
                'Zaliha je u međuvremenu promijenjena. Zatvori prozor i provjeri novo stanje.');

            $catalog = $db->table('dbo.tHE_SetItem')->where('acIdent', $item->acIdent);
            $article = ($rename ? (clone $catalog)->lockForUpdate() : clone $catalog)->first(['acName', 'acUM']);
            $previousName = trim((string) ($article->acName ?? ''));
            $name = $previousName;
            $now = Carbon::now('Europe/Sarajevo');
            $articleChangedAt = null;
            if ($rename) {
                abort_unless($article, 404, 'Artikal nije pronađen u Pantheon šifrarniku.');
                abort_if($previousName !== trim((string) $rename['expected']), 409,
                    'Naziv artikla je u međuvremenu promijenjen. Zatvori prozor i provjeri novi naziv.');
                $name = trim($rename['name']);
                if ($name !== $previousName) {
                    $catalog->update(['acName' => $name, 'anUserChg' => $actor, 'adTimeChg' => $now]);
                    $updatedArticle = $catalog->first(['acName', 'adTimeChg']);
                    abort_unless(trim((string) ($updatedArticle->acName ?? '')) === $name, 422,
                        'Pantheon nije mogao sačuvati uneseni naziv.');
                    $articleChangedAt = $updatedArticle->adTimeChg;
                }
            }

            $quantity = bcadd($target, '0', 6);
            $stockChangedAt = null;
            if (bccomp($quantity, $previous, 6) !== 0) {
                $db->table('dbo.tHE_Stock')->where('anQId', $id)->where('acWarehouse', $warehouse)
                    ->update(['anStock' => $quantity, 'anUserChg' => $actor, 'adTimeChg' => $now]);
                $updated = $row->first(['anStock', 'adTimeChg']);
                $quantity = (string) $updated->anStock;
                if (bccomp($quantity, $previous, 6) !== 0) {
                    $stockChangedAt = $updated->adTimeChg;
                }
            }

            $code = trim($item->acIdent);
            if ($stockChangedAt !== null || $articleChangedAt !== null) {
                $entryId = $history->recordManual($db, [
                    'occurredAt' => $now->format('Y-m-d\TH:i:s.uP'), 'warehouse' => $warehouse,
                    'code' => $code, 'name' => $name, 'previousName' => $articleChangedAt !== null ? $previousName : null,
                    'unit' => trim((string) ($article->acUM ?? '')), 'actor' => $adjustedBy,
                    'previous' => $previous, 'quantity' => $quantity, 'delta' => bcsub($quantity, $previous, 6),
                    'stockId' => $id, 'stockChangedAt' => $stockChangedAt, 'articleChangedAt' => $articleChangedAt,
                    'pantheonUserId' => $actor,
                ]);
            }

            return ['id' => $id, 'warehouse' => $warehouse, 'code' => $code, 'name' => $name,
                'previous' => $previous, 'quantity' => $quantity];
        });

        if ($entryId !== null) {
            try {
                $history->confirmManual($db, $entryId);
            } catch (Throwable $error) {
                report($error);
            }
        }

        return $stock;
    }

    public function recentWarehouseItems(?string $warehouse): array
    {
        [, $warehouse] = $this->selectWarehouse($warehouse);
        $items = $this->warehouseItems($warehouse)
            ->orderByDesc('item.adTimeIns')->orderByDesc('item.anQId')->orderByDesc('stock.anQId')
            ->limit(8)->get(['stock.anQId as id', 'item.acIdent as code', 'item.acName as name']);

        return ['warehouse' => $warehouse, 'items' => $items];
    }

    private function selectWarehouse(?string $warehouse): array
    {
        $warehouses = $this->db()->table('dbo.tHE_SetSubj')
            ->where('acWarehouse', 'T')->where('acActive', 'T')->orderBy('acSubject')
            ->pluck('acSubject')->map(fn ($name) => trim($name))->filter()->unique()->values();
        $warehouse ??= $warehouses->contains('Skladište sirovina') ? 'Skladište sirovina' : $warehouses->first();
        abort_if($warehouse !== null && !$warehouses->contains($warehouse), 422, 'Skladište nije dostupno.');

        return [$warehouses, $warehouse];
    }

    private function warehouseItems(?string $warehouse)
    {
        return $this->db()->table('dbo.tHE_Stock as stock')
            ->join('dbo.tHE_SetItem as item', 'item.acIdent', '=', 'stock.acIdent')
            ->where('stock.acWarehouse', $warehouse);
    }

    private function warehouseSearch(?string $warehouse, string $search)
    {
        $stock = $this->warehouseItems($warehouse)->orderBy('item.acIdent')->orderBy('stock.anQId');
        if ($search !== '') {
            $pattern = $this->contains($search);
            $stock->where(fn ($query) => $query->where('item.acIdent', 'like', $pattern)
                ->orWhere('item.acName', 'like', $pattern));
        }

        return $stock;
    }

    private function filteredList(array $filters)
    {
        $query = $this->matchingHeaders($filters['type'] ?? null, $filters['q'] ?? '')
            ->addSelect('acReceiver', 'acVerifyStatus', 'adDateDoc1', 'adDateInv', 'adDateVAT', 'adDateDue');
        if (isset($filters['key'])) {
            $key = $filters['key'];
            $displayPattern = $this->contains($key);
            $rawPattern = $this->contains(preg_match('/^\d[\d-]*$/D', $key) ? str_replace('-', '', $key) : $key);
            $query->where(fn ($field) => $field->where('acKey', 'like', $rawPattern)->orWhere('acKeyView', 'like', $displayPattern));
        }
        if (isset($filters['supplierId'])) {
            $query->where('anIssuerQId', $filters['supplierId']);
        } elseif (isset($filters['supplier'])) {
            $query->where('acIssuer', 'like', $this->contains($filters['supplier']));
        }
        foreach (['reference' => 'acDoc1', 'warehouse' => 'acReceiver'] as $key => $column) {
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
        $dateColumn = self::DATES[$filters['dateBy'] ?? 'entry'];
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

        // The list's date is when Pantheon inserted the record, not the invoice's own date.
        $sort = self::SORT[$filters['sort'] ?? 'date'];
        $query->orderBy($sort, $filters['dir'] ?? 'desc');

        return $sort === 'acKey' ? $query : $query->orderByDesc('acKey');
    }

    public function recent(?string $type, string $search)
    {
        return $this->matchingHeaders($type, $search)->orderByDesc('adTimeIns')->orderByDesc('acKey')->limit(12)->get();
    }

    public function totals(string $from, string $until, ?string $type, string $search, bool $monthly = false)
    {
        $query = $this->periodHeaders($from, $until, $type, $search)
            ->select(['acDocType', 'acCurrency'])
            ->selectRaw('COUNT(*) AS document_count, SUM(anVATIn) AS input_vat, SUM(anForPay) AS payable')
            ->selectRaw('COUNT(anForPay) AS payable_count, MIN(anForPay) AS min_payable, MAX(anForPay) AS max_payable')
            ->selectRaw("COUNT(DISTINCT NULLIF(LTRIM(RTRIM(acIssuer)), '')) AS supplier_count")
            ->selectRaw('SUM(CASE WHEN anForPay > 0 THEN anForPay ELSE 0 END) AS positive_payable')
            ->selectRaw('COUNT(CASE WHEN anForPay < 0 THEN 1 END) AS negative_count, SUM(CASE WHEN anForPay < 0 THEN anForPay ELSE 0 END) AS negative_payable')
            ->groupBy('acDocType', 'acCurrency');

        if ($monthly) {
            $month = 'CONVERT(char(7), adDate, 120)';
            $query->selectRaw("$month AS month")->groupByRaw($month)->orderBy('month');
        }

        return $query->orderBy('acDocType')->orderBy('acCurrency')->get();
    }

    public function rankedSuppliers(string $from, string $until, ?string $type)
    {
        $supplier = "NULLIF(LTRIM(RTRIM(acIssuer)), '')";
        $positive = 'SUM(CASE WHEN anForPay > 0 THEN anForPay ELSE 0 END)';
        $ranked = $this->periodHeaders($from, $until, $type, '')
            ->select(['acDocType', 'acCurrency'])
            ->selectRaw("$supplier AS supplier, COUNT(*) AS document_count, COUNT(anForPay) AS payable_count, SUM(anForPay) AS payable, $positive AS positive_payable")
            ->selectRaw("SUM($positive) OVER (PARTITION BY acDocType, acCurrency) AS group_positive_payable")
            ->selectRaw("ROW_NUMBER() OVER (PARTITION BY acDocType, acCurrency ORDER BY $positive DESC, $supplier) AS supplier_rank")
            ->groupBy('acDocType', 'acCurrency')->groupByRaw($supplier)
            ->havingRaw("$positive > 0");

        return $this->db()->query()->fromSub($ranked, 'ranked_suppliers')->where('supplier_rank', '<=', 5)
            ->orderBy('acDocType')->orderBy('acCurrency')->orderBy('supplier_rank')->get();
    }

    private function periodHeaders(string $from, string $until, ?string $type, string $search)
    {
        return $this->matchingHeaders($type, $search)
            ->where('adDate', '>=', str_replace('-', '', $from))->where('adDate', '<', str_replace('-', '', $until));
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
        $query = $this->headers()->where(str_contains($key, '-') ? 'acKeyView' : 'acKey', $key);
        if ($lineLimit === null) {
            $this->withScanMarker($query)->addSelect('anCurrValue', 'acVerifyStatus', 'adDateDue', 'adDateDoc1');
        }
        $invoice = $query->first();
        if ($invoice === null) {
            return null;
        }

        $columns = ['anQId', 'anNo', 'acIdent', 'acName', 'anQty', 'acUM', 'anPrice', 'anRebate', 'acVATCode', 'anVAT'];
        if ($lineLimit === null) {
            array_push($columns, 'acNote', 'anQtyConverted', 'acUMConverted', 'acVATCodeTR', 'anVATIn', 'anRebate1', 'anRebate2', 'anRebate3', 'anPVOCValue',
                'anPVOCDiscount', 'anPVOCVATBase', 'anPVOCIncVAT', 'anPVOCForPay');
        }
        $lines = $this->db()->table('dbo.tHE_MoveItem')->where('anMoveQId', $invoice->anQId)
            ->orderBy('anNo')->when($lineLimit, fn ($query) => $query->limit($lineLimit + 1))
            ->get($columns);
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

    private function withScanMarker(Builder $query): Builder
    {
        return $query->selectRaw('CASE WHEN LTRIM(acInternalNote) LIKE ? THEN acInternalNote END AS scanMarker',
            [PantheonExpenseTransfer::SCAN_NOTE_PREFIX.'%']);
    }

    private function headers()
    {
        return $this->db()->table('dbo.tHE_Move')
            ->select(['anQId', 'acKey', 'acKeyView', 'acDocType', 'acDoc1', 'acIssuer', 'adDate', 'adTimeIns', 'acCurrency', 'anForPay', 'anVATIn'])
            ->whereIn('acDocType', array_map('strval', array_keys(self::TYPES)));
    }

    public function db(): Connection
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
