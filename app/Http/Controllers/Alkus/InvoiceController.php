<?php

namespace App\Http\Controllers\Alkus;

use App\Http\Controllers\Controller;
use App\Services\Alkus\CsvExport;
use App\Services\Alkus\PantheonInvoices;
use Dotenv\Exception\ExceptionInterface as DotenvException;
use Illuminate\Http\Request;
use RuntimeException;

class InvoiceController extends Controller
{
    public function index(Request $request, PantheonInvoices $pantheon)
    {
        $filters = $this->filters($request);
        [$invoices, $options] = $this->read(fn () => [$pantheon->page($filters), $pantheon->options()]);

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
        $rows = $this->read(fn () => $pantheon->export($filters));
        abort_if($rows->count() > 10000, 422, 'Izvoz je ograničen na 10.000 faktura. Suzi filtere pa pokušaj ponovo.');
        $columns = [
            'acKey' => 'Pantheon ključ', 'adDate' => 'Datum dokumenta', 'acIssuer' => 'Dobavljač', 'acDoc1' => 'Referenca',
            'acDocType' => 'Tip dokumenta', 'acCurrency' => 'Valuta', 'anVATIn' => 'Ulazni PDV', 'anForPay' => 'Za plaćanje',
            'acVerifyStatus' => 'Status provjere', 'acReceiver' => 'Primalac / skladište', 'adDateDoc1' => 'Datum fakture',
            'adDateInv' => 'Datum knjiženja', 'adDateVAT' => 'Datum PDV-a', 'adDateDue' => 'Datum dospijeća',
        ];

        return $csv->download('alkus-ulazne-fakture.csv', array_values($columns), $rows->map(fn ($row) =>
            array_map(function ($key) use ($row) {
                $value = trim((string) $row->{$key});
                return str_starts_with($key, 'ad') ? substr($value, 0, 10) : $value;
            }, array_keys($columns))));
    }

    private function filters(Request $request): array
    {
        $text = 'nullable|string|max:80';
        $number = 'nullable|numeric|between:-999999999999,999999999999';
        $date = 'nullable|date_format:Y-m-d';
        $filters = $request->validate([
            'q' => $text, 'key' => $text, 'supplier' => $text, 'reference' => $text, 'item' => $text, 'warehouse' => $text,
            'type' => 'nullable|in:1000,1200', 'currency' => 'nullable|string|max:15', 'status' => 'nullable|string|max:12',
            'from' => $date, 'to' => $date, 'dateBy' => 'nullable|in:'.implode(',', array_keys(PantheonInvoices::DATES)),
            'amountMin' => $number, 'amountMax' => $number, 'vatMin' => $number, 'vatMax' => $number,
            'vatRate' => 'nullable|numeric|between:0,100', 'discount' => 'nullable|in:has,none',
            'linked' => 'nullable|in:has,none', 'referenceState' => 'nullable|in:has,none',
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

        return response()->json([
            'types' => PantheonInvoices::TYPES,
            'document' => $document,
        ])->header('Cache-Control', 'private, no-store');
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
