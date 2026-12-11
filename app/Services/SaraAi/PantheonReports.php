<?php

namespace App\Services\SaraAi;

use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PantheonReports
{
    private const REPORTS = ['production_status', 'production_trend', 'work_orders', 'sales_trend', 'sales_customers'];

    public function tool(): array
    {
        return ['type' => 'function', 'function' => [
            'name' => 'trendy_report',
            'description' => 'Pantheon Trendy: production_status broji RN po statusu za datum otvaranja, production_trend prikazuje broj RN po mjesecu otvaranja, work_orders traži RN po broju, proizvodu, kupcu ili nazivu i vraća do 15 rezultata, sales_trend broji narudžbe kupaca po mjesecu, sales_customers rangira do 15 kupaca po broju narudžbi.',
            'parameters' => [
                'type' => 'object', 'additionalProperties' => false,
                'required' => ['report', 'from', 'to'],
                'properties' => [
                    'report' => ['type' => 'string', 'enum' => self::REPORTS],
                    'from' => ['type' => 'string', 'description' => 'Početni datum dokumenta, YYYY-MM-DD.'],
                    'to' => ['type' => 'string', 'description' => 'Završni datum dokumenta, uključivo, YYYY-MM-DD.'],
                    'search' => ['type' => 'string', 'description' => 'Opcionalni pojam samo za work_orders.'],
                ],
            ],
        ]];
    }

    public function run(mixed $input, array &$sources): array
    {
        $validator = Validator::make(is_array($input) ? $input : [], [
            'report' => 'required|in:'.implode(',', self::REPORTS),
            'from' => 'required|date_format:Y-m-d',
            'to' => 'required|date_format:Y-m-d|after_or_equal:from',
            'search' => 'nullable|string|max:100',
        ]);
        if ($validator->fails()) {
            return ['error' => 'Izaberite izvještaj i važeći raspon datuma.'];
        }
        $data = $validator->validated();
        $end = Carbon::parse($data['to'])->addDay();
        if ($end->diffInDays(Carbon::parse($data['from'])) > 732) {
            return ['error' => 'Jedan upit može obuhvatiti najviše dvije godine.'];
        }

        try {
            return $this->query($data, $end, $sources);
        } catch (QueryException $exception) {
            report($exception);

            return ['error' => 'Podaci iz Pantheona trenutno nisu dostupni.'];
        }
    }

    private function query(array $data, Carbon $end, array &$sources): array
    {
        $report = $data['report'];
        $sales = str_starts_with($report, 'sales_');
        $table = $sales ? config('workorders.orders_table') : config('workorders.table');
        $connection = trim((string) config('services.work_order.target_connection'));
        $query = DB::connection($connection ?: 'work_order_target')->table(config('workorders.schema').'.'.$table)
            ->where('adDate', '>=', $data['from'])->where('adDate', '<', $end->toDateString());
        $query->whereIn('acDocType', $sales ? ['0110'] : ['6000', '6001']);
        $month = 'CONVERT(char(7), adDate, 120)';
        $status = 'UPPER(LTRIM(RTRIM(acStatusMF)))';
        $customer = "COALESCE(NULLIF(LTRIM(RTRIM(acConsignee)), ''), LTRIM(RTRIM(acReceiver)))";
        $limited = in_array($report, ['work_orders', 'sales_customers'], true);

        $rows = match ($report) {
            'production_trend', 'sales_trend' => $query->selectRaw("$month AS period, COUNT(*) AS broj")
                ->groupByRaw($month)->orderBy('period')->get(),
            'production_status' => $query->selectRaw("$status AS status, COUNT(*) AS broj")
                ->groupByRaw($status)->orderByDesc('broj')->get(),
            'sales_customers' => $query->selectRaw("$customer AS kupac, COUNT(*) AS broj")
                ->groupByRaw($customer)->orderByDesc('broj')->orderBy('kupac')->limit(16)->get(),
            'work_orders' => $this->workOrders($query, trim($data['search'] ?? ''), $status, $customer),
        };

        $truncated = $limited && $rows->count() > 15;
        if ($truncated) {
            $rows->pop();
        }
        if ($report === 'work_orders') {
            foreach ($rows as $row) {
                $key = trim($row->pantheon_key);
                $sources[$key] = ['key' => $key, 'reference' => trim((string) $row->nalog) ?: $key,
                    'url' => route('app-invoice-preview', ['id' => $key], false)];
            }
        }

        return ['from' => $data['from'], 'to' => $data['to'], 'report' => $report,
            'truncated' => $truncated, 'rows' => $rows->all()];
    }

    private function workOrders($query, string $search, string $status, string $customer)
    {
        if ($search !== '') {
            $query->where(function ($matches) use ($search, $customer) {
                $pattern = '%'.strtr($search, ['[' => '[[]', '%' => '[%]', '_' => '[_]']).'%';
                $matches->where('acKey', 'like', $pattern)->orWhere('acKeyView', 'like', $pattern)
                    ->orWhere('acIdent', 'like', $pattern)->orWhere('acName', 'like', $pattern)
                    ->orWhereRaw("$customer LIKE ?", [$pattern]);

                if (preg_match('/^([0-9]{2})-?(600[01])-?([0-9]{6,7})\??$/D', $search, $number)) {
                    // Pantheon can display six serial digits while storing seven in acKey.
                    $key = $number[1].$number[2].str_pad($number[3], 7, '0', STR_PAD_LEFT);
                    $matches->orWhere('acKey', $key);
                }
            });
        }

        return $query->selectRaw("acKey AS pantheon_key, acKeyView AS nalog, $customer AS kupac, acIdent AS proizvod,
            acName AS naziv, CAST(adDate AS date) AS datum, anPlanQty AS planirano, anProducedQty AS proizvedeno, $status AS status")
            ->orderByDesc('adDate')->orderByDesc('acKey')->limit(16)->get();
    }
}
