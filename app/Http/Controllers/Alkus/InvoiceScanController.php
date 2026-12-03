<?php

namespace App\Http\Controllers\Alkus;

use App\Http\Controllers\Controller;
use App\Models\AlkusInvoiceScan;
use App\Services\Alkus\CsvExport;
use App\Services\Alkus\InvoiceAmountCalculation;
use App\Services\Alkus\InvoiceScanHistory;
use App\Services\Alkus\UsageCharges;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class InvoiceScanController extends Controller
{
    private const COLUMNS = [
        'id', 'source_name', 'source_mime', 'source_path', 'status', 'created_at', 'updated_at', 'page_count',
        'estimated_tokens', 'billed_tokens', 'token_price_cents', 'error', 'calculation_source_id',
    ];
    private const LABELS = ['processing' => 'U obradi', 'completed' => 'Očitano', 'failed' => 'Neuspjelo'];

    public function index(Request $request)
    {
        [$query, $month] = $this->filtered($request);
        $totals = $this->totals(clone $query);
        $page = $query->latest('id')->simplePaginate(25, self::COLUMNS);

        return response()->json([
            'scans' => collect($page->items())->map(fn (AlkusInvoiceScan $scan) => $scan->summary()),
            'page' => $page->currentPage(), 'hasMore' => $page->hasMorePages(),
            'month' => $month?->format('Y-m'),
            'totals' => $totals,
            'tokenPriceCents' => InvoiceScanHistory::TOKEN_PRICE_CENTS,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function monthlyUsage()
    {
        $month = Carbon::now('Europe/Sarajevo')->startOfMonth();
        $totals = $this->totals($this->inMonth($this->visible(), $month));

        return response()->json([
            'month' => $month->format('Y-m'),
            'tokens' => $totals['tokens'],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function costs(UsageCharges $charges)
    {
        $current = Carbon::now('Europe/Sarajevo')->startOfMonth();
        $rows = $charges->grouped(Auth::guard('alkus')->user(), $current->copy()->addMonth());

        return response()->json([
            'currentMonth' => $current->format('Y-m'),
            'rows' => $rows->map(fn ($row) => [
                'month' => $row->month, 'category' => $row->category,
                'tokens' => (int) $row->tokens, 'costCents' => (int) $row->cost_cents,
            ]),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function recent()
    {
        $scans = $this->invoiceEntries()->whereNull('calculation_source_id')->latest('id')->limit(8)->get(self::COLUMNS);

        return response()->json(['scans' => $scans->map(fn (AlkusInvoiceScan $scan) => $scan->summary())])
            ->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request, CsvExport $csv)
    {
        [$query] = $this->filtered($request);
        $scans = $query->latest('id')->limit(10001)->get(self::COLUMNS);
        abort_if($scans->count() > 10000, 422, 'Izvoz je ograničen na 10.000 zapisa. Suzi pretragu.');

        return $csv->respond($request, 'alkus-ai-usage.csv',
            ['Aktivnost / datoteka', 'Datum', 'Status', 'Stranice', 'Tokeni'],
            $scans->map(function (AlkusInvoiceScan $scan) {
                $summary = $scan->summary();
                $isCalculation = $summary['calculationSourceId'] !== null;
                $label = match (true) {
                    $summary['isChatReply'] => 'Odgovor u chatu',
                    $isCalculation => 'Proračun iznosa',
                    default => self::LABELS[$summary['status']],
                };

                return [
                    $scan->source_name, $scan->historyAt()->format('d.m.Y H:i'),
                    $label, $isCalculation || $summary['isChatReply'] ? null : $summary['pageCount'],
                    $summary['billedTokens'],
                ];
            }));
    }

    public function show(int $id)
    {
        return $this->draftResponse($this->invoiceEntries()->findOrFail($id));
    }

    public function calculateAmounts(int $id)
    {
        $scan = DB::connection('mysql')->transaction(function () use ($id) {
            $scan = $this->invoiceEntries()->whereNull('calculation_source_id')->lockForUpdate()->findOrFail($id);
            abort_unless($scan->state() === 'completed' && $scan->draft, 422, 'Nacrt još nije dostupan.');
            $draft = $scan->draft;
            $lines = array_map([InvoiceAmountCalculation::class, 'fill'], $draft['lines']);
            if ($lines === $draft['lines']) {
                return $scan;
            }
            $draft['lines'] = $lines;
            $scan->timestamps = false;
            $scan->update(['draft' => $draft]);
            $scan->timestamps = true;

            AlkusInvoiceScan::create([
                'user_id' => $scan->user_id,
                'request_id' => (string) Str::uuid(),
                'status' => 'completed',
                'source_name' => $scan->source_name,
                'source_mime' => $scan->source_mime,
                'calculation_source_id' => $scan->id,
                'page_count' => 0,
                'estimated_tokens' => 2,
                'billed_tokens' => 2,
                'token_price_cents' => InvoiceScanHistory::TOKEN_PRICE_CENTS,
            ]);

            return $scan;
        });

        return $this->draftResponse($scan);
    }

    private function draftResponse(AlkusInvoiceScan $scan)
    {
        return response()->json([
            'scan' => $scan->summary(), 'draft' => $scan->draft,
            'optimization' => $scan->optimization, 'requestedOptimization' => $scan->requested_optimization,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function source(Request $request, int $id)
    {
        $scan = $this->visible()->findOrFail($id);
        $disk = Storage::disk('local');
        abort_unless($scan->source_path && $disk->exists($scan->source_path), 404);

        return $disk->response($scan->source_path, $scan->source_name, [
            'Content-Type' => $scan->source_mime, 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], $request->boolean('preview') ? 'inline' : 'attachment');
    }

    private function filtered(Request $request): array
    {
        $filter = $request->validate([
            'q' => 'nullable|string|max:80',
            'page' => 'nullable|integer|min:1',
            'month' => ['nullable', 'regex:/^(?:current|[1-9]\d{3}-(?:0[1-9]|1[0-2]))$/D'],
        ]);
        $query = $this->visible();
        $month = match ($filter['month'] ?? null) {
            null => null,
            'current' => Carbon::now('Europe/Sarajevo')->startOfMonth(),
            default => Carbon::createFromFormat('!Y-m', $filter['month'], 'Europe/Sarajevo'),
        };
        if ($month !== null) {
            $this->inMonth($query, $month);
        }
        if (!empty($filter['q'])) {
            $pattern = '%'.strtr(Str::lower($filter['q']), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->whereRaw("LOWER(source_name) LIKE ? ESCAPE '!'", [$pattern]);
        }

        return [$query, $month];
    }

    private function inMonth(Builder $query, Carbon $month): Builder
    {
        return $query->whereRaw('('.UsageCharges::DATE.') >= ? AND ('.UsageCharges::DATE.') < ?', [
            $month->toDateTimeString(), $month->copy()->addMonth()->toDateTimeString(),
        ]);
    }

    private function totals(Builder $query): array
    {
        $totals = $query->toBase()->selectRaw(
            'COUNT(DISTINCT CASE WHEN source_mime <> ? THEN COALESCE(calculation_source_id, id) END) AS documents, '
            .'COALESCE(SUM(billed_tokens), 0) AS tokens, COALESCE(SUM(billed_tokens * token_price_cents), 0) AS cost_cents',
            [AlkusInvoiceScan::CHAT_USAGE_MIME],
        )->first();

        return ['documents' => (int) $totals->documents, 'tokens' => (int) $totals->tokens, 'costCents' => (int) $totals->cost_cents];
    }

    private function invoiceEntries(): Builder
    {
        return $this->visible()->where('source_mime', '<>', AlkusInvoiceScan::CHAT_USAGE_MIME);
    }

    private function visible(): Builder
    {
        $user = Auth::guard('alkus')->user();

        return AlkusInvoiceScan::query()->when(!$user->canManageAlkusUsers(), fn (Builder $query) => $query->where('user_id', $user->id));
    }
}
