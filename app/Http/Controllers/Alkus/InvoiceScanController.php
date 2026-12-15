<?php

namespace App\Http\Controllers\Alkus;

use App\Http\Controllers\Controller;
use App\Models\AlkusInvoiceScan;
use App\Services\Alkus\CsvExport;
use App\Services\Alkus\InvoiceAmountCalculation;
use App\Services\Alkus\InvoiceScanHistory;
use App\Services\Alkus\PantheonExpenseTransfer;
use App\Services\Alkus\PantheonInvoiceArticles;
use App\Services\Alkus\PantheonInvoices;
use App\Services\Alkus\ScanInvoiceHistory;
use App\Services\Alkus\UsageCharges;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\LazyCollection;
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
    public function __construct(private PantheonExpenseTransfer $expenseTransfer, private ScanInvoiceHistory $history)
    {
    }

    private const COLUMNS = [
        'id', 'source_name', 'source_mime', 'source_path', 'status', 'created_at', 'updated_at', 'page_count',
        'estimated_tokens', 'billed_tokens', 'token_price_cents', 'error', 'calculation_source_id',
    ];
    private const HISTORY_COLUMNS = [...self::COLUMNS, 'request_id', 'draft'];

    public function index(Request $request)
    {
        [$query, $month, $filters, , $separateHelpers] = $this->filtered($request);
        $pageNumber = (int) $request->input('page', 1);
        if ($filters === []) {
            $totals = $this->totals(clone $query, $separateHelpers);
            $page = $query->latest('id')->simplePaginate(25, self::HISTORY_COLUMNS);
            $rows = $this->history->rows($page->items());
            $hasMore = $page->hasMorePages();
        } else {
            $rows = $documents = [];
            $totals = ['documents' => 0, 'replies' => 0, 'helpers' => 0, 'tokens' => 0, 'costCents' => 0];
            $offset = ($pageNumber - 1) * 25;
            $count = 0;
            foreach ($this->filteredRows($query, $filters, $separateHelpers) as $row) {
                if ($count >= $offset && count($rows) < 25) {
                    $rows[] = $row;
                }
                $count++;
                if ($row['isChatReply']) {
                    $totals['replies']++;
                } else {
                    if ($row['calculationSourceId'] !== null) {
                        $totals['helpers']++;
                    }
                    if (!$separateHelpers || $row['calculationSourceId'] === null) {
                        $documents[$row['calculationSourceId'] ?? $row['id']] = true;
                    }
                }
                $totals['tokens'] += $row['billedTokens'];
                $totals['costCents'] += $row['costCents'];
            }
            $totals['documents'] = count($documents);
            $hasMore = $count > $offset + 25;
        }

        return response()->json([
            'scans' => $rows,
            'page' => $pageNumber, 'hasMore' => $hasMore,
            'month' => $month?->format('Y-m'),
            'types' => PantheonInvoices::TYPES,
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
        $scans = $this->invoiceEntries()->whereNull('calculation_source_id')->latest('id')->limit(8)->get(self::HISTORY_COLUMNS);

        return response()->json(['scans' => $this->history->rows($scans)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request, CsvExport $csv)
    {
        [$query, , $filters, $invoices, $separateHelpers] = $this->filtered($request);
        $rows = $this->filteredRows($query, $filters, $separateHelpers)->take(10001)->collect();
        abort_if($rows->count() > 10000, 422, 'Izvoz je ograničen na 10.000 zapisa. Suzi pretragu.');
        $invoiceColumns = ['Pantheon ključ', 'Dobavljač', 'Referenca', 'Tip dokumenta', 'Datum dokumenta', 'Datum fakture',
            'Datum knjiženja', 'Datum PDV-a', 'Datum dospijeća', 'Primalac / skladište', 'Valuta', 'Osnovica', 'Ulazni PDV', 'Za plaćanje'];

        return $csv->respond($request, 'alkus-ai-usage.csv',
            ['Aktivnost / datoteka', 'Datum', 'Status', ...($invoices ? $invoiceColumns : []), 'Stranice', 'Tokeni'],
            $rows->map(function (array $summary) use ($invoices) {
                $isCalculation = $summary['calculationSourceId'] !== null;
                $label = match (true) {
                    $summary['isChatReply'] => 'Odgovor u chatu',
                    $isCalculation => 'Proračun iznosa',
                    default => ScanInvoiceHistory::LABELS[$summary['workflowStatus'] ?? $summary['status']],
                };
                $invoice = $summary['invoice'] ?? [];
                $amount = $summary['invoiceAmounts'] ?? [];
                return [
                    $summary['sourceName'], Carbon::parse($summary['historyAt'])->format('d.m.Y H:i'), $label,
                    ...($invoices ? [
                        $invoice['key'] ?? null, $invoice['supplier'] ?? null, $invoice['reference'] ?? null,
                        PantheonInvoices::TYPES[$invoice['type'] ?? ''] ?? null,
                        $invoice['document'] ?? null, $invoice['invoice'] ?? null, $invoice['posting'] ?? null,
                        $invoice['vat'] ?? null, $invoice['due'] ?? null, $invoice['warehouse'] ?? null,
                        $amount['currency'] ?? null, $amount['net'] ?? null, $amount['vat'] ?? null, $amount['total'] ?? null,
                    ] : []),
                    $isCalculation || $summary['isChatReply'] ? null : $summary['pageCount'],
                    $summary['billedTokens'],
                ];
            }));
    }

    private function filteredRows(Builder $query, array $filters, bool $separateHelpers): LazyCollection
    {
        return $query->select(self::HISTORY_COLUMNS)->lazyByIdDesc(250)->chunk(250)
            ->flatMap(function (LazyCollection $chunk) use ($filters, $separateHelpers) {
                $scans = array_values($chunk->all());
                $rows = $this->history->rows($scans);
                $searchOnly = array_intersect_key($filters, ['q' => true]);

                return $filters === [] ? $rows : array_filter($rows, function (array $row, int $index) use ($scans, $filters, $searchOnly, $separateHelpers) {
                    $invoiceFields = !$separateHelpers || (!$row['isChatReply'] && $row['calculationSourceId'] === null);

                    return $this->history->matches($row, $scans[$index], $invoiceFields ? $filters : $searchOnly);
                }, ARRAY_FILTER_USE_BOTH);
            })->values();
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
            'advance' => 'sometimes|boolean',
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
            return $this->progressResponse('catalog', 'Upis artikala nije uspio.',
                fn (callable $progress) => $this->articleResult($articles, $scan, $data['lines'], true, true, $progress));
        }

        return response()->json($this->articleResult($articles, $scan, $data['lines'], $create, $create || ($data['advance'] ?? false)))
            ->header('Cache-Control', 'private, no-store');
    }

    private function articleResult(PantheonInvoiceArticles $articles, AlkusInvoiceScan $scan, array $lines, bool $create, bool $advance, ?callable $progress = null): array
    {
        $catalog = $create ? $articles->create($lines, $progress) : $articles->check($lines);
        if (!empty($catalog['createdCodes'])) {
            Log::info('Alkus articles created from invoice scan.', [
                'user_id' => Auth::guard('alkus')->id(), 'scan_id' => $scan->id, 'codes' => $catalog['createdCodes'],
            ]);
        }
        $catalog['articleCreationEnabled'] = $articles->canCreate();
        DB::connection('mysql')->transaction(function () use ($scan, $advance, $catalog) {
            $saved = $this->invoiceEntries()->lockForUpdate()->findOrFail($scan->id);
            $draft = $saved->draft;
            $stage = $advance && $catalog['missing'] === [] ? 'articles_entered' : 'reviewed';
            if (($draft['_workflow'] ?? null) === 'articles_entered' || ($draft['_workflow'] ?? null) === $stage) {
                return;
            }
            $draft['_workflow'] = $stage;
            $saved->timestamps = false;
            $saved->update(['draft' => $draft]);
        });

        return $catalog;
    }

    private function progressResponse(string $resultKey, string $failureMessage, callable $work)
    {
        return response()->stream(function () use ($resultKey, $failureMessage, $work) {
            $previous = ignore_user_abort(true);
            try {
                $result = $work(function (int $written, int $total) {
                    $this->progressEvent(['type' => 'progress', 'written' => $written, 'total' => $total]);
                });
                $this->progressEvent(['type' => 'result', $resultKey => $result]);
            } catch (ValidationException $error) {
                $this->progressEvent(['type' => 'error', 'status' => 422, 'message' => $error->getMessage()]);
            } catch (HttpExceptionInterface $error) {
                $this->progressEvent(['type' => 'error', 'status' => $error->getStatusCode(), 'message' => $error->getMessage()]);
            } catch (Throwable $error) {
                report($error);
                $this->progressEvent(['type' => 'error', 'status' => 500, 'message' => $failureMessage]);
            } finally {
                ignore_user_abort($previous);
            }
        }, 200, ['Content-Type' => 'application/x-ndjson', 'Cache-Control' => 'private, no-store, no-transform', 'X-Accel-Buffering' => 'no']);
    }

    private function progressEvent(array $event): void
    {
        echo json_encode($event, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)."\n";
        if (ob_get_level() > 0) {
            ob_flush();
        }
        flush();
    }

    public function saveNote(Request $request, int $id)
    {
        $scan = $this->invoiceEntries()->whereNull('calculation_source_id')->findOrFail($id);
        $note = $request->validate(['note' => 'nullable|string|max:2000'])['note'] ?? null;
        $note = $note !== null && trim($note) === '' ? null : $note;
        $scan->timestamps = false;
        $scan->update(['note' => $note]);

        return response()->json(['note' => $scan->note])->header('Cache-Control', 'private, no-store');
    }

    public function updateArticle(Request $request, PantheonInvoiceArticles $articles)
    {
        $data = $request->validate([
            'code' => 'required|string|max:30',
            'name' => 'required|string|max:80',
        ]);
        $user = Auth::guard('alkus')->user();
        $result = $articles->updateArticle($data['code'], $data['name'], (string) $user->username);
        Log::info('Alkus article renamed from invoice scan.', ['user_id' => $user->id, 'code' => $result['id']]);

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    public function searchArticles(Request $request, PantheonInvoiceArticles $articles)
    {
        $filter = $request->validate(['q' => 'nullable|string|max:80', 'page' => 'nullable|integer|min:1|max:10000']);

        return response()->json($articles->search($filter['q'] ?? '', (int) ($filter['page'] ?? 1))
            + ['editEnabled' => $articles->canCreate()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function transferPreview(Request $request, int $id)
    {
        $scan = $this->invoiceEntries()->whereNull('calculation_source_id')->findOrFail($id);
        abort_unless($scan->state() === 'completed' && $scan->draft, 422, 'Nacrt još nije dostupan.');
        $date = $request->validate(['date' => 'required|date_format:Y-m-d'])['date'];
        try {
            $options = $this->expenseTransfer->preview($date);
        } catch (RuntimeException $error) {
            if ($error instanceof HttpExceptionInterface) {
                throw $error;
            }
            report($error);
            abort(502, 'Sljedeći Pantheon broj trenutno nije dostupan.');
        }

        return response()->json(['options' => $options])->header('Cache-Control', 'private, no-store');
    }

    public function transferExpense(Request $request, int $id)
    {
        abort_unless($this->expenseTransfer->enabled(), 403, 'Prijenos je dostupan samo u Alkus testnoj bazi.');
        $scan = $this->invoiceEntries()->whereNull('calculation_source_id')->findOrFail($id);
        abort_unless($scan->state() === 'completed' && $scan->draft, 422, 'Nacrt još nije dostupan.');
        $draft = $request->validate([
            'draft' => 'required|array',
            'draft.supplier' => 'required|string|max:80',
            'draft.reference' => 'required|string|max:50',
            'draft.date' => 'required|date_format:Y-m-d',
            'draft.dueDate' => 'nullable|date_format:Y-m-d',
            'draft.documentType' => 'required|in:'.implode(',', array_keys(PantheonInvoices::TYPES)),
            'draft.expectedKey' => ['required', 'regex:/^[A-Za-z0-9]{13}$/D'],
            'draft.currency' => 'required|in:KM,BAM',
            'draft.net' => 'required|numeric|min:0|max:999999999999',
            'draft.vat' => 'required|numeric|min:0|max:999999999999',
            'draft.total' => 'required|numeric|gt:0|max:999999999999',
            'draft.additionalDiscountPct' => 'nullable|numeric|between:0,100',
            'draft.additionalDiscountAmount' => 'nullable|numeric|between:0,999999999999',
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

        $user = Auth::guard('alkus')->user();
        $transfer = function (?callable $progress = null) use ($scan, $draft, $user) {
            try {
                $result = $this->expenseTransfer->transfer($scan->request_id, $draft, (string) $user->username, $progress);
                if (!empty($result['duplicate'])) {
                    DB::connection('mysql')->transaction(function () use ($scan, $result) {
                        $saved = $this->invoiceEntries()->lockForUpdate()->findOrFail($scan->id);
                        $draft = $saved->draft;
                        $draft['_duplicate'] = $result;
                        $saved->timestamps = false;
                        $saved->update(['draft' => $draft]);
                    });
                    return $result;
                }
                Log::info('Alkus invoice transferred to Pantheon.', [
                    'user_id' => $user->id, 'scan_id' => $scan->id, 'document_key' => $result['key'],
                ]);
                return $result;
            } catch (RuntimeException $error) {
                report($error);
                abort(502, 'Pantheon nije potvrdio prijenos. Provjerite podatke ili pokušajte ponovo.');
            }
        };

        if ($request->boolean('progress')) {
            return $this->progressResponse('transfer', 'Prijenos nije uspio.', $transfer);
        }

        $result = $transfer();
        return !empty($result['duplicate']) ? response()->json([
            'code' => 'duplicate_reference', 'existing' => $result,
            'message' => 'Faktura s ovim brojem već postoji za tog dobavljača u Pantheonu.',
        ], 409) : response()->json(['transfer' => $result]);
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
        $transferStatus = $scan->calculation_source_id === null
            ? $this->expenseTransfer->reviewStatus($scan->request_id, $scan->draft['supplier'] ?? null) : [];
        return response()->json([
            'scan' => $scan->summary(), 'draft' => $scan->draft,
            'optimization' => $scan->optimization, 'requestedOptimization' => $scan->requested_optimization,
            'duplicate' => ($transferStatus['transfer'] ?? null) ? null : ($scan->draft['_duplicate'] ?? null),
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
        $text = 'nullable|string|max:80';
        $number = 'nullable|numeric|between:-999999999999,999999999999';
        $filter = $request->validate([
            'q' => 'nullable|string|max:80',
            'type' => 'nullable|in:invoices,conversations',
            'activities' => 'nullable|array|min:1|max:3',
            'activities.*' => 'required|distinct|in:invoices,conversations,helpers',
            'page' => 'nullable|integer|min:1',
            'month' => ['nullable', 'regex:/^(?:current|[1-9]\d{3}-(?:0[1-9]|1[0-2]))$/D'],
        ]);
        $activities = $filter['activities'] ?? [];
        $invoices = $activities !== [] ? in_array('invoices', $activities, true) : ($filter['type'] ?? null) === 'invoices';
        $invoiceRules = $invoices ? [
            'key' => $text, 'supplier' => $text, 'reference' => $text, 'item' => $text, 'warehouse' => $text,
            'documentType' => 'nullable|in:1000,1200', 'currency' => 'nullable|string|max:15',
            'status' => 'nullable|in:'.implode(',', array_keys(ScanInvoiceHistory::LABELS)),
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d',
            'dateBy' => 'nullable|in:'.implode(',', array_keys(PantheonInvoices::DATES)),
            'amountMin' => $number, 'amountMax' => $number, 'vatMin' => $number, 'vatMax' => $number,
            'vatRate' => 'nullable|numeric|between:0,100', 'discount' => 'nullable|in:has,none',
            'linked' => 'nullable|in:has,none', 'referenceState' => 'nullable|in:has,none',
        ] : [];
        $filter += $request->validate($invoiceRules);
        foreach ([['from', 'to'], ['amountMin', 'amountMax'], ['vatMin', 'vatMax']] as [$min, $max]) {
            abort_if(isset($filter[$min], $filter[$max]) && $filter[$min] > $filter[$max], 422,
                'Početna vrijednost filtera mora biti manja ili jednaka završnoj.');
        }
        $query = $this->visible();
        if ($activities !== []) {
            $query->where(function (Builder $query) use ($activities) {
                foreach ($activities as $activity) {
                    $query->orWhere(function (Builder $branch) use ($activity) {
                        match ($activity) {
                            'invoices' => $branch->where('source_mime', '<>', AlkusInvoiceScan::CHAT_USAGE_MIME)->whereNull('calculation_source_id'),
                            'conversations' => $branch->where('source_mime', AlkusInvoiceScan::CHAT_USAGE_MIME),
                            'helpers' => $branch->where('source_mime', '<>', AlkusInvoiceScan::CHAT_USAGE_MIME)->whereNotNull('calculation_source_id'),
                        };
                    });
                }
            });
        } else {
            match ($filter['type'] ?? null) {
                'invoices' => $query->where('source_mime', '<>', AlkusInvoiceScan::CHAT_USAGE_MIME),
                'conversations' => $query->where('source_mime', AlkusInvoiceScan::CHAT_USAGE_MIME),
                default => null,
            };
        }
        $month = match ($filter['month'] ?? null) {
            null => null,
            'current' => Carbon::now('Europe/Sarajevo')->startOfMonth(),
            default => Carbon::createFromFormat('!Y-m', $filter['month'], 'Europe/Sarajevo'),
        };
        if ($month !== null) {
            $this->inMonth($query, $month);
        }
        if ($invoiceRules === [] && !empty($filter['q'])) {
            $pattern = '%'.strtr(Str::lower($filter['q']), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->whereRaw("LOWER(source_name) LIKE ? ESCAPE '!'", [$pattern]);
        }

        $invoiceFilters = array_intersect_key($filter, $invoiceRules === [] ? [] : $invoiceRules + ['q' => $text]);
        return [$query, $month, array_filter($invoiceFilters, fn ($value) => $value !== null && $value !== ''), $invoices, $activities !== []];
    }

    private function inMonth(Builder $query, Carbon $month): Builder
    {
        return $query->whereRaw('('.UsageCharges::DATE.') >= ? AND ('.UsageCharges::DATE.') < ?', [
            $month->toDateTimeString(), $month->copy()->addMonth()->toDateTimeString(),
        ]);
    }

    private function totals(Builder $query, bool $separateHelpers = false): array
    {
        $document = $separateHelpers ? 'CASE WHEN calculation_source_id IS NULL THEN id END' : 'COALESCE(calculation_source_id, id)';
        $totals = $query->toBase()->selectRaw(
            "COUNT(DISTINCT CASE WHEN source_mime <> ? THEN $document END) AS documents, "
            .'COUNT(CASE WHEN source_mime = ? THEN 1 END) AS replies, '
            .'COUNT(CASE WHEN calculation_source_id IS NOT NULL THEN 1 END) AS helpers, '
            .'COALESCE(SUM(billed_tokens), 0) AS tokens, COALESCE(SUM(billed_tokens * token_price_cents), 0) AS cost_cents',
            [AlkusInvoiceScan::CHAT_USAGE_MIME, AlkusInvoiceScan::CHAT_USAGE_MIME],
        )->first();

        return ['documents' => (int) $totals->documents, 'replies' => (int) $totals->replies, 'helpers' => (int) $totals->helpers,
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
