<?php

namespace App\Http\Controllers\Alkus;

use App\Http\Controllers\Controller;
use App\Models\AlkusInvoiceScan;
use App\Services\Alkus\CsvExport;
use App\Services\Alkus\InvoicePromptCatalog;
use App\Services\Alkus\PantheonExpenseTransfer;
use App\Services\Alkus\PantheonInvoices;
use App\Services\Alkus\SupplierOptimizationRequests;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Dotenv\Exception\ExceptionInterface as DotenvException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use RuntimeException;

class InvoiceController extends Controller
{
    public function index(Request $request, PantheonInvoices $pantheon)
    {
        $filters = $this->filters($request);
        [$invoices, $options] = $this->read(function () use ($pantheon, $filters) {
            if (isset($filters['origin'])) {
                $page = Paginator::resolveCurrentPage();
                $rows = $this->invoicesByOrigin($pantheon, $filters)->skip(($page - 1) * 25)->take(26)->all();
                return [new Paginator($rows, 25, $page), $pantheon->options()];
            }

            $page = $pantheon->page($filters);
            $this->setInvoiceOrigins($page->items());
            return [$page, $pantheon->options()];
        });

        return response()->json([
            'types' => PantheonInvoices::TYPES,
            'options' => $options,
            'invoices' => $invoices->items(),
            'page' => $invoices->currentPage(),
            'hasMore' => $invoices->hasMorePages(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request, PantheonInvoices $pantheon, CsvExport $csv)
    {
        $filters = $this->filters($request);
        $rows = $this->read(function () use ($pantheon, $filters) {
            if (isset($filters['origin'])) {
                return $this->invoicesByOrigin($pantheon, $filters)->take(10001)->collect();
            }
            $rows = $pantheon->export($filters);
            $this->setInvoiceOrigins($rows);
            return $rows;
        });
        abort_if($rows->count() > 10000, 422, 'Izvoz je ograničen na 10.000 faktura. Suzi filtere pa pokušaj ponovo.');
        $columns = [
            'acKey' => 'Pantheon ključ', 'adTimeIns' => 'Datum unosa u Pantheon', 'adDate' => 'Datum dokumenta', 'acIssuer' => 'Dobavljač', 'acDoc1' => 'Referenca',
            'acDocType' => 'Tip dokumenta', 'origin' => 'Porijeklo', 'acCurrency' => 'Valuta', 'anVATIn' => 'Ulazni PDV', 'anForPay' => 'Za plaćanje',
            'acVerifyStatus' => 'Status provjere', 'acReceiver' => 'Primalac / skladište', 'adDateDoc1' => 'Datum fakture',
            'adDateInv' => 'Datum knjiženja', 'adDateVAT' => 'Datum PDV-a', 'adDateDue' => 'Datum dospijeća',
        ];

        return $csv->respond($request, 'alkus-ulazne-fakture.csv', array_values($columns), $rows->map(fn ($row) =>
            array_map(function ($key) use ($row) {
                $value = trim((string) $row->{$key});
                return str_starts_with($key, 'ad') ? substr($value, 0, 10) : $value;
            }, array_keys($columns))));
    }

    public function suppliers(Request $request, PantheonInvoices $pantheon, SupplierOptimizationRequests $requests)
    {
        $filters = $request->validate(['q' => 'nullable|string|max:80', 'page' => 'nullable|integer|min:1', 'optimized' => 'sometimes|boolean']);
        $profiles = InvoicePromptCatalog::profiles();
        $page = $this->read(function () use ($pantheon, $profiles, $filters) {
            $query = $pantheon->supplierQuery($filters['q'] ?? null);
            $number = (int) ($filters['page'] ?? 1);
            $perPage = 25;
            if (!($filters['optimized'] ?? false)) {
                return $query->simplePaginate($perPage, ['*'], 'page', $number);
            }

            $rows = $this->optimizedSuppliers($query->cursor(), $profiles)
                ->skip(($number - 1) * $perPage)->take($perPage + 1)->values()->all();

            return new Paginator($rows, $perPage, $number);
        });

        return response()->json([
            'suppliers' => array_map(function ($row) use ($profiles, $requests) {
                $supplier = $this->supplierSummary($row);
                $profile = InvoicePromptCatalog::findProfile($supplier['name'], $profiles);

                return $supplier + [
                    'optimizationProfile' => $profile,
                    'optimizationRequested' => $profile === null && $requests->exists((int) $row->anQId),
                ];
            }, $page->items()),
            'page' => $page->currentPage(), 'hasMore' => $page->hasMorePages(),
            'editEnabled' => $this->read(fn () => $pantheon->canModify()),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function requestSupplierOptimization(int $supplierId, PantheonInvoices $pantheon, SupplierOptimizationRequests $requests)
    {
        $supplier = $this->read(fn () => $pantheon->supplierQuery(null)->where('anQId', $supplierId)->first());
        abort_if($supplier === null, 404, 'Dobavljač nije pronađen.');

        $name = trim((string) $supplier->acSubject);
        $profile = InvoicePromptCatalog::matchedProfile($name, null);
        if ($profile === null) {
            try {
                $requests->request($supplierId, $name, (int) Auth::guard('alkus')->id());
            } catch (LockTimeoutException $exception) {
                abort(503, 'Zahtjev je u obradi. Pokušajte ponovo.');
            }
        }

        return response()->json([
            'optimizationProfile' => $profile,
            'optimizationRequested' => $profile === null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function exportSuppliers(Request $request, PantheonInvoices $pantheon, CsvExport $csv)
    {
        $filters = $request->validate(['q' => 'nullable|string|max:80', 'optimized' => 'sometimes|boolean']);
        $rows = $this->read(function () use ($pantheon, $filters) {
            $query = $pantheon->supplierQuery($filters['q'] ?? null);

            return ($filters['optimized'] ?? false)
                ? $this->optimizedSuppliers($query->cursor(), InvoicePromptCatalog::profiles())->take(10001)->collect()
                : $query->limit(10001)->get();
        });
        abort_if($rows->count() > 10000, 422, 'Suzi pretragu na najviše 10.000 dobavljača.');

        return $csv->respond($request, 'alkus-dobavljaci.csv', ['Dobavljač', 'Šifra', 'Adresa', 'Pošta', 'Država', 'JIB'],
            $rows->map(fn ($row) => array_slice(array_values($this->supplierSummary($row)), 1)));
    }

    private function optimizedSuppliers(LazyCollection $rows, array $profiles): LazyCollection
    {
        return $rows->filter(fn ($row) => InvoicePromptCatalog::findProfile((string) $row->acSubject, $profiles) !== null);
    }

    private function supplierSummary(object $row): array
    {
        return [
            'id' => (string) $row->anQId, 'name' => trim((string) $row->acSubject),
            'code' => trim((string) $row->acCode), 'address' => trim((string) $row->acAddress),
            'post' => trim((string) $row->acPost), 'country' => trim((string) $row->acCountry),
            'taxId' => trim((string) $row->acJIBCode),
        ];
    }

    private function filters(Request $request): array
    {
        $text = 'nullable|string|max:80';
        $number = 'nullable|numeric|between:-999999999999,999999999999';
        $date = 'nullable|date_format:Y-m-d';
        $filters = $request->validate([
            'q' => $text, 'key' => $text, 'supplier' => $text, 'reference' => $text, 'item' => $text, 'warehouse' => $text,
            'supplierId' => 'nullable|integer|min:1',
            'type' => 'nullable|in:1000,1200', 'currency' => 'nullable|string|max:15', 'status' => 'nullable|string|max:12',
            'from' => $date, 'to' => $date, 'dateBy' => 'nullable|in:'.implode(',', array_keys(PantheonInvoices::DATES)),
            'amountMin' => $number, 'amountMax' => $number, 'vatMin' => $number, 'vatMax' => $number,
            'vatRate' => 'nullable|numeric|between:0,100', 'discount' => 'nullable|in:has,none',
            'linked' => 'nullable|in:has,none', 'referenceState' => 'nullable|in:has,none',
            'origin' => 'nullable|in:orderflow,pantheon',
            'sort' => 'nullable|in:'.implode(',', array_keys(PantheonInvoices::SORT)), 'dir' => 'nullable|in:asc,desc',
        ]);
        foreach ([['from', 'to'], ['amountMin', 'amountMax'], ['vatMin', 'vatMax']] as [$min, $max]) {
            abort_if(isset($filters[$min], $filters[$max]) && $filters[$min] > $filters[$max], 422,
                'Početna vrijednost filtera mora biti manja ili jednaka završnoj.');
        }
        return $filters;
    }

    public function show(string $key, PantheonInvoices $pantheon)
    {
        $document = $this->read(fn () => $pantheon->document($key));
        abort_if($document === null, 404);
        $requestId = $this->scanRequestId($document['invoice']);
        $user = Auth::guard('alkus')->user();
        $hasLinkedScan = false;
        if ($user && $requestId !== null) {
            $scan = $this->linkedScans()->visibleTo($user)->where('request_id', $requestId)
                ->first(['id', 'note', 'source_name', 'source_mime', 'source_path']);
            if ($scan !== null) {
                $hasLinkedScan = true;
                $document['scanId'] = $scan->id;
                $document['note'] = $scan->note;
                $document['source'] = ['id' => $scan->id, 'sourceName' => $scan->source_name,
                    'sourceMime' => $scan->source_mime, 'hasSource' => $scan->source_path !== null];
            }
        }
        if (!$hasLinkedScan) {
            $document['note'] = DB::connection('mysql')->table('alkus_pantheon_invoice_notes')
                ->where('pantheon_key', strtolower(trim($document['invoice']['acKey'])))->value('note');
        }
        $document['statusChangeEnabled'] = $this->read(fn () => $pantheon->canModify());

        return response()->json([
            'types' => PantheonInvoices::TYPES,
            'document' => $document,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function setStatus(Request $request, string $key, PantheonInvoices $pantheon)
    {
        $status = $request->validate(['status' => 'present|nullable|in:P,N'])['status'];
        $user = Auth::guard('alkus')->user();
        $result = $this->read(fn () => $pantheon->setVerifyStatus($key, $status, (string) $user->username));
        Log::info('Alkus invoice verification status changed.', [
            'user_id' => $user->id, 'key' => $result['key'], 'status' => $status,
        ]);

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    public function saveNote(Request $request, string $key)
    {
        $note = $request->validate(['note' => 'present|nullable|string|max:2000'])['note'];
        $document = DB::connection('mysql')->table('alkus_pantheon_invoice_notes');
        $normalizedKey = strtolower(trim($key));
        if ($note === null || trim($note) === '') {
            $document->where('pantheon_key', $normalizedKey)->delete();
            $note = null;
        } else {
            $document->updateOrInsert(['pantheon_key' => $normalizedKey], ['note' => $note, 'updated_at' => now(), 'created_at' => now()]);
        }
        return response()->json(['note' => $note])->header('Cache-Control', 'private, no-store');
    }

    public function storeSupplier(Request $request, PantheonInvoices $pantheon)
    {
        $input = $request->validate([
            'name' => 'required|string|max:30',
            'code' => 'nullable|string|max:20',
            'address' => 'nullable|string|max:256',
            'post' => 'nullable|string|max:13',
            'country' => 'nullable|string|max:60',
            'taxId' => 'nullable|string|max:20',
        ]);
        $user = Auth::guard('alkus')->user();
        $result = $this->read(fn () => $pantheon->createSupplier($input, (string) $user->username));
        Log::info('Alkus supplier created.', ['user_id' => $user->id, 'supplier_id' => $result['id']]);

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    public function updateSupplierCode(Request $request, int $supplierId, PantheonInvoices $pantheon)
    {
        $code = $request->validate(['code' => 'required|string|max:30'])['code'];
        $user = Auth::guard('alkus')->user();
        $result = $this->read(fn () => $pantheon->updateSupplierCode($supplierId, $code, (string) $user->username));
        Log::info('Alkus supplier code changed.', ['user_id' => $user->id, 'supplier_id' => $supplierId]);

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    private function invoicesByOrigin(PantheonInvoices $pantheon, array $filters): LazyCollection
    {
        $origin = $filters['origin'] === 'orderflow' ? 'Orderflow.ai' : 'Pantheon';
        return $pantheon->originCandidates($filters)->chunk(250)->flatMap(function ($chunk) use ($origin) {
            $this->setInvoiceOrigins($chunk);
            return $chunk->filter(fn ($row) => $row->origin === $origin)->values();
        })->values();
    }

    private function setInvoiceOrigins(iterable $rows): void
    {
        $requestIds = [];
        foreach ($rows as $invoice) {
            $invoice->origin = 'Pantheon';
            $id = $this->scanRequestId($invoice);
            if ($id !== null) {
                $requestIds[$id][] = $invoice;
            }
        }

        if ($requestIds === []) {
            return;
        }

        foreach ($this->linkedScans()->whereIn('request_id', array_keys($requestIds))->pluck('request_id') as $id) {
            foreach ($requestIds[strtolower($id)] ?? [] as $invoice) {
                $invoice->origin = 'Orderflow.ai';
            }
        }
    }

    private function linkedScans(): Builder
    {
        return AlkusInvoiceScan::query()->where('status', 'completed')->whereNull('calculation_source_id')->whereNotNull('draft');
    }

    private function scanRequestId(object $invoice): ?string
    {
        $note = trim((string) ($invoice->scanMarker ?? ''));
        unset($invoice->scanMarker);
        $prefix = PantheonExpenseTransfer::SCAN_NOTE_PREFIX;
        $id = str_starts_with($note, $prefix) ? substr($note, strlen($prefix)) : '';

        return Str::isUuid($id) ? strtolower($id) : null;
    }

    private function read(callable $query): mixed
    {
        try {
            return $query();
        } catch (DotenvException | RuntimeException $exception) {
            abort(503, 'Pantheon trenutno nije dostupan. Pokušajte ponovo.');
        }
    }
}
