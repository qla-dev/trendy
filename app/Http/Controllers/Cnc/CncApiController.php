<?php

namespace App\Http\Controllers\Cnc;

use App\Http\Controllers\Controller;
use App\Models\Cnc\CncActivityLog;
use App\Models\Cnc\CncCustomer;
use App\Models\Cnc\CncHeatTreatment;
use App\Models\Cnc\CncMachine;
use App\Models\Cnc\CncMaterial;
use App\Models\Cnc\CncOtherOperation;
use App\Models\Cnc\CncPosition;
use App\Models\Cnc\CncQuote;
use App\Models\Cnc\CncQuotePosition;
use App\Models\Cnc\CncQuoteContactHistory;
use App\Models\Cnc\CncQuoteDraft;
use App\Models\Cnc\CncSetting;
use App\Models\Cnc\CncSurfaceProtection;
use App\Models\Cnc\CncUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CncApiController extends Controller
{
    private function cncUser(Request $request): CncUser
    {
        return $request->attributes->get('cnc_user');
    }

    private function logActivity(Request $request, string $action, string $entityType, $entityId, string $entityLabel, string $description): void
    {
        $user = $this->cncUser($request);
        CncActivityLog::create([
            'actor_id' => $user->id,
            'actor_name' => $user->ime_prezime,
            'actor_email' => $user->email,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => (string) $entityId,
            'entity_label' => $entityLabel,
            'description' => mb_substr($description, 0, 500),
        ]);
    }

    // ===================== CUSTOMERS =====================

    public function customers(): JsonResponse
    {
        $customers = CncCustomer::orderBy('naziv')->get();
        return response()->json($customers);
    }

    public function storeCustomer(Request $request): JsonResponse
    {
        $data = $request->validate([
            'naziv' => 'required|string|max:255',
            'adresa' => 'nullable|string|max:255',
            'postanski_broj' => 'nullable|string|max:20',
            'grad' => 'nullable|string|max:100',
            'drzava' => 'nullable|string|max:100',
            'kontakt_osoba' => 'nullable|string|max:255',
            'email' => 'nullable|string|max:255',
            'telefon' => 'nullable|string|max:50',
            'aktivan' => 'boolean',
            'napomena' => 'nullable|string',
            'customer_defaults' => 'sometimes|array:defaultMarginPercent,defaultTransportIncluded',
            'customer_defaults.defaultMarginPercent' => 'nullable|numeric|between:0,200',
            'customer_defaults.defaultTransportIncluded' => 'nullable|boolean',
        ]);

        $customer = DB::connection('mysql')->transaction(function () use ($data) {
            $customer = new CncCustomer();
            $customer->fill(Arr::except($data, ['customer_defaults']));
            $customer->mergeDetails($data['customer_defaults'] ?? []);
            $customer->save();

            return $customer;
        });
        $this->logActivity($request, 'create', 'customer', $customer->id, $customer->naziv, "Kreiran kupac: {$customer->naziv}");

        return response()->json($customer, 201);
    }

    public function updateCustomer(Request $request, $id): JsonResponse
    {
        $data = $request->validate([
            'naziv' => 'sometimes|string|max:255',
            'adresa' => 'nullable|string|max:255',
            'postanski_broj' => 'nullable|string|max:20',
            'grad' => 'nullable|string|max:100',
            'drzava' => 'nullable|string|max:100',
            'kontakt_osoba' => 'nullable|string|max:255',
            'email' => 'nullable|string|max:255',
            'telefon' => 'nullable|string|max:50',
            'aktivan' => 'boolean',
            'napomena' => 'nullable|string',
            'customer_defaults' => 'sometimes|array:defaultMarginPercent,defaultTransportIncluded',
            'customer_defaults.defaultMarginPercent' => 'nullable|numeric|between:0,200',
            'customer_defaults.defaultTransportIncluded' => 'nullable|boolean',
        ]);

        $customer = DB::connection('mysql')->transaction(function () use ($data, $id) {
            $customer = CncCustomer::lockForUpdate()->findOrFail($id);
            $customer->fill(Arr::except($data, ['customer_defaults']));
            $customer->mergeDetails($data['customer_defaults'] ?? []);
            $customer->save();

            return $customer;
        });
        $action = isset($data['aktivan']) ? ($data['aktivan'] ? 'activate' : 'deactivate') : 'update';
        $this->logActivity($request, $action, 'customer', $customer->id, $customer->naziv, "Izmijenjen kupac: {$customer->naziv}");

        return response()->json($customer);
    }

    public function deleteCustomer(Request $request, $id): JsonResponse
    {
        $customer = CncCustomer::findOrFail($id);
        $this->logActivity($request, 'delete', 'customer', $customer->id, $customer->naziv, "Obrisan kupac: {$customer->naziv}");
        $customer->delete();

        return response()->json(['ok' => true]);
    }

    // ===================== MATERIALS =====================

    public function materials(): JsonResponse
    {
        $materials = CncMaterial::orderBy('oznaka')->get();
        return response()->json($materials);
    }

    public function storeMaterial(Request $request): JsonResponse
    {
        $data = $request->validate([
            'oznaka' => 'required|string|max:100',
            'naziv' => 'required|string|max:255',
            'grupa' => 'nullable|string|max:100',
            'standard' => 'nullable|string|max:100',
            'gustina' => 'numeric',
            'cijena_po_kg' => 'numeric',
            'aktivno' => 'boolean',
            'napomena' => 'nullable|string',
        ]);

        $material = CncMaterial::create($data);
        $this->logActivity($request, 'create', 'material', $material->id, $material->oznaka, "Dodan materijal {$material->oznaka}");

        return response()->json($material, 201);
    }

    public function updateMaterial(Request $request, $id): JsonResponse
    {
        $material = CncMaterial::findOrFail($id);
        $data = $request->validate([
            'oznaka' => 'sometimes|string|max:100',
            'naziv' => 'sometimes|string|max:255',
            'grupa' => 'nullable|string|max:100',
            'standard' => 'nullable|string|max:100',
            'gustina' => 'numeric',
            'cijena_po_kg' => 'numeric',
            'aktivno' => 'boolean',
            'napomena' => 'nullable|string',
        ]);

        $material->update($data);
        $action = isset($data['aktivno']) ? ($data['aktivno'] ? 'activate' : 'deactivate') : 'update';
        $this->logActivity($request, $action, 'material', $material->id, $material->oznaka, "Izmijenjen materijal {$material->oznaka}");

        return response()->json($material);
    }

    // ===================== MACHINES =====================

    public function machines(): JsonResponse
    {
        $machines = CncMachine::orderBy('naziv')->get();
        return response()->json($machines);
    }

    public function storeMachine(Request $request): JsonResponse
    {
        $data = $request->validate([
            'oznaka' => 'required|string|max:100',
            'naziv' => 'required|string|max:255',
            'tip' => 'nullable|string|max:255',
            'satnica_programiranja' => 'numeric',
            'satnica_pripreme' => 'numeric',
            'satnica_obrade' => 'numeric',
            'aktivna' => 'boolean',
            'napomena' => 'nullable|string',
        ]);

        $machine = CncMachine::create($data);
        $this->logActivity($request, 'create', 'machine', $machine->id, $machine->oznaka, "Dodana mašina {$machine->naziv}");

        return response()->json($machine, 201);
    }

    public function updateMachine(Request $request, $id): JsonResponse
    {
        $machine = CncMachine::findOrFail($id);
        $data = $request->validate([
            'naziv' => 'sometimes|string|max:255',
            'tip' => 'nullable|string|max:255',
            'satnica_programiranja' => 'numeric',
            'satnica_pripreme' => 'numeric',
            'satnica_obrade' => 'numeric',
            'aktivna' => 'boolean',
            'napomena' => 'nullable|string',
        ]);

        $machine->update($data);
        $action = isset($data['aktivna']) ? ($data['aktivna'] ? 'activate' : 'deactivate') : 'update';
        $this->logActivity($request, $action, 'machine', $machine->id, $machine->oznaka, "Izmijenjena mašina {$machine->naziv}");

        return response()->json($machine);
    }

    // ===================== SURFACE PROTECTIONS =====================

    public function surfaceProtections(): JsonResponse
    {
        return response()->json(CncSurfaceProtection::orderBy('naziv')->get());
    }

    public function storeSurfaceProtection(Request $request): JsonResponse
    {
        $data = $request->validate([
            'naziv' => 'required|string|max:255',
            'cijena' => 'numeric',
            'tip_cijene' => 'in:komad,kg,fiksno',
            'aktivno' => 'boolean',
            'napomena' => 'nullable|string',
        ]);

        $item = CncSurfaceProtection::create($data);
        $this->logActivity($request, 'create', 'surfaceProtection', $item->id, $item->naziv, "Dodana površinska zaštita {$item->naziv}");

        return response()->json($item, 201);
    }

    public function updateSurfaceProtection(Request $request, $id): JsonResponse
    {
        $item = CncSurfaceProtection::findOrFail($id);
        $data = $request->validate([
            'naziv' => 'sometimes|string|max:255',
            'cijena' => 'numeric',
            'tip_cijene' => 'in:komad,kg,fiksno',
            'aktivno' => 'boolean',
            'napomena' => 'nullable|string',
        ]);

        $item->update($data);
        $this->logActivity($request, 'update', 'surfaceProtection', $item->id, $item->naziv, "Izmijenjena površinska zaštita {$item->naziv}");

        return response()->json($item);
    }

    public function deleteSurfaceProtection(Request $request, $id): JsonResponse
    {
        $item = CncSurfaceProtection::findOrFail($id);
        $this->logActivity($request, 'delete', 'surfaceProtection', $item->id, $item->naziv, "Obrisana površinska zaštita {$item->naziv}");
        $item->delete();

        return response()->json(['ok' => true]);
    }

    // ===================== HEAT TREATMENTS =====================

    public function heatTreatments(): JsonResponse
    {
        return response()->json(CncHeatTreatment::orderBy('naziv')->get());
    }

    public function storeHeatTreatment(Request $request): JsonResponse
    {
        $data = $request->validate([
            'naziv' => 'required|string|max:255',
            'cijena' => 'numeric',
            'tip_cijene' => 'in:komad,kg,fiksno',
            'aktivno' => 'boolean',
            'napomena' => 'nullable|string',
        ]);

        $item = CncHeatTreatment::create($data);
        $this->logActivity($request, 'create', 'heatTreatment', $item->id, $item->naziv, "Dodana termička obrada {$item->naziv}");

        return response()->json($item, 201);
    }

    public function updateHeatTreatment(Request $request, $id): JsonResponse
    {
        $item = CncHeatTreatment::findOrFail($id);
        $data = $request->validate([
            'naziv' => 'sometimes|string|max:255',
            'cijena' => 'numeric',
            'tip_cijene' => 'in:komad,kg,fiksno',
            'aktivno' => 'boolean',
            'napomena' => 'nullable|string',
        ]);

        $item->update($data);
        $this->logActivity($request, 'update', 'heatTreatment', $item->id, $item->naziv, "Izmijenjena termička obrada {$item->naziv}");

        return response()->json($item);
    }

    public function deleteHeatTreatment(Request $request, $id): JsonResponse
    {
        $item = CncHeatTreatment::findOrFail($id);
        $this->logActivity($request, 'delete', 'heatTreatment', $item->id, $item->naziv, "Obrisana termička obrada {$item->naziv}");
        $item->delete();

        return response()->json(['ok' => true]);
    }

    // ===================== OTHER OPERATIONS =====================

    public function otherOperations(): JsonResponse
    {
        return response()->json(CncOtherOperation::orderBy('naziv')->get());
    }

    public function storeOtherOperation(Request $request): JsonResponse
    {
        $data = $request->validate([
            'naziv' => 'required|string|max:255',
            'cijena' => 'numeric',
            'tip_cijene' => 'in:komad,kg,fiksno',
            'aktivno' => 'boolean',
            'napomena' => 'nullable|string',
        ]);

        $item = CncOtherOperation::create($data);
        $this->logActivity($request, 'create', 'otherOperation', $item->id, $item->naziv, "Dodan ostali zahvat {$item->naziv}");

        return response()->json($item, 201);
    }

    public function updateOtherOperation(Request $request, $id): JsonResponse
    {
        $item = CncOtherOperation::findOrFail($id);
        $data = $request->validate([
            'naziv' => 'sometimes|string|max:255',
            'cijena' => 'numeric',
            'tip_cijene' => 'in:komad,kg,fiksno',
            'aktivno' => 'boolean',
            'napomena' => 'nullable|string',
        ]);

        $item->update($data);
        $this->logActivity($request, 'update', 'otherOperation', $item->id, $item->naziv, "Izmijenjen ostali zahvat {$item->naziv}");

        return response()->json($item);
    }

    public function deleteOtherOperation(Request $request, $id): JsonResponse
    {
        $item = CncOtherOperation::findOrFail($id);
        $this->logActivity($request, 'delete', 'otherOperation', $item->id, $item->naziv, "Obrisan ostali zahvat {$item->naziv}");
        $item->delete();

        return response()->json(['ok' => true]);
    }

    // ===================== POSITIONS =====================

    public function positions(): JsonResponse
    {
        return response()->json(CncPosition::orderBy('sifra')->get());
    }

    public function storePosition(Request $request): JsonResponse
    {
        $details = $this->positionDetails($request);
        $position = new CncPosition($request->except('position_details'));
        $position->mergeDetails($details);
        $position->save();
        $this->logActivity($request, 'create', 'position', $position->id, $position->sifra ?? $position->naziv ?? '', "Kreirana pozicija {$position->sifra}");

        return response()->json($position, 201);
    }

    public function showPosition($id): JsonResponse
    {
        return response()->json(CncPosition::findOrFail($id));
    }

    public function findPositionByCode(Request $request): JsonResponse
    {
        $input = $request->query('sifra');
        $code = is_string($input) ? trim($input) : '';
        if ($code === '') {
            return JsonResponse::fromJsonString('null');
        }

        $key = mb_strtoupper($code);
        $matchesCode = static fn ($value) => mb_strtoupper(trim((string) $value)) === $key;
        $position = CncPosition::where('sifra', $code)->orderByDesc('id')->get()
            ->first(fn (CncPosition $row) => $matchesCode($row->sifra));
        if ($position) {
            return response()->json($position);
        }

        if (!$request->boolean('include_history')) {
            return JsonResponse::fromJsonString('null');
        }

        $history = CncQuotePosition::query()
            ->select('cnc_quote_positions.*')
            ->join('cnc_quotes', 'cnc_quotes.id', '=', 'cnc_quote_positions.quote_id')
            ->whereRaw('UPPER(TRIM(cnc_quote_positions.code)) = ?', [$key])
            ->orderByRaw('COALESCE(cnc_quotes.datum, cnc_quotes.created_at) DESC')
            ->orderByDesc('cnc_quotes.id')
            ->orderByDesc('cnc_quote_positions.id')
            ->cursor()
            ->first(fn (CncQuotePosition $row) => $matchesCode($row->code));

        if (!$history) {
            return JsonResponse::fromJsonString('null');
        }

        // A quote position supplies calculation inputs, never a master-position ID.
        return response()->json([
            'position_details' => array_intersect_key($history->calculation_details, array_flip([
                'calculationMode', 'machineOperations', 'drawing',
            ])),
            'sifra' => $history->code,
            'naziv' => $history->name,
            'tip_komada' => $history->shape,
            'duzina' => $history->length,
            'sirina' => $history->width,
            'visina' => $history->height,
            'precnik' => $history->diameter,
            'raw_weight_kg' => $history->weight_kg,
            'output_weight_kg' => $history->output_weight_kg,
            'materijal' => $history->material,
            'masina' => $history->machine,
            'programiranje' => $history->programming_minutes,
            'priprema' => $history->setup_minutes,
            'obrada' => $history->machining_minutes,
            'povrsinska_zastita_id' => $history->surface_protection_id,
            'povrsinska_zastita' => $history->surface_protection_name,
            'termicka_obrada_id' => $history->heat_treatment_id,
            'termicka_obrada' => $history->heat_treatment_name,
            'other_operation_id' => $history->other_operation_id,
            'other_operation_name' => $history->other_operation_name,
            ...$history->only([
                'other_cost1_description', 'other_cost1_amount',
                'other_cost2_description', 'other_cost2_amount', 'ensat_count',
            ]),
        ]);
    }

    public function updatePosition(Request $request, $id): JsonResponse
    {
        $details = $this->positionDetails($request);
        $position = DB::connection('mysql')->transaction(function () use ($id, $request, $details) {
            $position = CncPosition::lockForUpdate()->findOrFail($id);
            $position->fill($request->except('position_details'));
            $position->mergeDetails($details);
            $position->save();

            return $position;
        });
        $this->logActivity($request, 'update', 'position', $position->id, $position->sifra ?? '', "Izmijenjena pozicija {$position->sifra}");

        return response()->json($position);
    }

    private function positionDetails(Request $request): array
    {
        $data = $request->validate([
            'position_details' => 'sometimes|array:calculationMode,machineOperations,drawing,debljina,debljinaPrirubnice,debljinaRebra,povrsinaPresjekaMm2,inspectionCostSeries',
            'position_details.debljina' => 'sometimes|nullable|numeric',
            'position_details.debljinaPrirubnice' => 'sometimes|nullable|numeric',
            'position_details.debljinaRebra' => 'sometimes|nullable|numeric',
            'position_details.povrsinaPresjekaMm2' => 'sometimes|nullable|numeric',
            'position_details.inspectionCostSeries' => 'sometimes|nullable|numeric',
            'position_details.calculationMode' => 'sometimes|in:single,operations',
            'position_details.machineOperations' => 'sometimes|array|max:100',
            'position_details.machineOperations.*' => 'array',
            'position_details.drawing' => 'sometimes|array:storagePath,fileName,contentType,size,uploadedAt',
            'position_details.drawing.storagePath' => 'required_with:position_details.drawing|string|max:100',
            'position_details.drawing.fileName' => 'required_with:position_details.drawing|string|max:255',
            'position_details.drawing.contentType' => 'required_with:position_details.drawing|string|max:100',
            'position_details.drawing.size' => 'required_with:position_details.drawing|integer|min:1|max:26214400',
            'position_details.drawing.uploadedAt' => 'required_with:position_details.drawing|date',
        ]);

        return $data['position_details'] ?? [];
    }

    private const DRAWING_TYPES = [
        'pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg', 'jfif' => 'image/jpeg', 'tif' => 'image/tiff', 'tiff' => 'image/tiff',
        'bmp' => 'image/bmp', 'gif' => 'image/gif', 'webp' => 'image/webp',
        'avif' => 'image/avif', 'heic' => 'image/heic', 'heif' => 'image/heif',
    ];

    public function uploadDrawing(Request $request): JsonResponse
    {
        $request->validate(['drawing' => 'required|file|max:25600']);
        $drawing = $request->file('drawing');
        $extension = strtolower($drawing->getClientOriginalExtension());
        $contentType = self::DRAWING_TYPES[$extension] ?? null;
        $detected = $drawing->getMimeType();
        $compatibleTypes = match ($extension) {
            'bmp' => ['image/x-ms-bmp', 'image/x-bmp'],
            'heif', 'heic' => ['image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence'],
            default => [],
        };
        abort_unless($contentType && in_array($detected, [$contentType, ...$compatibleTypes], true), 422);

        $name = Str::uuid() . '.' . $extension;
        $stored = $drawing->storeAs('cnc/position-drawings', $name, 'local');
        abort_unless($stored, 500);

        return response()->json([
            'storagePath' => $name,
            'fileName' => mb_substr($drawing->getClientOriginalName(), 0, 255),
            'contentType' => $contentType,
            'size' => $drawing->getSize(),
            'uploadedAt' => now()->toIso8601String(),
        ], 201);
    }

    public function showDrawing(string $name)
    {
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        abort_unless(isset(self::DRAWING_TYPES[$extension]), 404);
        $path = 'cnc/position-drawings/' . $name;
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, [
            'Content-Type' => self::DRAWING_TYPES[$extension],
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function deletePosition(Request $request, $id): JsonResponse
    {
        $position = CncPosition::findOrFail($id);
        $this->logActivity($request, 'delete', 'position', $position->id, $position->sifra ?? '', "Obrisana pozicija {$position->sifra}");
        $position->delete();

        return response()->json(['ok' => true]);
    }

    // ===================== QUOTES =====================

    public function quotes(): JsonResponse
    {
        $quotes = CncQuote::with(['positions', 'contactHistory'])
            ->orderByDesc('created_at')
            ->get();

        return response()->json($quotes);
    }

    public function showQuote($id): JsonResponse
    {
        $quote = CncQuote::with(['positions', 'contactHistory'])->findOrFail($id);
        return response()->json($quote);
    }

    private function quoteData(Request $request): array
    {
        $request->validate([
            'positions' => ['sometimes', 'array'],
            'positions.*' => ['array'],
            'positions.*.comment' => ['nullable', 'string'],
            'positions.*.calculation_details' => 'sometimes|array:drawing,calculationMode,machineOperations,singleBlockSnapshot,discountPercent,discountAmountPerPiece,transportIncluded,transportIncludedOverride,transportPricePerKg,rawWeightKg,thickness,flangeThickness,webThickness,customCrossSectionArea,materialSnapshot,marginPercentOverride,inspectionCostSeries,pricingSnapshot',
            'positions.*.calculation_details.machineOperations' => 'sometimes|array|max:100',
            'vrijeme_izrade_pocetak' => 'sometimes|nullable|date',
            'vrijeme_izrade_kraj' => 'sometimes|nullable|date',
        ]);

        $data = $request->except('positions', 'historija_kontakata');
        foreach (['vrijeme_izrade_pocetak', 'vrijeme_izrade_kraj'] as $field) {
            $value = $data[$field] ?? null;
            if (is_string($value) && preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/i', $value)) {
                // Format browser timestamps in the same time zone MySQL uses for the write.
                $epoch = (new \DateTimeImmutable($value))->getTimestamp();
                $data[$field] = (new CncQuote())->getConnection()->selectOne(
                    'SELECT FROM_UNIXTIME(?) AS local_time', [$epoch], false
                )->local_time;
            }
        }

        return $data;
    }

    private function createQuotePositions(CncQuote $quote, array $positions): void
    {
        foreach ($positions as $attributes) {
            $position = $quote->positions()->make(Arr::except($attributes, ['comment', 'calculation_details']));
            $position->comment = $attributes['comment'] ?? '';
            $position->calculation_details = $attributes['calculation_details'] ?? [];
            $position->save();
        }
    }

    public function storeQuote(Request $request): JsonResponse
    {
        $quote = DB::connection('mysql')->transaction(function () use ($request) {
            $quote = CncQuote::create($this->quoteData($request));
            if ($request->has('positions')) {
                $this->createQuotePositions($quote, $request->input('positions', []));
            }

            $this->logActivity($request, 'create', 'quote', $quote->id, $quote->broj_ponude, "Kreirana ponuda {$quote->broj_ponude}");

            return $quote->load('positions', 'contactHistory');
        });

        return response()->json($quote, 201);
    }

    public function updateQuote(Request $request, $id): JsonResponse
    {
        $quote = DB::connection('mysql')->transaction(function () use ($request, $id) {
            $quote = CncQuote::lockForUpdate()->findOrFail($id);
            $quote->update($this->quoteData($request));
            if ($request->has('positions')) {
                $quote->positions()->delete();
                $this->createQuotePositions($quote, $request->input('positions', []));
            }

            $this->logActivity($request, 'update', 'quote', $quote->id, $quote->broj_ponude, "Izmijenjena ponuda {$quote->broj_ponude}");

            return $quote->load('positions', 'contactHistory');
        });

        return response()->json($quote);
    }

    public function deleteQuote(Request $request, $id): JsonResponse
    {
        $quote = CncQuote::findOrFail($id);
        $this->logActivity($request, 'delete', 'quote', $quote->id, $quote->broj_ponude, "Obrisana ponuda {$quote->broj_ponude}");
        $quote->delete();

        return response()->json(['ok' => true]);
    }

    public function addContactHistory(Request $request, $quoteId): JsonResponse
    {
        $quote = CncQuote::findOrFail($quoteId);
        $data = $request->validate([
            'datum' => 'required|date',
            'kanal' => 'in:email,telefon,sastanak,drugo',
            'kontakt_osoba' => 'nullable|string|max:255',
            'ishod' => 'nullable|string',
            'napomena' => 'nullable|string',
            'evidentirao' => 'nullable|string|max:255',
        ]);

        $data['evidentirano_u'] = now();
        $entry = $quote->contactHistory()->create($data);

        return response()->json($entry, 201);
    }

    // ===================== SETTINGS =====================

    private const MACHINING_CATALOG = 'machiningOperations.v1';

    public function machiningOperations(): JsonResponse
    {
        $stored = CncSetting::where('key', self::MACHINING_CATALOG)->value('value');

        return response()->json(json_decode($stored ?? '[]', true));
    }

    public function changeMachiningOperation(Request $request, ?string $id = null): JsonResponse
    {
        $creating = $request->isMethod('POST');
        $deleting = $request->isMethod('DELETE');
        $changes = $request->validate([
            'naziv' => ($creating ? 'required' : 'sometimes|required') . '|string|max:255',
            'aktivno' => 'sometimes|boolean',
            'napomena' => 'sometimes|nullable|string|max:1000',
        ]);

        return DB::connection('mysql')->transaction(function () use ($request, $id, $creating, $deleting, $changes) {
            CncSetting::firstOrCreate(['key' => self::MACHINING_CATALOG], ['value' => '[]']);
            $catalog = CncSetting::where('key', self::MACHINING_CATALOG)->lockForUpdate()->firstOrFail();
            $items = collect(json_decode($catalog->value, true))->keyBy('id');
            $entryId = $creating ? (string) Str::uuid() : $id;
            abort_unless($creating || $items->has($entryId), 404);
            $entry = $items->get($entryId, [
                'id' => $entryId, 'aktivno' => true, 'napomena' => '',
                'createdAt' => now()->toIso8601String(),
            ]);

            if ($deleting) {
                $items->forget($entryId);
            } else {
                $entry = array_replace($entry, $changes, ['updatedAt' => now()->toIso8601String()]);
                $entry['napomena'] ??= '';
                $duplicate = $items->contains(fn (array $item) => $item['id'] !== $entryId
                    && mb_strtolower($item['naziv']) === mb_strtolower($entry['naziv']));
                if ($duplicate) {
                    throw ValidationException::withMessages(['naziv' => 'Operacija s tim nazivom već postoji.']);
                }
                $items->put($entryId, $entry);
            }

            $value = $items->values()->toJson(JSON_UNESCAPED_UNICODE);
            if (strlen($value) > 65000) {
                throw ValidationException::withMessages(['naziv' => 'Katalog operacija je popunjen.']);
            }
            $catalog->update(['value' => $value]);
            $action = $deleting ? 'delete' : ($creating ? 'create' : 'update');
            $this->logActivity($request, $action, 'settings', $entryId, $entry['naziv'], "CNC operacija: {$entry['naziv']}");

            return response()->json($entry, $creating ? 201 : 200);
        }, 3);
    }

    public function settings(): JsonResponse
    {
        $settings = CncSetting::all()->pluck('value', 'key')->toArray();

        return response()->json([
            'transportPricePerKg' => (float) ($settings['transportPricePerKg'] ?? 0),
            'ensatPricePerPiece' => (float) ($settings['ensatPricePerPiece'] ?? 0),
            'defaultMarginPercent' => (float) ($settings['defaultMarginPercent'] ?? 20),
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        abort_unless($this->cncUser($request)->isAdmin(), 403);
        $request->validate(['defaultMarginPercent' => ['sometimes', 'required', 'numeric', 'between:0,200']]);

        foreach (['transportPricePerKg', 'ensatPricePerPiece', 'defaultMarginPercent'] as $key) {
            if ($request->has($key)) {
                CncSetting::updateOrCreate(
                    ['key' => $key],
                    ['value' => (string) $request->input($key)],
                );
            }
        }

        $this->logActivity($request, 'update', 'settings', 'general', 'Opće postavke', 'Izmijenjene opće kalkulacijske postavke');

        return $this->settings();
    }

    public function getSetting(string $key): JsonResponse
    {
        $setting = CncSetting::where('key', $key)->first();

        if (!$setting) {
            return JsonResponse::fromJsonString('null', $key === 'pdfTemplate' ? 200 : 404);
        }

        $decoded = json_decode($setting->value, true);

        return response()->json($decoded !== null ? $decoded : $setting->value);
    }

    public function putSetting(Request $request, string $key): JsonResponse
    {
        abort_if(in_array(strtolower($key), ['defaultmarginpercent', strtolower(self::MACHINING_CATALOG)], true), 405);

        if (strcasecmp($key, 'pdfTemplate') === 0) {
            abort_unless($this->cncUser($request)->isAdmin(), 403);
            $request->validate(['value' => ['required', 'array']]);
        }

        $value = $request->input('value');

        CncSetting::updateOrCreate(
            ['key' => $key],
            ['value' => is_array($value) || is_object($value) ? json_encode($value) : (string) $value],
        );

        return response()->json(['ok' => true]);
    }

    // ===================== ACTIVITY LOGS =====================

    public function activityLogs(Request $request): JsonResponse
    {
        $limit = min(500, max(1, (int) $request->query('limit', 200)));

        $logs = CncActivityLog::orderByDesc('created_at')
            ->limit($limit)
            ->get();

        return response()->json($logs);
    }

    // ===================== USERS (admin) =====================

    public function users(): JsonResponse
    {
        $users = CncUser::with('account')->orderByRaw("FIELD(role, 'admin', 'kalkulant')")
            ->orderByDesc('aktivan')
            ->orderBy('ime_prezime')
            ->get()
            ->map(fn ($u) => [
                'id' => $u->id,
                'imePrezime' => $u->account?->name ?? $u->ime_prezime,
                'linked' => $u->enalog_user_id !== null,
                'username' => $u->account?->username,
                'email' => $u->account ? ($u->account->email ?: $u->account->username) : $u->email,
                'role' => $u->effectiveRole(),
                'aktivan' => $u->aktivan,
                'permissions' => $u->permissions ?? [],
            ]);

        return response()->json($users);
    }

    private function accountForGrant(Request $request): User
    {
        $login = $request->validate(['login' => 'required|string|max:255'])['login'];
        $field = filter_var($login, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        $account = User::where($field, $login)->first();
        abort_unless($account && $account->canAccessApplication('enalog') && !$account->hasRole(User::ROLE_SUPPLIER), 422, 'Odaberi postojeći eNalog račun s pristupom aplikaciji.');
        abort_if(CncUser::where('enalog_user_id', $account->id)->exists(), 422, 'Ovaj račun već ima CNC profil.');
        return $account;
    }

    public function storeUser(Request $request): JsonResponse
    {
        $account = $this->accountForGrant($request);
        $data = $request->validate(['permissions' => 'required|array']);
        $profile = CncUser::grantFor($account, $data['permissions']);
        $this->logActivity($request, 'create', 'user', $profile->id, $account->name, 'Dodijeljen CNC pristup');
        return response()->json(['id' => $profile->id], 201);
    }

    public function linkUser(Request $request, $id): JsonResponse
    {
        $profile = CncUser::findOrFail($id);
        $account = $this->accountForGrant($request);
        abort_unless(CncUser::whereKey($id)->whereNull('enalog_user_id')->update(['enalog_user_id' => $account->id]) === 1, 409);
        $this->logActivity($request, 'link', 'user', $profile->id, $account->name, 'Povezan postojeći CNC profil');
        return response()->json(['ok' => true]);
    }

    public function updateUser(Request $request, $id): JsonResponse
    {
        $user = CncUser::findOrFail($id);
        abort_if($user->effectiveRole() === 'superadmin', 403, 'Zaštićen superadministratorski račun.');
        $data = $request->validate([
            'ime_prezime' => 'sometimes|string|min:2|max:100',
            'aktivan' => 'boolean',
            'permissions' => 'nullable|array',
        ]);

        $user->update($data);

        $action = isset($data['aktivan']) ? ($data['aktivan'] ? 'activate' : 'deactivate') : 'update';
        $this->logActivity($request, $action, 'user', $user->id, $user->ime_prezime, "Izmijenjen korisnik {$user->ime_prezime}");

        return response()->json(['ok' => true]);
    }

    // ===================== QUOTE DRAFTS =====================

    public function quoteDrafts(Request $request): JsonResponse
    {
        $user = $this->cncUser($request);
        $drafts = CncQuoteDraft::where('owner_id', $user->id)
            ->orderByDesc('updated_at_ms')
            ->get();

        return response()->json($drafts);
    }

    public function showQuoteDraft(Request $request, $draftId): JsonResponse
    {
        $user = $this->cncUser($request);
        $draft = CncQuoteDraft::where('owner_id', $user->id)
            ->where('draft_id', $draftId)
            ->first();

        return $draft ? response()->json($draft) : JsonResponse::fromJsonString('null');
    }

    public function saveQuoteDraft(Request $request): JsonResponse
    {
        $user = $this->cncUser($request);
        $data = $request->validate([
            'draft_id' => 'required|string',
            'label' => 'nullable|string|max:160',
            'position_count' => 'integer|min:0|max:500',
            'created_at_ms' => 'integer',
            'updated_at_ms' => 'integer',
            'state' => 'required|array',
        ]);

        CncQuoteDraft::updateOrCreate(
            ['owner_id' => $user->id, 'draft_id' => $data['draft_id']],
            [
                'label' => $data['label'] ?? 'Nedovršena ponuda',
                'position_count' => $data['position_count'] ?? 0,
                'created_at_ms' => $data['created_at_ms'] ?? now()->getTimestampMs(),
                'updated_at_ms' => $data['updated_at_ms'] ?? now()->getTimestampMs(),
                'state' => $data['state'],
            ],
        );

        return response()->json(['ok' => true]);
    }

    public function deleteQuoteDraft(Request $request, $draftId): JsonResponse
    {
        $user = $this->cncUser($request);
        CncQuoteDraft::where('owner_id', $user->id)
            ->where('draft_id', $draftId)
            ->delete();

        return response()->json(['ok' => true]);
    }
}
