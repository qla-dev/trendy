<?php

namespace App\Services\SaraAi;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PantheonReports
{
    private const REPORTS = ['production_status', 'production_trend', 'work_orders', 'sales_trend', 'sales_customers', 'sales_delivery_value', 'sales_overdue', ...Mj2Report::REPORTS];

    public function __construct(private Mj2Report $mj2) {}

    public function tool(): array
    {
        return ['type' => 'function', 'function' => [
            'name' => 'trendy_report',
            'description' => 'Pantheon Trendy. production_status i production_trend broje RN, work_orders traži RN. '
                .'sales_trend broji narudžbe po mjesecu. sales_customers rangira kupce po broju narudžbi u periodu prema datumu narudžbe. Vraća broj i vrijednost bez PDV-a u KM po kupcu i zbir za prikazane kupce. '
                .'sales_delivery_value daje naručenu i preostalu vrijednost bez PDV-a u KM po mjesecu roka isporuke. sales_overdue broji pozicije koje trenutno kasne s isporukom. '
                .'mj2 je postkalkulacija po proizvodima (4B3), a2i je Postkalkulacija - Lejla po RN i proizvodu s radnicima. worker_margin je izvještaj profitabilnosti i marže s imenima i finansijskim iznosima po radniku. worker_activity je evidencija radnika i minuta po proizvodu ili RN.',
            'parameters' => [
                'type' => 'object', 'additionalProperties' => false,
                'required' => ['report'],
                'properties' => [
                    'report' => ['type' => 'string', 'enum' => self::REPORTS],
                    'from' => ['type' => 'string', 'description' => 'Početak perioda YYYY-MM-DD. Obavezan osim za sales_overdue bez zadanog perioda. Za sales_overdue i sales_delivery_value filtrira rok isporuke.'],
                    'to' => ['type' => 'string', 'description' => 'Završni datum uključivo YYYY-MM-DD. Obavezan uz from. Samo za sales_overdue možeš izostaviti oba datuma za sva trenutna kašnjenja.'],
                    'search' => ['type' => 'string', 'description' => 'Za sales_* tačan naziv jednog kupca, izostavi za sve kupce. Pojam za work_orders. Za mj2, a2i i worker_margin tačna šifra proizvoda. Za worker_activity tačna šifra proizvoda ili broj RN.'],
                    'top' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 15, 'description' => 'Samo za sales_customers. Broj prvih kupaca po broju narudžbi za prikaz i zbir.'],
                ],
            ],
        ]];
    }

    public function run(mixed $input, array &$sources): array
    {
        if (!is_array($input) || array_diff_key($input, $this->tool()['function']['parameters']['properties'])) {
            return ['error' => 'Nepodržan parametar. Za jednog kupca koristi search, a za broj kupaca u sales_customers koristi top.'];
        }
        $validator = Validator::make($input, [
            'report' => 'required|in:'.implode(',', self::REPORTS),
            'from' => 'required_unless:report,sales_overdue|required_with:to|date_format:Y-m-d',
            'to' => 'required_unless:report,sales_overdue|required_with:from|date_format:Y-m-d|after_or_equal:from',
            'search' => 'nullable|string|max:100',
            'top' => 'prohibited_unless:report,sales_customers|integer|between:1,15',
        ]);
        if ($validator->fails()) {
            return ['error' => 'Provjeri izvještaj i datume. Samo sales_overdue može bez oba datuma. top (1–15) vrijedi samo za sales_customers.'];
        }
        $data = $validator->validated();
        $search = trim($data['search'] ?? '');
        if ($search !== '' && in_array($data['report'], ['production_status', 'production_trend'], true)) {
            return ['error' => 'Ovaj zbirni izvještaj o proizvodnji ne podržava search.'];
        }
        $end = isset($data['to']) ? Carbon::parse($data['to'])->addDay() : null;
        if ($end && $end->diffInDays(Carbon::parse($data['from'])) > 732) {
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

            if (str_starts_with($data['report'], 'sales_')) {
                $db = DB::connection(config('services.work_order.target_connection') ?: 'work_order_target');
                unset($data['search']);
                $data['customer'] = $search === '' ? null : $search;

                return $data + match ($data['report']) {
                    'sales_customers' => (new SalesDeliveryValue())->byCustomer($db, $data['from'], $end, $search, $data['top'] ?? 15),
                    'sales_delivery_value' => (new SalesDeliveryValue())->build($db, $data['from'], $end, $search),
                    'sales_overdue' => $this->overdue($db, $data['from'] ?? null, $end, $search),
                    'sales_trend' => $this->salesTrend($db, $data['from'], $end, $search),
                };
            }

            return $this->query($data, $end, $sources);
        } catch (QueryException $exception) {
            report($exception);

            return ['error' => 'Podaci iz Pantheona trenutno nisu dostupni.'];
        }
    }

    private function salesOrders(ConnectionInterface $db, string $search): Builder
    {
        $query = $db->table(config('workorders.schema').'.'.config('workorders.orders_table').' as h')
            ->where('h.acDocType', '0110');
        if ($search !== '') {
            $query->whereRaw(SalesDeliveryValue::CUSTOMER.' = ?', [$search]);
        }

        return $query;
    }

    private function salesTrend(ConnectionInterface $db, string $from, Carbon $end, string $search): array
    {
        $month = 'CONVERT(char(7), h.adDate, 120)';
        $rows = $this->salesOrders($db, $search)
            ->where('h.adDate', '>=', $from)->where('h.adDate', '<', $end->toDateString())
            ->selectRaw("$month AS period, COUNT(*) AS broj")->groupByRaw($month)->orderBy('period')->get();

        return ['rows' => $rows->all(), 'truncated' => false];
    }

    private function overdue(ConnectionInterface $db, ?string $from, ?Carbon $end, string $search): array
    {
        $today = now('Europe/Sarajevo');
        $deadline = SalesDeliveryValue::DEADLINE;
        $query = $this->salesOrders($db, $search)
            ->join(config('workorders.schema').'.'.config('workorders.order_items_table').' as i', 'i.acKey', '=', 'h.acKey')
            ->whereIn('h.acStatus', ['1', '2', 'E'])
            ->where('i.anQty', '>', 0)->whereRaw('COALESCE(i.anQtyDispDoc, 0) < i.anQty')
            ->whereRaw("$deadline < ?", [$today->toDateString()]);
        if ($from !== null) {
            $query->whereRaw("$deadline >= ? AND $deadline < ?", [$from, $end->toDateString()]);
        }
        $rows = $query->selectRaw("YEAR($deadline) AS due_year, COUNT(*) AS overdue_lines,
                SUM(CASE WHEN h.acStatus = '1' THEN 1 ELSE 0 END) AS status_1_lines")
            ->groupByRaw("YEAR($deadline)")->orderByDesc('due_year')->get()
            ->map(fn ($row) => array_map('intval', (array) $row));

        return [
            'as_of' => $today->toDateString(),
            'overdue_lines' => (int) $rows->sum('overdue_lines'),
            'current_year_lines' => $rows->firstWhere('due_year', $today->year)['overdue_lines'] ?? 0,
            'rows' => $rows->all(),
            'scope' => 'Evidentirane pozicije narudžbi 0110 u statusima 1, 2 i E s rokom prije današnjeg dana i neotpremljenom količinom. Svaka djelimično otpremljena pozicija se broji jednom. status_1_lines je dio ukupnog broja. Stare rokove prikaži odvojeno od tekuće godine.',
        ];
    }

    private function query(array $data, Carbon $end, array &$sources): array
    {
        $report = $data['report'];
        $table = config('workorders.table');
        $connection = trim((string) config('services.work_order.target_connection'));
        $query = DB::connection($connection ?: 'work_order_target')->table(config('workorders.schema').'.'.$table)
            ->where('adDate', '>=', $data['from'])->where('adDate', '<', $end->toDateString());
        $query->whereIn('acDocType', ['6000', '6001']);
        $month = 'CONVERT(char(7), adDate, 120)';
        $status = 'UPPER(LTRIM(RTRIM(acStatusMF)))';
        $customer = "COALESCE(NULLIF(LTRIM(RTRIM(acConsignee)), ''), LTRIM(RTRIM(acReceiver)))";
        $search = trim($data['search'] ?? '');
        $workOrderKey = $report === 'work_orders' ? self::workOrderKey($search) : null;

        $rows = match ($report) {
            'production_trend' => $query->selectRaw("$month AS period, COUNT(*) AS broj")
                ->groupByRaw($month)->orderBy('period')->get(),
            'production_status' => $query->selectRaw("$status AS status, COUNT(*) AS broj")
                ->groupByRaw($status)->orderByDesc('broj')->get(),
            'work_orders' => $this->workOrders($query, $search, $workOrderKey, $status, $customer),
        };

        $truncated = $report === 'work_orders' && $rows->count() > 15;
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
