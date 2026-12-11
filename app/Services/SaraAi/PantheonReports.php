<?php

namespace App\Services\SaraAi;

use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PantheonReports
{
    private const REPORTS = ['production_status', 'production_trend', 'work_orders', 'sales_trend', 'sales_customers', 'sales_delivery_value', ...Mj2Report::REPORTS];

    public function __construct(private Mj2Report $mj2) {}

    public function tool(): array
    {
        return ['type' => 'function', 'function' => [
            'name' => 'trendy_report',
            'description' => 'Pantheon Trendy: production_status i production_trend broje RN, work_orders traži RN, sales_trend i sales_customers broje narudžbe. sales_delivery_value daje naručenu i preostalu vrijednost bez PDV-a u KM po mjesecu roka isporuke. mj2 je postkalkulacija po proizvodima (4B3), a2i je Postkalkulacija - Lejla po RN i proizvodu s radnicima. worker_margin je izvještaj profitabilnosti i marže s imenima i finansijskim iznosima po radniku. worker_activity je evidencija radnika i minuta po proizvodu ili RN.',
            'parameters' => [
                'type' => 'object', 'additionalProperties' => false,
                'required' => ['report', 'from', 'to'],
                'properties' => [
                    'report' => ['type' => 'string', 'enum' => self::REPORTS],
                    'from' => ['type' => 'string', 'description' => 'Početni datum, YYYY-MM-DD. Za sales_delivery_value filtrira rok isporuke.'],
                    'to' => ['type' => 'string', 'description' => 'Završni datum, uključivo, YYYY-MM-DD. Za sales_delivery_value filtrira rok isporuke.'],
                    'search' => ['type' => 'string', 'description' => 'Pojam za work_orders. Za mj2, a2i i worker_margin prihvata tačnu šifru proizvoda. Za worker_activity prihvata tačnu šifru proizvoda ili broj RN.'],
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
                [$title, $label] = match ($data['report']) {
                    'a2i' => ['A2I · Postkalkulacija - Lejla', 'Preuzmi A2I'],
                    'worker_activity' => ['Evidencija rada po radniku', 'Preuzmi evidenciju rada'],
                    'worker_margin' => ['Proizvodna marža po radniku', 'Preuzmi maržu po radniku'],
                    'mj2' => ['MJ2 · Postkalkulacija po proizvodima', 'Preuzmi MJ2'],
                };
                $subject = $filters['search'] === '' ? '' : ' · '.$this->mj2->inlineText($filters['search']);
                $preview = "**$title · {$data['from']} – {$data['to']}$subject**\n\n".$this->mj2->preview($data['report'], $result);

                return $filters + ['summary' => $result['summary'], 'inline_mj2' => $preview,
                    'download_url' => route('sara-ai.mj2', $filters, false), 'download_label' => $label];
            }

            if ($data['report'] === 'sales_delivery_value') {
                $db = DB::connection(config('services.work_order.target_connection') ?: 'work_order_target');

                return $data + (new SalesDeliveryValue())->build($db, $data['from'], $end);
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
        $workOrderKey = $report === 'work_orders' ? self::workOrderKey($search) : null;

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

    public static function workOrderKey(string $search): ?string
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
