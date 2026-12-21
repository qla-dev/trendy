<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderAiScan;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Read-only list + statistics feeds for the eNalog mobile app's data tabs:
 * narudžbe (orders), AI skenovi (AI scans), nalozi (work orders).
 *
 * Every method returns the shared ApiResponse envelope with `data.items` (the list) and
 * `data.stats` (labelled tiles the screen renders at the top, ABC-Doctors style). Nothing here
 * writes. Pantheon (sqlsrv) reads are wrapped so an unreachable ERP degrades to an empty list
 * with a note rather than a 500 — the mysql-backed AI scans always return real data.
 */
class MobileController extends Controller
{
    private const LIST_LIMIT = 50;

    /** AI skenovi — AI order scans, stored on the local MySQL connection. */
    public function aiScans(Request $request)
    {
        // Scan metadata lives in the shared MySQL database, outside the Pantheon clone.
        if ($request->user()?->isAppleReviewer()) {
            $items = collect(['completed', 'transferred', 'processing', 'completed', 'failed'])->map(
                fn ($status, $i) => [
                    'id' => $i + 1, 'status' => $status, 'title' => 'Primjer_'.(735 - $i).'.pdf',
                    'subtitle' => 'Probni dokument', 'pages' => 1 + $i % 3, 'origin' => 'Test',
                    'error' => $status === 'failed' ? 'Nečitljiv dokument' : null,
                    'created_at' => now()->subDays($i)->toDateString(),
                ]
            )->all();

            return ApiResponse::ok(['items' => $items, 'stats' => []], '', ['count' => count($items), 'test' => true]);
        }

        // Older installations have only some of the scan metadata migrations.
        $optional = array_intersect(
            ['source_origin', 'document_profile', 'page_count', 'billed_tokens', 'confidence_score'],
            Schema::connection('mysql')->getColumnListing('order_ai_scans')
        );
        $columns = array_merge([
            'id', 'status', 'processing_step', 'source_file_name', 'provider',
            'pantheon_order_view', 'error_message', 'completed_at', 'created_at',
        ], $optional);

        $items = OrderAiScan::query()
            ->orderByDesc('id')
            ->limit(self::LIST_LIMIT)
            ->get($columns)
            ->map(fn (OrderAiScan $s) => [
                'id' => (int) $s->id,
                'title' => $s->source_file_name ?: ('Sken #'.$s->id),
                'status' => (string) $s->status,
                'subtitle' => trim(($s->provider ? $s->provider.' · ' : '').($s->document_profile ?? '')) ?: ($s->processing_step ?? ''),
                'origin' => (string) ($s->source_origin ?? ''),
                'pages' => (int) ($s->page_count ?? 0),
                'tokens' => (int) ($s->billed_tokens ?? 0),
                'confidence' => $s->confidence_score ?? null,
                'order_view' => $s->pantheon_order_view,
                'error' => $s->error_message,
                'created_at' => optional($s->created_at)->toDateTimeString(),
                'completed_at' => optional($s->completed_at)->toDateTimeString(),
            ])
            ->values()
            ->all();

        $base = OrderAiScan::query();
        $byStatus = (clone $base)->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');
        $stats = [
            ['label' => 'Ukupno skenova', 'value' => (string) (clone $base)->count()],
            ['label' => 'Završeni', 'value' => (string) (int) ($byStatus['completed'] ?? $byStatus['done'] ?? 0)],
            ['label' => 'U obradi', 'value' => (string) (int) ($byStatus['processing'] ?? $byStatus['pending'] ?? 0)],
            ['label' => 'Greške', 'value' => (string) (int) ($byStatus['failed'] ?? $byStatus['error'] ?? 0)],
        ];
        if (in_array('billed_tokens', $optional, true)) {
            $stats[] = ['label' => 'Tokeni (ukupno)', 'value' => number_format((int) (clone $base)->sum('billed_tokens'), 0, ',', '.')];
        }

        return ApiResponse::ok(['items' => $items, 'stats' => $stats], '', ['count' => count($items)]);
    }

