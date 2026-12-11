<?php

namespace App\Services\SaraAi;

use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PantheonReports
{
    private const REPORTS = ['production_status', 'production_trend', 'work_orders', 'sales_trend', 'sales_customers', ...Mj2Report::REPORTS];

    public function __construct(private Mj2Report $mj2) {}

    public function tool(): array
    {
        return ['type' => 'function', 'function' => [
            'name' => 'trendy_report',
            'description' => 'Pantheon Trendy: production_status broji RN po statusu, production_trend po mjesecu otvaranja, work_orders traži RN po broju, proizvodu, kupcu ili nazivu, sales_trend i sales_customers broje narudžbe kupaca. mj2 daje postkalkulaciju sumarno po proizvodima (ispis 4B3). worker_margin obračunava raspodijeljenu proizvodnu maržu po radniku i RN iz faktura, prijema i evidentiranih minuta. Oba izvještaja imaju tabelu i Excel.',
            'parameters' => [
                'type' => 'object', 'additionalProperties' => false,
                'required' => ['report', 'from', 'to'],
                'properties' => [
                    'report' => ['type' => 'string', 'enum' => self::REPORTS],
                    'from' => ['type' => 'string', 'description' => 'Početni datum dokumenta, YYYY-MM-DD.'],
                    'to' => ['type' => 'string', 'description' => 'Završni datum dokumenta, uključivo, YYYY-MM-DD.'],
                    'search' => ['type' => 'string', 'description' => 'Pojam za work_orders. Za mj2 i worker_margin ostavi prazno osim ako korisnik navede zasebnu, tačnu šifru proizvoda (npr. W753188). MJ2, JM2 i 4B3 su nazivi ispisa.'],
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
            if (in_array($data['report'], Mj2Report::REPORTS, true)) {
                $filters = ['report' => $data['report'], 'from' => $data['from'], 'to' => $data['to'], 'search' => Mj2Report::productFilter($data['search'] ?? null)];
                $result = $this->mj2->build(...$filters);
                $title = $data['report'] === 'mj2' ? 'MJ2 · Postkalkulacija po proizvodima' : 'Proizvodna marža po radniku';
                $preview = "**$title · {$data['from']} – {$data['to']}**\n\n".$this->mj2->preview($data['report'], $result);

                return $filters + ['summary' => $result['summary'], 'inline_mj2' => $preview,
                    'download_url' => route('sara-ai.mj2', $filters, false)];
            }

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
        $search = trim($data['search'] ?? '');
        $workOrderKey = $report === 'work_orders' ? $this->workOrderKey($search) : null;

        $rows = match ($report) {
            'production_trend', 'sales_trend' => $query->selectRaw("$month AS period, COUNT(*) AS broj")
                ->groupByRaw($month)->orderBy('period')->get(),
            'production_status' => $query->selectRaw("$status AS status, COUNT(*) AS broj")
                ->groupByRaw($status)->orderByDesc('broj')->get(),
            'sales_customers' => $query->selectRaw("$customer AS kupac, COUNT(*) AS broj")
                ->groupByRaw($customer)->orderByDesc('broj')->orderBy('kupac')->limit(16)->get(),
            'work_orders' => $this->workOrders($query, $search, $workOrderKey, $status, $customer),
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

        $result = ['from' => $data['from'], 'to' => $data['to'], 'report' => $report,
            'truncated' => $truncated, 'rows' => $rows->all()];
        if ($workOrderKey !== null && $rows->count() === 1) {
            $row = $rows->first();
            if (trim($row->pantheon_key) === $workOrderKey || trim((string) $row->nalog) === rtrim($search, '?')) {
                $result['inline_work_order'] = true;
            }
        }

        return $result;
    }

    private function workOrderKey(string $search): ?string
    {
        if (!preg_match('/^([0-9]{2})-?(600[01])-?([0-9]{6,7})\??$/D', $search, $number)) {
            return null;
        }

        // Pantheon can display six serial digits while storing seven in acKey.
        return $number[1].$number[2].str_pad($number[3], 7, '0', STR_PAD_LEFT);
    }

    private function workOrders($query, string $search, ?string $workOrderKey, string $status, string $customer)
    {
        if ($search !== '') {
            $query->where(function ($matches) use ($search, $workOrderKey, $customer) {
                $pattern = '%'.strtr($search, ['[' => '[[]', '%' => '[%]', '_' => '[_]']).'%';
                $matches->where('acKey', 'like', $pattern)->orWhere('acKeyView', 'like', $pattern)
                    ->orWhere('acIdent', 'like', $pattern)->orWhere('acName', 'like', $pattern)
                    ->orWhereRaw("$customer LIKE ?", [$pattern]);

                if ($workOrderKey !== null) {
                    $matches->orWhere('acKey', $workOrderKey);
                }
            });
        }

        return $query->selectRaw("acKey AS pantheon_key, acKeyView AS nalog, $customer AS kupac, acIdent AS proizvod,
            acName AS naziv, CAST(adDate AS date) AS datum, anPlanQty AS planirano, anProducedQty AS proizvedeno, $status AS status")
            ->orderByDesc('adDate')->orderByDesc('acKey')->limit(16)->get();
    }
}
