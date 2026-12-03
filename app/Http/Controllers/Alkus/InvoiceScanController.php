<?php

namespace App\Http\Controllers\Alkus;

use App\Http\Controllers\Controller;
use App\Models\AlkusInvoiceScan;
use App\Services\Alkus\CsvExport;
use App\Services\Alkus\InvoiceAmountCalculation;
use App\Services\Alkus\InvoiceScanHistory;
use App\Services\Alkus\PantheonExpenseTransfer;
use App\Services\Alkus\PantheonInvoiceArticles;
use App\Services\Alkus\UsageCharges;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class InvoiceScanController extends Controller
{
    public function __construct(private PantheonExpenseTransfer $expenseTransfer)
    {
    }

    private const COLUMNS = [
        'id', 'source_name', 'source_mime', 'source_path', 'status', 'created_at', 'updated_at', 'page_count',
        'estimated_tokens', 'billed_tokens', 'token_price_cents', 'error', 'calculation_source_id',
    ];
    private const LABELS = ['processing' => 'U obradi', 'completed' => 'Očitano', 'failed' => 'Neuspjelo'];

    public function index(Request $request)
    {
        [$query, $month] = $this->filtered($request);
        $totals = $this->totals(clone $query);
        $page = $query->latest('id')->simplePaginate(25, [...self::COLUMNS, 'draft']);

        return response()->json([
            'scans' => collect($page->items())->map(function (AlkusInvoiceScan $scan) {
                $summary = $scan->summary();
                $draft = $scan->draft;
                if ($summary['status'] === 'completed' && !$summary['isChatReply'] && $summary['calculationSourceId'] === null && is_array($draft)) {
                    $summary['invoiceAmounts'] = InvoiceAmountCalculation::historyTotals($draft);
                }

                return $summary;
            }),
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

    public function articles(Request $request, int $id, PantheonInvoiceArticles $articles)
    {
        $scan = $this->invoiceEntries()->whereNull('calculation_source_id')->findOrFail($id);
        abort_unless($scan->state() === 'completed' && $scan->draft, 422, 'Nacrt još nije dostupan.');
        $data = $request->validate([
            'create' => 'sometimes|boolean',
            'lines' => 'required|array|max:250',
            'lines.*' => 'required|array',
            'lines.*.name' => 'nullable|string|max:350',
            'lines.*.pantheonCode' => 'nullable|string|max:16',
            'lines.*.unit' => 'nullable|string|max:20',
            'lines.*.vatPct' => 'nullable|numeric',
        ]);
        abort_unless(array_is_list($data['lines']), 422, 'Stavke fakture moraju biti poredane u listi.');

        $create = $data['create'] ?? false;
        if ($create && $request->boolean('progress')) {
            return response()->stream(function () use ($articles, $data, $scan) {
                $previous = ignore_user_abort(true);
                try {
                    $catalog = $this->articleResult($articles, $scan, $data['lines'], true, function (int $written, int $total) {
                        $this->articleEvent(['type' => 'progress', 'written' => $written, 'total' => $total]);
                    });
                    $this->articleEvent(['type' => 'result', 'catalog' => $catalog]);
                } catch (ValidationException $error) {
                    $this->articleEvent(['type' => 'error', 'status' => 422, 'message' => $error->getMessage()]);
                } catch (HttpExceptionInterface $error) {
                    $this->articleEvent(['type' => 'error', 'status' => $error->getStatusCode(), 'message' => $error->getMessage()]);
                } catch (Throwable $error) {
                    report($error);
                    $this->articleEvent(['type' => 'error', 'status' => 500, 'message' => 'Upis artikala nije uspio.']);
                } finally {
                    ignore_user_abort($previous);
                }
            }, 200, ['Content-Type' => 'application/x-ndjson', 'Cache-Control' => 'private, no-store, no-transform', 'X-Accel-Buffering' => 'no']);
        }

        return response()->json($this->articleResult($articles, $scan, $data['lines'], $create))
            ->header('Cache-Control', 'private, no-store');
    }

    private function articleResult(PantheonInvoiceArticles $articles, AlkusInvoiceScan $scan, array $lines, bool $create, ?callable $progress = null): array
    {
        $catalog = $create ? $articles->create($lines, $progress) : $articles->check($lines);
        if (!empty($catalog['createdCodes'])) {
            Log::info('Alkus articles created from invoice scan.', [
                'user_id' => Auth::guard('alkus')->id(), 'scan_id' => $scan->id, 'codes' => $catalog['createdCodes'],
            ]);
        }
        $catalog['articleCreationEnabled'] = $articles->canCreate();

        return $catalog;
    }

    private function articleEvent(array $event): void
    {
        echo json_encode($event, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)."\n";
        if (ob_get_level() > 0) {
            ob_flush();
        }
        flush();
    }

    public function searchArticles(Request $request, PantheonInvoiceArticles $articles)
    {
        $filter = $request->validate(['q' => 'nullable|string|max:80', 'page' => 'nullable|integer|min:1|max:10000']);

        return response()->json($articles->search($filter['q'] ?? '', (int) ($filter['page'] ?? 1)))
            ->header('Cache-Control', 'private, no-store');
    }

    public function transferExpense(Request $request, int $id, PantheonInvoiceArticles $articles)
    {
        abort_unless($this->expenseTransfer->enabled(), 403, 'Prijenos je dostupan samo u Alkus testnoj bazi.');
        $scan = $this->invoiceEntries()->whereNull('calculation_source_id')->findOrFail($id);
        abort_unless($scan->state() === 'completed' && $scan->draft, 422, 'Nacrt još nije dostupan.');
        $draft = $request->validate([
            'draft' => 'required|array',
            'draft.supplier' => 'required|string|max:80',
            'draft.reference' => 'required|string|max:50',
            'draft.date' => 'required|date_format:Y-m-d',
            'draft.currency' => 'required|in:KM,BAM',
            'draft.net' => 'required|numeric|min:0|max:999999999999',
            'draft.vat' => 'required|numeric|min:0|max:999999999999',
            'draft.total' => 'required|numeric|gt:0|max:999999999999',
            'draft.lines' => 'required|array|max:250',
            'draft.lines.*.code' => 'nullable|string|max:350',
            'draft.lines.*.name' => 'required|string|max:350',
            'draft.lines.*.pantheonCode' => 'nullable|string|max:16',
            'draft.lines.*.quantity' => 'required|numeric|gt:0',
            'draft.lines.*.unitPrice' => 'required|numeric|min:0',
            'draft.lines.*.discountPct' => 'nullable|numeric|between:0,100',
            'draft.lines.*.vatPct' => 'required|numeric|in:0,17',
        ])['draft'];
        abort_unless(array_is_list($draft['lines']), 422, 'Stavke fakture moraju biti poredane u listi.');
        abort_if($articles->check($draft['lines'])['missing'], 422, 'Upiši nedostajuće artikle prije prijenosa.');

        try {
            $user = Auth::guard('alkus')->user();
            $transfer = $this->expenseTransfer->transfer($scan->request_id, $draft, (string) $user->username);
            Log::info('Alkus invoice transferred to Pantheon.', [
                'user_id' => $user->id, 'scan_id' => $scan->id, 'document_key' => $transfer['key'],
            ]);
        } catch (RuntimeException $error) {
            report($error);
            abort(502, 'Pantheon nije potvrdio prijenos. Provjerite podatke ili pokušajte ponovo.');
        }

        return response()->json(['transfer' => $transfer]);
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
        $transferStatus = $scan->calculation_source_id === null ? $this->expenseTransfer->reviewStatus($scan->request_id) : [];
        return response()->json([
            'scan' => $scan->summary(), 'draft' => $scan->draft,
            'optimization' => $scan->optimization, 'requestedOptimization' => $scan->requested_optimization,
        ] + $transferStatus)->header('Cache-Control', 'private, no-store');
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
            'type' => 'nullable|in:invoices,conversations',
            'page' => 'nullable|integer|min:1',
            'month' => ['nullable', 'regex:/^(?:current|[1-9]\d{3}-(?:0[1-9]|1[0-2]))$/D'],
        ]);
        $query = $this->visible();
        match ($filter['type'] ?? null) {
            'invoices' => $query->where('source_mime', '<>', AlkusInvoiceScan::CHAT_USAGE_MIME),
            'conversations' => $query->where('source_mime', AlkusInvoiceScan::CHAT_USAGE_MIME),
            default => null,
        };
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
            .'COUNT(CASE WHEN source_mime = ? THEN 1 END) AS replies, '
            .'COALESCE(SUM(billed_tokens), 0) AS tokens, COALESCE(SUM(billed_tokens * token_price_cents), 0) AS cost_cents',
            [AlkusInvoiceScan::CHAT_USAGE_MIME, AlkusInvoiceScan::CHAT_USAGE_MIME],
        )->first();

        return ['documents' => (int) $totals->documents, 'replies' => (int) $totals->replies,
            'tokens' => (int) $totals->tokens, 'costCents' => (int) $totals->cost_cents];
    }

    private function invoiceEntries(): Builder
    {
        return $this->visible()->where('source_mime', '<>', AlkusInvoiceScan::CHAT_USAGE_MIME);
    }

    private function visible(): Builder
    {
        $user = Auth::guard('alkus')->user();

        return AlkusInvoiceScan::query()->visibleTo($user);
    }
}