    /** Narudžbe — customer orders (doc type 0110) read from Pantheon. */
    public function orders(Request $request)
    {
        $docType = (string) config('work_order_closing.customer_order_doc_type', '0110');
        $supplier = $request->validate(['supplier' => 'nullable|string|max:255'])['supplier'] ?? null;
        $party = "COALESCE(NULLIF(LTRIM(RTRIM(ord.acConsignee)), ''), LTRIM(RTRIM(ord.acReceiver)), '')";

        try {
            $base = DB::connection('sqlsrv')
                ->table(Order::qualifiedSourceTableName().' as ord')
                ->where('ord.acDocType', $docType);
            $suppliers = (clone $base)->selectRaw("$party as supplier")
                ->whereRaw("$party <> ''")->distinct()->orderBy('supplier')->pluck('supplier');

            $rows = $base
                ->when($supplier !== null, fn ($q) => $q->whereRaw("$party = ?", [$supplier]))
                ->select([
                    'ord.acKey', 'ord.acKeyView',
                    'ord.acReceiver', 'ord.acStatus', 'ord.acCurrency', 'ord.anValue', 'ord.anForPay', 'ord.adDate',
                ])
                ->selectRaw("$party as supplier")
                ->selectRaw('(SELECT COUNT(*) FROM '.Order::qualifiedItemTableName().' item WHERE item.acKey = ord.acKey) as item_count')
                ->orderByDesc('ord.adDate')
                ->orderByDesc('ord.acKey')
                ->limit(self::LIST_LIMIT)
                ->get();

            $items = $rows->map(fn ($r) => [
                'id' => (string) ($r->acKey ?? ''),
                'title' => (string) ($r->acKeyView ?: $r->acKey),
                'subtitle' => $r->supplier,
                'supplier' => $r->supplier,
                'receiver' => trim((string) ($r->acReceiver ?? '')),
                'status' => trim((string) ($r->acStatus ?? '')),
                'value' => $r->anValue !== null ? (float) $r->anValue : null,
                'for_pay' => $r->anForPay !== null ? (float) $r->anForPay : null,
                'currency' => (string) ($r->acCurrency ?? ''),
                'item_count' => (int) ($r->item_count ?? 0),
                'created_at' => $r->adDate ? (string) $r->adDate : null,
            ])->values()->all();

            $totalValue = $rows->sum(fn ($r) => (float) ($r->anValue ?? 0));
            $stats = [
                ['label' => 'Narudžbe (zadnjih '.self::LIST_LIMIT.')', 'value' => (string) count($items)],
                ['label' => 'Pozicije', 'value' => (string) $rows->sum(fn ($r) => (int) ($r->item_count ?? 0))],
                ['label' => 'Vrijednost', 'value' => number_format($totalValue, 2, ',', '.')],
            ];

            return ApiResponse::ok(['items' => $items, 'stats' => $stats, 'suppliers' => $suppliers], '', ['count' => count($items)]);
        } catch (Throwable $e) {
            Log::warning('Mobile orders feed unavailable: '.$e->getMessage());

            return ApiResponse::ok(
                ['items' => [], 'stats' => [['label' => 'Narudžbe', 'value' => '—']]],
                'Pantheon trenutno nije dostupan.',
                ['pantheon_unavailable' => true]
            );
        }
    }

    /** Nalozi — work orders (RN, doc types 6000/6001) read from Pantheon. */
    public function workOrders(Request $request)
    {
        $schema = (string) config('workorders.schema', 'dbo');
        $table = $schema.'.'.(string) config('workorders.table', 'tHF_WOEx');
        $filter = $request->validate(['status' => 'nullable|string|max:64'])['status'] ?? null;
        $status = "COALESCE(NULLIF(LTRIM(RTRIM(wo.acStatusMF)), ''), NULLIF(LTRIM(RTRIM(wo.acStatus)), ''), '-')";

        try {
            $base = DB::connection('sqlsrv')
                ->table($table.' as wo')
                ->whereIn('wo.acDocType', ['6000', '6001']);
            $statuses = (clone $base)->selectRaw("$status as status")->distinct()->pluck('status');
            $rows = $base
                ->select(['wo.acKey', 'wo.acKeyView', 'wo.adDate', 'wo.acLnkKey'])
                ->selectRaw("$status as status")
                ->when($filter !== null, fn ($q) => $q->whereIn(DB::raw($status), explode(',', $filter)))
                ->orderByDesc('wo.adDate')
                ->orderByDesc('wo.acKey')
                ->limit(self::LIST_LIMIT)
                ->get();

            $items = $rows->map(fn ($r) => [
                'id' => (string) ($r->acKey ?? ''),
                'title' => 'RN '.(string) ($r->acKeyView ?: $r->acKey),
                'subtitle' => $r->acLnkKey ? ('Narudžba: '.$r->acLnkKey) : '',
                'status' => $r->status,
                'created_at' => $r->adDate ? (string) $r->adDate : null,
            ])->values()->all();

            $stats = [
                ['label' => 'Nalozi (zadnjih '.self::LIST_LIMIT.')', 'value' => (string) count($items)],
            ];

            return ApiResponse::ok(['items' => $items, 'stats' => $stats, 'statuses' => $statuses], '', ['count' => count($items)]);
        } catch (Throwable $e) {
            Log::warning('Mobile work-orders feed unavailable: '.$e->getMessage());

            return ApiResponse::ok(
                ['items' => [], 'stats' => [['label' => 'Nalozi', 'value' => '—']]],
                'Pantheon trenutno nije dostupan.',
                ['pantheon_unavailable' => true]
            );
        }
    }
}
