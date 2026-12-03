<?php

namespace App\Http\Controllers\Alkus;

use App\Http\Controllers\Controller;
use App\Services\Alkus\CsvExport;
use App\Services\Alkus\PantheonInvoices;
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
        $stock['canAdjustStock'] = Auth::guard('alkus')->user()?->canManageAlkusUsers() && $pantheon->canAdjustWarehouseStock();

        return response()->json($stock)->header('Cache-Control', 'private, no-store');
    }

    public function adjust(Request $request, int $id, PantheonInvoices $pantheon)
    {
        $user = Auth::guard('alkus')->user();
        abort_unless($user?->canManageAlkusUsers(), 403);
        $quantity = ['required', 'string', 'regex:/^-?(?:\d{1,13}(?:\.\d{1,6})?|\.\d{1,6})$/D'];
        $input = $request->validate([
            'warehouse' => 'required|string|max:100',
            'expected' => $quantity,
            'quantity' => $quantity,
        ]);

        $stock = $pantheon->adjustWarehouseStock($id, $input['warehouse'], $input['expected'], $input['quantity']);
        Log::info('Alkus test warehouse stock adjusted.', $stock + ['user_id' => $user->id]);

        return response()->json($stock)->header('Cache-Control', 'private, no-store');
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
