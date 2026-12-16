<?php

namespace App\Services\Production;

use App\Services\WorkOrder\ProjectedProductionDateCalculator;
use App\Services\WorkOrder\WorkOrderClosingCalculator;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/** Reads native identities only. A catalogue entry is never a physical shipment. */
class PantheonProductionSource
{
    public function connection(): ConnectionInterface
    {
        return DB::connection(config('services.work_order.target_connection', 'work_order_target'));
    }

    public function candidates(string $search, int $page = 1): array
    {
        $query = $this->connection()->table('dbo.tHF_WOEx')->whereRaw("LTRIM(RTRIM(ISNULL(acCostDrv,''))) <> ''");
        if ($search === '') $query->where(fn ($q) => $q->where('acStatusMF', '<>', 'Z')->orWhereNull('acStatusMF'));
        else $query->where(function ($q) use ($search) {
            $like = '%' . str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $search) . '%';
            foreach (['acKey', 'acKeyView', 'acLnkKey', 'acIdent', 'acCostDrv'] as $column) $q->orWhere($column, 'like', $like);
        });
        $total = (clone $query)->count();
        return ['keys' => $query->orderByDesc('acKey')->offset(($page - 1) * 50)->limit(50)->pluck('acKey')->map(fn ($key) => trim($key))->all(),
            'total' => $total, 'page' => $page, 'per_page' => 50];
    }

    public function workOrders(array $keys, bool $lock = false): array
    {
        $keys = array_values(array_unique($keys)); sort($keys, SORT_STRING);
        $orders = [];
        foreach (array_chunk($keys, 500) as $chunk) {
            $table = $lock ? DB::raw('dbo.tHF_WOEx AS w WITH (UPDLOCK,HOLDLOCK)') : 'dbo.tHF_WOEx as w';
            $rows = $this->connection()->table($table)->whereIn('w.acKey', $chunk)
                ->orderBy('w.acKey')->get(['w.acKey', 'w.acKeyView', 'w.acIdent', 'w.acCostDrv', 'w.acStatusMF', 'w.anPlanQty', 'w.acLnkKey', 'w.anLnkNo']);
            $catalogue = $this->connection()->table('dbo.tHE_CostDrv')->whereIn('acCostDrv', $rows->pluck('acCostDrv')->unique())
                ->get(['anQId', 'acCostDrv', 'acName', 'anFieldNA', 'acConsignee'])->keyBy('acCostDrv');
            $links = $this->connection()->table('dbo.tHF_LinkWOExOrderItem as l')
                ->leftJoin('dbo.tHE_OrderItem as oi', fn ($q) => $q->on('oi.acKey', '=', 'l.acLnkKey')->on('oi.anNo', '=', 'l.anLnkNo'))
                ->whereIn('l.acKey', $chunk)->get(['l.acKey', 'l.acLnkKey', 'l.anLnkNo', 'oi.anQId as order_item_qid'])->groupBy('acKey');
            foreach ($rows as $row) {
                $key = trim($row->acKey); $code = (string) $row->acCostDrv;
                $protection = $catalogue[$code] ?? null;
                $positions = [];
                foreach ($links[$row->acKey] ?? [] as $link) {
                    $reference = trim($link->acLnkKey) . '/' . $link->anLnkNo;
                    $positions[$reference] = ['order_key' => trim($link->acLnkKey), 'position' => (int) $link->anLnkNo,
                        'order_item_qid' => $link->order_item_qid === null ? null : (int) $link->order_item_qid];
                }
                if (!$positions && trim($row->acLnkKey) !== '' && (int) $row->anLnkNo > 0) {
                    $positions[] = ['order_key' => trim($row->acLnkKey), 'position' => (int) $row->anLnkNo, 'order_item_qid' => null];
                }
                $orders[$key] = ['key' => $key, 'number' => trim($row->acKeyView ?: $row->acKey), 'product_code' => trim($row->acIdent),
                    'plan_quantity' => bcadd(WorkOrderClosingCalculator::decimal($row->anPlanQty), '0', 6),
                    'status' => trim($row->acStatusMF), 'protection_code' => $code, 'order_positions' => array_values($positions),
                    'protection' => $protection ? ['id' => (int) $protection->anQId, 'code' => $code, 'name' => trim($protection->acName ?: $code),
                        'preferred_provider' => trim($protection->acConsignee),
                        'weeks' => (int) $protection->anFieldNA > 0 ? (int) $protection->anFieldNA
                            : app(ProjectedProductionDateCalculator::class)->weeksForProtection($code, (int) $protection->anQId)] : null];
            }
        }
        return $orders;
    }

    public function providers(string $search = ''): array
    {
        $query = $this->providerQuery();
        if ($search !== '') {
            $like = '%' . str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $search) . '%';
            $query->where(fn ($q) => $q->where('acSubject', 'like', $like)->orWhere('acName2', 'like', $like));
        }
        return $query->orderBy('acSubject')->limit(40)->get(['anQId', 'acSubject', 'acName2'])->map(fn ($r) => $this->providerRow($r))->all();
    }

    public function provider(int $id): ?array
    {
        $row = $this->providerQuery()->where('anQId', $id)->first(['anQId', 'acSubject', 'acName2']);
        return $row ? $this->providerRow($row) : null;
    }

    private function providerQuery()
    {
        return $this->connection()->table('dbo.tHE_SetSubj')->where('acSupplier', 'T')->where('acActive', 'T')
            ->whereRaw("LTRIM(RTRIM(acSubject)) <> ''");
    }

    private function providerRow(object $row): array
    {
        return ['id' => (int) $row->anQId, 'code' => trim($row->acSubject), 'name' => trim($row->acName2 ?: $row->acSubject)];
    }
}
