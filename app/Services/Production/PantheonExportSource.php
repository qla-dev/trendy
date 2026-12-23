<?php

namespace App\Services\Production;

use App\Services\WorkOrder\PantheonRemainderGateway;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use RuntimeException;

/** Native data is read only: packing never marks an order as dispatched. */
class PantheonExportSource
{
    public const FIRST_DELIVERY_DEADLINE = '2026-01-01';

    public function connection(): ConnectionInterface { return app(PantheonProductionSource::class)->connection(); }
    public function orderType(): string { return (string) config('ai-order-scan.default_doc_type', '0110'); }

    private function query()
    {
        return $this->connection()->table('dbo.tHE_OrderItem as i')->join('dbo.tHE_Order as o', 'o.acKey', '=', 'i.acKey')
            ->where('o.acDocType', $this->orderType())->where('i.anQty', '>', 0)
            ->select(['i.acKey', 'i.anNo', 'i.anQId', 'i.acIdent', 'i.acName', 'i.acUM', 'i.anQty', 'i.anQtyDispDoc', 'i.anPackQty',
                'i.adDeliveryDeadline as item_deadline', 'o.adDeliveryDeadline as order_deadline',
                'i.adDeliveryDate as item_delivery_date', 'o.adDeliveryDate as order_delivery_date',
                'o.acKeyView', 'o.acDoc1', 'o.acConsignee', 'o.acReceiver', 'o.acDocType']);
    }

