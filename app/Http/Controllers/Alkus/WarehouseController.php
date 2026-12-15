<?php

namespace App\Http\Controllers\Alkus;

use App\Http\Controllers\Controller;
use App\Services\Alkus\CsvExport;
use App\Services\Alkus\PantheonInvoiceArticles;
use App\Services\Alkus\PantheonInvoices;
use App\Services\Alkus\WarehouseStockHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class WarehouseController extends Controller
{
    private const FILTERS = [
        'warehouse' => 'nullable|string|max:100',
        'q' => 'nullable|string|max:100',
    ];

    public function __invoke(Request $request, PantheonInvoices $pantheon)
    {
        $filter = $request->validate(self::FILTERS + ['page' => 'nullable|integer|min:1|max:10000']);

        $stock = $pantheon->warehouseStock(
            $filter['warehouse'] ?? null, $filter['q'] ?? '', (int) ($filter['page'] ?? 1)
        );
        $stock['canAdjustStock'] = $pantheon->canAdjustWarehouseStock();
        $stock['adjustmentUnavailable'] = $stock['canAdjustStock'] ? null : 'Korekcija je dostupna samo na testnoj bazi.';

        return response()->json($stock)->header('Cache-Control', 'private, no-store');
    }

    public function adjust(Request $request, int $id, PantheonInvoices $pantheon, WarehouseStockHistory $history)
    {
        $user = Auth::guard('alkus')->user();
        abort_unless($user?->canAccessApplication('alkus'), 403);
        $quantity = ['required', 'string', 'regex:/^-?(?:\d{1,13}(?:\.\d{1,6})?|\.\d{1,6})$/D'];
        $input = $request->validate([
            'warehouse' => 'required|string|max:100',
            'expected' => $quantity,
            'quantity' => $quantity,
            'name' => 'sometimes|required|string|max:80',
            'expectedName' => 'nullable|string|max:80',
        ]);
        abort_if(isset($input['name']) && !array_key_exists('expectedName', $input), 422, 'Nedostaje prethodni naziv artikla.');

        $stock = $pantheon->adjustWarehouseStock($id, $input['warehouse'], $input['expected'], $input['quantity'],
            trim((string) ($user->name ?: $user->username)) ?: (string) $user->id, $history,
            isset($input['name']) ? ['name' => $input['name'], 'expected' => $input['expectedName']] : null);
        Log::info('Alkus test warehouse stock adjusted.', $stock + ['user_id' => $user->id]);

        return response()->json($stock)->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, PantheonInvoices $pantheon, PantheonInvoiceArticles $articles)
    {
        $user = Auth::guard('alkus')->user();
        abort_unless($user?->canAccessApplication('alkus'), 403);
        $input = $request->validate([
            'warehouse' => 'required|string|max:100',
            'code' => 'nullable|string|max:16',
            'name' => 'required|string|max:80',
            'unit' => 'required|string|max:10',
            'vatPct' => 'required|numeric|in:0,17',
            'classification' => 'nullable|string|max:16',
        ]);

        $article = $pantheon->createWarehouseArticle($input, $articles, (string) $user->username);
        Log::info('Alkus test warehouse article created.',
            ['user_id' => $user->id, 'code' => $article['code'], 'warehouse' => $article['warehouse']]);

        return response()->json($article)->header('Cache-Control', 'private, no-store');
    }

    public function articleCodePreview(Request $request, PantheonInvoiceArticles $articles)
    {
        $user = Auth::guard('alkus')->user();
        abort_unless($user?->canAccessApplication('alkus'), 403);

        return response()->json(['code' => $articles->nextItemCodePreview()])->header('Cache-Control', 'private, no-store');
    }

    public function history(Request $request, PantheonInvoices $pantheon, WarehouseStockHistory $history)
    {
        $filter = $request->validate(self::FILTERS + ['page' => 'nullable|integer|min:1|max:10000', 'source' => 'nullable|in:manual,invoice']);

        return response()->json($pantheon->warehouseHistory(
            $history, $filter['warehouse'] ?? null, $filter['q'] ?? '', $filter['source'] ?? '', (int) ($filter['page'] ?? 1)
        ))->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request, PantheonInvoices $pantheon, CsvExport $csv)
    {
        $filter = $request->validate(self::FILTERS);
        $rows = $pantheon->exportWarehouseStock($filter['warehouse'] ?? null, $filter['q'] ?? '');
        abort_if($rows->count() > 10000, 422, 'Izvoz je ograničen na 10.000 stavki. Suzi pretragu pa pokušaj ponovo.');

        return $csv->respond($request, 'alkus-skladiste.csv', ['Šifra', 'Naziv artikla', 'JM', 'Stanje'], $rows
            ->map(fn ($row) => [
                trim($row->code), trim((string) $row->name), trim((string) $row->unit),
                $row->quantity === null ? null : (float) $row->quantity,
            ]));
    }

    public function recent(Request $request, PantheonInvoices $pantheon)
    {
        $filter = $request->validate(['warehouse' => 'nullable|string|max:100']);

        return response()->json($pantheon->recentWarehouseItems($filter['warehouse'] ?? null))
            ->header('Cache-Control', 'private, no-store');
    }
}
