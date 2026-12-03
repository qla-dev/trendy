<?php

namespace App\Services\Alkus;

use App\Services\Procurement\ProcurementStore;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class WarehouseStockHistory
{
    private const PAGE_SIZE = 50;

    public function recordManual(Connection $db, array $entry): string
    {
        $id = (string) Str::uuid();
        $this->store($db)->update(function (array &$rows) use ($id, $entry) {
            $rows[] = ['id' => $id, 'source' => 'manual', 'confirmed' => false] + $entry;
        });

        return $id;
    }

    public function confirmManual(Connection $db, string $id): void
    {
        $this->store($db)->update(function (array &$rows) use ($id) {
            foreach ($rows as &$entry) {
                if ($entry['id'] === $id) {
                    $entry['confirmed'] = true;
                    return;
                }
            }
        });
    }

    public function page(Connection $db, string $warehouse, string $search, string $source, int $page): array
    {
        $query = mb_strtolower($search);
        $manual = $source === 'invoice' ? [] : array_filter($this->store($db)->all(), static fn ($row) =>
            $row['warehouse'] === $warehouse && ($query === '' || str_contains(mb_strtolower($row['code']), $query)
                || str_contains(mb_strtolower($row['name']), $query)
                || str_contains(mb_strtolower($row['previousName'] ?? ''), $query)));
        $offset = ($page - 1) * self::PAGE_SIZE;
        // A manual entry can move a receipt down by at most one row.
        $skipReceipts = $source === 'manual' ? 0 : max(0, $offset - count($manual));
        $offset -= $skipReceipts;
        $receipts = $source === 'manual' ? [] : $this->receipts($db, $warehouse, $search, $skipReceipts, $offset + self::PAGE_SIZE + 1);
        $entries = array_merge($manual, $receipts);
        usort($entries, static fn ($left, $right) => ($right['occurredAt'] <=> $left['occurredAt'])
            ?: ($right['source'] <=> $left['source']) ?: ($right['id'] <=> $left['id']));
        $items = array_slice($entries, $offset, self::PAGE_SIZE);
        foreach ($items as &$item) {
            if ($item['source'] === 'manual' && !$item['confirmed']) {
                $item['confirmed'] = $this->isManualChangeRecorded($db, $item);
            }
            unset($item['stockId'], $item['stockChangedAt'], $item['articleChangedAt'], $item['pantheonUserId']);
        }

        return ['items' => $items, 'hasMore' => count($entries) > $offset + self::PAGE_SIZE];
    }

    private function isManualChangeRecorded(Connection $db, array $item): bool
    {
        // A process can stop between committing the Pantheon change and confirming the journal entry.
        if (isset($item['stockChangedAt'])) {
            $stock = $db->table('dbo.tHE_Stock')->where('anQId', $item['stockId'])->first(['anStock', 'adTimeChg', 'anUserChg']);
            if (!$stock || $stock->adTimeChg !== $item['stockChangedAt'] || (int) $stock->anUserChg !== $item['pantheonUserId']
                || bccomp((string) $stock->anStock, $item['quantity'], 6) !== 0) {
                return false;
            }
        }
        if (isset($item['articleChangedAt'])) {
            $article = $db->table('dbo.tHE_SetItem')->where('acIdent', $item['code'])->first(['acName', 'adTimeChg', 'anUserChg']);

            return $article && $article->adTimeChg === $item['articleChangedAt'] && (int) $article->anUserChg === $item['pantheonUserId']
                && trim((string) $article->acName) === $item['name'];
        }

        return isset($item['stockChangedAt']);
    }

    private function receipts(Connection $db, string $warehouse, string $search, int $offset, int $limit): array
    {
        $date = 'COALESCE(move.adTimeChg, move.adTimeIns, move.adDate)';
        $quantity = 'COALESCE(NULLIF(line.anQtyConverted, 0), line.anQty)';
        $query = $db->table('dbo.tHE_Move as move')
            ->join('dbo.tHE_MoveItem as line', 'line.anMoveQId', '=', 'move.anQId')
            ->leftJoin('dbo.tPA_User as author', 'author.anUserId', '=', 'move.anUserChg')
            ->where('move.acDocType', '1000')->where('move.acPosted', 'T')->where('move.acReceiverStock', 'Y')
            ->where('move.acReceiver', $warehouse)->whereRaw("$quantity <> 0");
        if ($search !== '') {
            $pattern = '%'.strtr($search, ['[' => '[[]', '%' => '[%]', '_' => '[_]']).'%';
            $query->where(fn ($fields) => $fields->where('line.acIdent', 'like', $pattern)->orWhere('line.acName', 'like', $pattern));
        }

        return $query->select([
            'line.anQId as id', 'line.acIdent as code', 'line.acName as name', 'move.acKey as documentKey',
            'move.acKeyView as documentNumber', 'move.acDoc1 as reference', 'author.acUserId as actor',
        ])->selectRaw("$date AS occurred_at, $quantity AS delta, CASE WHEN NULLIF(line.anQtyConverted, 0) IS NULL
            THEN line.acUM ELSE COALESCE(NULLIF(LTRIM(RTRIM(line.acUMConverted)), ''), line.acUM) END AS unit")
            ->orderByRaw("$date DESC")->orderByDesc('line.anQId')->offset($offset)->limit($limit)->get()
            ->map(static fn ($row) => [
                'id' => (int) $row->id, 'source' => 'invoice', 'confirmed' => true,
                'occurredAt' => Carbon::parse($row->occurred_at, 'Europe/Sarajevo')->format('Y-m-d\TH:i:s.uP'),
                'warehouse' => $warehouse, 'code' => trim($row->code), 'name' => trim((string) $row->name),
                'unit' => trim((string) $row->unit), 'actor' => trim((string) $row->actor),
                'delta' => (string) $row->delta, 'previous' => null, 'quantity' => null,
                'documentKey' => trim($row->documentKey), 'documentNumber' => trim((string) $row->documentNumber),
                'reference' => trim((string) $row->reference),
            ])->all();
    }

    private function store(Connection $db): ProcurementStore
    {
        $identity = [$db->getConfig('host'), $db->getConfig('port'), $db->getDatabaseName()];

        return new ProcurementStore(storage_path('app/alkus/warehouse-history/'.hash('sha256', json_encode($identity, JSON_THROW_ON_ERROR))));
    }
}