    private function filteredQuery(array $filters)
    {
        $q = $this->query();
        if (!($filters['include_shipped'] ?? false) && ($filters['status'] ?? '') !== 'shipped') $q->whereColumn('i.anQty', '>', 'i.anQtyDispDoc');
        foreach (['customer' => 'o.acConsignee', 'order' => 'o.acKeyView', 'product' => 'i.acIdent', 'document' => 'o.acDoc1'] as $key => $column) {
            $value = trim((string) ($filters[$key] ?? ''));
            if ($value !== '') {
                $like = '%' . str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $value) . '%';
                if ($key === 'customer') $q->where(fn ($c) => $c->where('o.acConsignee', 'like', $like)->orWhere('o.acReceiver', 'like', $like));
                elseif ($key === 'order') $q->where(fn ($c) => $c->where($column, 'like', $like)->orWhere('o.acKey', 'like', $like));
                elseif ($key === 'document') $q->where(fn ($c) => $c->where('o.acDoc1', 'like', $like)->orWhere('o.acKeyView', 'like', $like)->orWhere('o.acKey', 'like', $like));
                else $q->where($column, 'like', $like);
            }
        }
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $like = '%' . str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $search) . '%';
            $q->where(fn ($columns) => $columns->where('i.acIdent', 'like', $like)
                ->orWhere('i.acName', 'like', $like)
                ->orWhere('o.acConsignee', 'like', $like)
                ->orWhere('o.acReceiver', 'like', $like)
                ->orWhere('o.acKeyView', 'like', $like)
                ->orWhere('o.acKey', 'like', $like)
                ->orWhere('o.acDoc1', 'like', $like));
        }
        // Customer decision: a shipping date never overrides a customer deadline.
        $deadline = 'CAST(COALESCE(i.adDeliveryDeadline,o.adDeliveryDeadline) AS date)';
        $from = max(self::FIRST_DELIVERY_DEADLINE, $filters['date_from'] ?? '');
        $q->whereRaw("$deadline >= ?", [$from]);
        if (!empty($filters['date_to'])) {
            $q->whereRaw("$deadline <= ?", [$filters['date_to']]);
        }
        return $q;
    }

    public function positions(array $filters): array
    {
        return $this->ordered($filters)->get()->map(fn ($r) => $this->map((array) $r))->all();
    }

    public function page(array $filters, int $limit): array
    {
        $total = (int) $this->filteredQuery($filters)->count();
        $page = min(max(1, (int) ($filters['page'] ?? 1)), max(1, (int) ceil($total / $limit)));
        $positions = $total === 0 ? [] : $this->ordered($filters)->forPage($page, $limit)
            ->get()->map(fn ($row) => $this->map((array) $row))->all();
        return compact('positions', 'total', 'page');
    }

    private function ordered(array $filters)
    {
        $query = $this->filteredQuery($filters);
        $deadline = 'CAST(COALESCE(i.adDeliveryDeadline,o.adDeliveryDeadline) AS date)';
        if (($filters['group'] ?? '') === 'customer') {
            $query->orderByRaw("COALESCE(NULLIF(LTRIM(RTRIM(o.acConsignee)), ''), LTRIM(RTRIM(o.acReceiver)), '')");
        } elseif (($filters['group'] ?? '') === 'order') {
            $query->orderBy('i.acKey');
        }
        return $query->orderByRaw("CASE WHEN $deadline IS NULL THEN 1 ELSE 0 END, $deadline")
            ->orderBy('i.acKey')->orderBy('i.anNo')->orderBy('i.anQId');
    }

    public function position(string $key, int $number, bool $lock = false): array
    {
        if ($lock) $this->connection()->select('SELECT anQId FROM dbo.tHE_OrderItem WITH(UPDLOCK,HOLDLOCK) WHERE acKey=? AND anNo=?', [$key, $number]);
        $row = $this->query()->where('i.acKey', $key)->where('i.anNo', $number)->first();
        if (!$row) throw new RuntimeException('Pozicija kupčeve narudžbe nije dostupna.');
        return $this->map((array) $row);
    }

    private function map(array $r): array
    {
        $date = fn ($v) => $v ? Carbon::parse($v)->toDateString() : null;
        return ['id' => (int) $r['anQId'], 'order_key' => trim($r['acKey']), 'position' => (int) $r['anNo'],
            'reference' => trim($r['acKey']) . '/' . $r['anNo'], 'order_number' => trim($r['acKeyView'] ?: $r['acKey']),
            'customer_document' => trim($r['acDoc1']), 'document_type' => trim($r['acDocType']),
            'customer' => trim($r['acConsignee']) ?: trim($r['acReceiver']), 'code' => trim($r['acIdent']), 'name' => trim($r['acName']), 'unit' => trim($r['acUM']),
            'required_quantity' => PantheonRemainderGateway::number($r['anQty']), 'dispatched_quantity' => PantheonRemainderGateway::number($r['anQtyDispDoc']),
            'native_package_quantity' => PantheonRemainderGateway::number($r['anPackQty']),
            'deadline' => $date($r['item_deadline'] ?: $r['order_deadline']), 'deadline_source' => $r['item_deadline'] ? 'position' : ($r['order_deadline'] ? 'order' : null),
            'planned_delivery_date' => $date($r['item_delivery_date'] ?: $r['order_delivery_date'])];
    }

    /** Dedupe explicit links; header fallback is valid only without any item links. */
    public function bindings(array $positions): array
    {
        $byOrder = [];
        foreach ($positions as $position) $byOrder[$position['order_key']][] = $position['position'];
        $links = []; $headerKeys = [];
        foreach (array_chunk(array_map('strval', array_keys($byOrder)), 500) as $chunk) {
            foreach ($this->connection()->table('dbo.tHF_LinkWOExOrderItem')->whereIn('acLnkKey', $chunk)->get(['acKey', 'acLnkKey', 'anLnkNo']) as $r)
                if (in_array((int) $r->anLnkNo, $byOrder[trim($r->acLnkKey)], true)) $links[trim($r->acLnkKey) . '/' . $r->anLnkNo][trim($r->acKey)] = true;
            $headers = $this->connection()->table('dbo.tHF_WOEx')->whereIn('acLnkKey', $chunk)->get(['acKey', 'acLnkKey', 'anLnkNo']);
            foreach ($headers as $r) if (in_array((int) $r->anLnkNo, $byOrder[trim($r->acLnkKey)], true)) $headerKeys[trim($r->acKey)] = trim($r->acLnkKey) . '/' . $r->anLnkNo;
        }
        foreach (array_chunk(array_map('strval', array_keys($headerKeys)), 500) as $chunk) {
            $explicit = $this->connection()->table('dbo.tHF_LinkWOExOrderItem')->whereIn('acKey', $chunk)->distinct()->pluck('acKey')->map(fn ($k) => trim($k))->all();
            foreach (array_diff($chunk, $explicit) as $key) $links[$headerKeys[$key]][$key] = true;
        }
        return array_map(fn ($values) => array_map('strval', array_keys($values)), $links);
    }

    public function units(array $keys): array
    {
        $result = [];
        foreach (array_chunk($keys, 500) as $chunk) foreach ($this->connection()->table('dbo.tHF_WOEx')->whereIn('acKey', $chunk)->get(['acKey', 'acUM']) as $r) $result[trim($r->acKey)] = trim($r->acUM);
        return $result;
    }

    public function lockWorkOrders(array $keys): void
    {
        sort($keys, SORT_STRING);
        foreach ($keys as $key) $this->connection()->select('SELECT acKey FROM dbo.tHF_WOEx WITH(UPDLOCK,HOLDLOCK) WHERE acKey=?', [$key]);
    }
}
