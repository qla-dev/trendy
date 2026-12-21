<?php

namespace App\Services\WorkOrder;

use App\Services\OperatorWork\OperatorWorkService;
use App\Services\OperatorWork\WorkIntervalClosingSource;
use App\Services\Quality\QualityService;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class WorkOrderClosingService
{
    private ConnectionInterface $connection;

    public function __construct(
        private PantheonDocumentNumberGenerator $numbers,
        private PantheonClosingWorkOrderItemService $closingWorkOrderItems,
        private PantheonClosingMaterialDocumentService $materialDocuments,
        private PantheonOperationDocumentService $operationDocuments,
        private PantheonFinishedGoodsReceiptService $receiptDocuments,
        private PantheonMaterialPreparationService $materialPreparation,
        private PantheonMaterialStockService $materialStock,
        private ExcessStockService $excessStock,
        private PantheonWorkerSearchService $workers,
        private WorkOrderClosingCalculator $calculator,
        private ?OperatorWorkService $operatorWork = null,
        private ?WorkIntervalClosingSource $intervalSource = null,
        private ?QualityService $quality = null
    ) {
        $name = trim((string) config('services.work_order.target_connection', 'work_order_target'));
        $this->connection = DB::connection($name !== '' ? $name : 'work_order_target');
    }

    public function close(string $locator, array $submittedOperations, int $userId, string $userName = '', array $submittedMaterials = [], ?array $submittedReceipts = null, string $fullName = '', bool $useMeasuredWork = false, bool $useVedoPreview = false): array
    {
        $now = Carbon::now();
        $settledIntervalIds = [];

        $result = $this->connection->transaction(function () use ($locator, $submittedOperations, $submittedMaterials, $submittedReceipts, $userId, $userName, $fullName, $now, $useMeasuredWork, $useVedoPreview, &$settledIntervalIds) {
            $settledIntervalIds = [];
            $workOrder = $this->lockWorkOrder($locator);
            $existing = $this->existingClosingDocuments((string) $workOrder['acKey']);

            if (isset($existing['6600']) && (isset($existing['6100']) || isset($existing['7100']))) {
                $statusWasRestored = strtoupper(trim((string) ($workOrder['acStatusMF'] ?? ''))) !== 'Z';
                if ($statusWasRestored) {
                    // A user can reopen a WO after its final documents were
                    // already created. Retrying close must restore the final
                    // status, not claim to create duplicate documents.
                    $this->markClosed($workOrder, $this->calculator->normalizeNonNegative($workOrder['anPlanQty'] ?? 0, 'Planirana količina'), $now, $userId);
                    $this->syncClosedWorkOrderCompletion($workOrder, $now, $userId);
                }

                return $useVedoPreview
                    ? $this->alreadyClosedPreviewResult($workOrder, $existing, $statusWasRestored)
                    : $this->alreadyClosedResult($workOrder, $existing, $statusWasRestored);
            }

            $blockingExisting = $existing;
            // The dedicated stock-cleanup 6400 has a separate idempotency
            // identity; it must not be confused with a regular 6400.
            unset($blockingExisting['6400'], $blockingExisting['6400_excess']);
            if ($blockingExisting !== []) {
                throw new RuntimeException('Radni nalog ima nepotpun postojeći skup završnih dokumenata. Nije kreiran novi dokument.');
            }

            if (strtoupper(trim((string) ($workOrder['acStatusMF'] ?? ''))) === 'Z') {
                throw new RuntimeException('Radni nalog je već zatvoren.');
            }

            $producedQuantity = $this->calculator->normalizeNonNegative($workOrder['anPlanQty'] ?? null, 'Planirana količina');
            if (bccomp($producedQuantity, '0', WorkOrderClosingCalculator::SCALE) <= 0) {
                throw new RuntimeException('Planirana količina mora biti veća od nule.');
            }

            // Task 04/05: kad RN ima nalaz kontrole, prijemi dolaze iz njega
            // (odobreno → 6100, škart → 7100), a nepregledani komadi i
            // neriješena dorada blokiraju zaključivanje za svakog korisnika.
            // Ako RN ima i Vedinu evidenciju škarta (task 06), ona ispod
            // preuzima prijeme (zamjenski komadi), pa se škart ne broji dvaput.
            $quality = $this->quality?->closingQuantities((string) $workOrder['acKey'], $producedQuantity);
            if ($quality !== null) {
                if ($quality['blocking'] !== []) {
                    throw new RuntimeException('Radni nalog se ne može zaključiti dok kontrola nije završena. ' . implode(' ', $quality['blocking']));
                }
                if ($submittedReceipts !== null && !$this->sameReceipts($submittedReceipts, $quality['receipts'], $producedQuantity)) {
                    Log::info('Closing receipts replaced by quality findings.', ['work_order_key' => $workOrder['acKey'], 'submitted' => $submittedReceipts, 'quality' => $quality['receipts']]);
                }
                $submittedReceipts = $quality['receipts'];
            }

            $operationalScrapQuantity = null;
            $grossProductionQuantity = $producedQuantity;
            if ($useVedoPreview) {
                // Both ledger mutations and closing lock the same RN first. Validate
                // before generating any documents; the ledger supplies the 7100 qty.
                $scrapService = app(WorkOrderScrapService::class);
                $submittedReceipts = $scrapService->closingReceipts(
                    trim((string) $workOrder['acKey']), $producedQuantity, $submittedReceipts
                );
                $operationalScrapQuantity = $scrapService->confirmedScrapQuantity(trim((string) $workOrder['acKey']));
                $productionPlan = $scrapService->ensureProductionPlan($workOrder, $userId);
                $grossProductionQuantity = $productionPlan['gross_production_quantity'];
            }

            // FAZA 3 probni rad: iz intervala zatvara samo korisnik koji ih vidi.
            $measuredWork = $useMeasuredWork
                ? $this->measuredWork((string) $workOrder['acKey'])
                : ['measured' => false, 'operations' => [], 'net_minutes' => 0.0, 'blocking' => [], 'missing' => [], 'notices' => []];
            // Task 05: neriješena dorada blokira i RN koji se zaključuje ručno.
            if ($measuredWork['blocking'] !== []) {
                throw new RuntimeException('Radni nalog se ne može zaključiti jer evidencija rada nije kompletna. ' . implode(' ', $measuredWork['blocking']));
            }
            if ($measuredWork['measured']) {
                // Mjereni RN (task 02): operacije dolaze samo iz evidencije
                // rada operatera, a ručni redovi iz modala se ne koriste.
                if (array_filter($submittedOperations, fn ($operation) => !$this->isEmptyOperationInput((array) $operation)) !== []) {
                    Log::info('Manual closing operations ignored for a measured work order.', ['work_order_key' => $workOrder['acKey']]);
                }
                $pieces = $this->receiptPieces($submittedReceipts, $producedQuantity);
                $preparedOperations = $this->prepareMeasuredOperations($measuredWork, $producedQuantity, $pieces);
                foreach ($measuredWork['operations'] as $measuredOperation) {
                    array_push($settledIntervalIds, ...array_column($measuredOperation['entries'], 'interval_id'));
                }
            } else {
                $preparedOperations = $this->prepareOperations((string) $workOrder['acKey'], $submittedOperations, $producedQuantity);
            }
            /* if (!$preparedOperations['complete']) {
                $this->markPartiallyClosed($workOrder, $now, $userId);

                return [
                    'already_closed' => false,
                    'partial' => true,
                    'status' => 'djelomično zaključen',
                    'work_order_key' => $workOrder['acKey'],
                    'work_order_number' => $this->formatNumber((string) ($workOrder['acKeyView'] ?? $workOrder['acKey'])),
                    'message' => 'radni nalog je djelomično zaključen',
                    'documents' => [],
                ];
            } */

            $operations = $preparedOperations['operations'];
            $missingNamedMaterials = $this->zeroQuantityNamedMaterials($submittedMaterials);
            // A named material with a zero quantity is deliberately omitted
            // from the 6400. It makes this a partial close, but must not stop
            // the remaining closing documents from being created.
            $hasPendingMaterials = $missingNamedMaterials !== [];
            $materialFlow = $this->resolveMaterialFlow($workOrder, $submittedMaterials, $grossProductionQuantity);
            $materials = $materialFlow['materials'];
            if ($useVedoPreview) {
                app(WorkOrderReadinessService::class)->assertCanClose($workOrder, $operations, $materials, $submittedReceipts);
            }
            $excessMaterials = $materialFlow['excess_materials'];
            $hadExcessMaterials = $excessMaterials !== [];
            $excessIssue = $this->materialStock->limitIssueToAvailable(
                $this->connection,
                $this->excessStock->warehouse(),
                $excessMaterials
            );
            $excessMaterials = $excessIssue['items'];
            $excessShortages = $excessIssue['shortages'];
            $sourceWarehouse = $materialFlow['source_warehouse'];
            $destinationWarehouse = (string) config('work_order_closing.receipt_warehouse', 'Veleprodajno skladište');

            // A final close requires a material issue. Do not create 6600/
            // 6100 and mark the WO fully closed when the close modal contains
            // no materials; retain only the partial-close state instead. An
            // existing 6400 is the one valid retry case because its material
            // issue was already completed in an earlier transaction.
            if ($materials === [] && !$hadExcessMaterials && !isset($existing['6400']) && !$hasPendingMaterials) {
                $this->markPartiallyClosed($workOrder, $now, $userId);

                Log::info('Work order partially closed because no materials were submitted.', [
                    'work_order_key' => $workOrder['acKey'],
                    'work_order_number' => $workOrder['acKeyView'] ?? $workOrder['acKey'],
                    'user_id' => $userId,
                ]);

                return [
                    'already_closed' => false,
                    'partial' => true,
                    'status' => 'djelomično zaključen',
                    'work_order_key' => $workOrder['acKey'],
                    'work_order_number' => $this->formatNumber((string) ($workOrder['acKeyView'] ?? $workOrder['acKey'])),
                    'message' => 'radni nalog je djelomično zaključen jer materijali nisu uneseni',
                    'documents' => [],
                ];
            }

            // An empty work order has no item QIds for Pantheon document-line
            // links. Create closing positions first, then use their QIds for
            // both material and operation document links.
            $closingItems = $this->closingWorkOrderItems->createForEmptyWorkOrder(
                $this->connection,
                $workOrder,
                $operations,
                $materials,
                $now,
                $userId
            );
            $operations = $closingItems['operations'];
            $materials = $closingItems['materials'];
            $maker = $this->resolveMaker($userName, $fullName);
            $department = $this->workOrderDepartment($workOrder);
            $departmentQId = $workOrder['anDeptQId'] ?? null;
            $preparationResult = $materialFlow['uses_2005_flow']
                ? $this->prepareCloseTimeMaterials($workOrder, $materials, $now, $userId, $maker)
                : null;
            $related2005 = $materialFlow['uses_2005_flow']
                ? ($preparationResult ?? $this->materialPreparationDocument((string) $workOrder['acKey']))
                : null;
            $materialFallbackNotice = null;

            if ($materialFlow['uses_2005_flow'] && $materials !== [] && !$this->materialStock->canIssue($this->connection, $sourceWarehouse, $materials)) {
                // A WO with neither 2005 nor 6400 was never moved into WIP.
                // Preserve the legacy direct issue only for that unprocessed
                // case; never use it after an existing 6400 release.
                if ($related2005 === null && !isset($existing['6400'])) {
                    $sourceWarehouse = trim((string) config('work_order_closing.raw_material_warehouse', 'SkladiĹˇte sirovina'));
                    if ($sourceWarehouse === '') {
                        throw new RuntimeException('Konfiguracija skladiĹˇta sirovina nije postavljena.');
                    }
                    $materialFlow['name'] = 'legacy_skladiste_sirovina_to_veleprodajno_without_2005_fallback';
                    $materialFallbackNotice = 'Dokument 2005 nije pronađen. Materijal je razdužen direktno iz skladišta sirovina u veleprodajno skladište.';

                    Log::warning('Work order closing is using the raw-material fallback because no 2005 exists.', [
                        'work_order_id' => $workOrder['acKey'],
                        'source_warehouse' => $sourceWarehouse,
                        'destination_warehouse' => $destinationWarehouse,
                        'document_2005_id' => null,
                        'existing_document_6400' => false,
                    ]);
                }
            }

            Log::info('Work order material flow selected.', [
                'work_order_id' => $workOrder['acKey'],
                'work_order_created_at' => $materialFlow['created_at']->toDateTimeString(),
                'work_order_priority' => $materialFlow['priority'],
                'configured_cutoff_date' => $materialFlow['cutoff']->toDateTimeString(),
                'selected_flow' => $materialFlow['name'],
                'source_warehouse' => $sourceWarehouse,
                'destination_warehouse' => $destinationWarehouse,
                'document_2005_id' => $preparationResult['document_key'] ?? $related2005->acKey ?? $materialFlow['document_2005_id'],
            ]);
            $materialTotal = $this->calculator->add(
                $this->materialCostTotal((string) $workOrder['acKey']),
                $this->calculator->add(
                    $this->preparedMaterialCostTotal($materials),
                    $this->preparedMaterialCostTotal($excessMaterials)
                )
            );
            $operationTotal = '0';

            foreach ($operations as $operation) {
                $operationTotal = $this->calculator->add(
                    $operationTotal,
                    $this->calculator->operation(
                        $operation['minutes_per_unit'],
                        $operation['price_per_minute'],
                        $producedQuantity
                    )['totalCost']
                );
            }

            $receiptCalculation = $this->calculator->receipt($materialTotal, $operationTotal, $producedQuantity);
            $receipts = $this->prepareReceipts($submittedReceipts, $producedQuantity);
            $materialNumber = $materials === []
                ? null
                : $this->numbers->next($this->connection, '6400', $now);
            $operationNumber = $this->numbers->next($this->connection, (string) config('work_order_closing.operation_document_type', '6600'), $now);
            $receiptNumbers = array_map(function (array $receipt) use ($now) {
                $type = $receipt['target'] === 'scrap'
                    ? (string) config('work_order_closing.scrap_receipt_document_type', '7100')
                    : (string) config('work_order_closing.receipt_document_type', '6100');

                return $this->numbers->next($this->connection, $type, $now);
            }, $receipts);
            $primaryReceiptNumber = $receiptNumbers[0];
            $consignee = trim((string) ($workOrder['acReceiver'] ?: $workOrder['acConsignee'] ?? ''));

            if ($consignee === '') {
                throw new RuntimeException('Pantheon primalac radnog naloga nije pronađen.');
            }

            $materialResult = $materialNumber === null ? null : $this->materialDocuments->create(
                $this->connection,
                $materialNumber,
                $primaryReceiptNumber,
                $workOrder,
                $materials,
                $now,
                $userId,
                [
                    'receiver' => $consignee,
                    'issuer' => $sourceWarehouse,
                    'receiver_stock' => 'N',
                    'issuer_stock' => 'Y',
                    'maker' => $maker,
                    'department' => $department,
                    'department_qid' => $departmentQId,
                    'way_of_sale' => 'I',
                ]
            );
            if ($materialResult !== null) {
                if ($sourceWarehouse === '') {
                    throw new RuntimeException('Konfiguracija međuskladišta nije postavljena.');
                }
                $this->materialStock->issue($this->connection, $sourceWarehouse, $materials, $now, $userId);
                if ($useVedoPreview) {
                    app(WorkOrderReadinessService::class)->applyReturnedMaterialValues($workOrder, $sourceWarehouse, $materials, $now, $userId);
                }
            }

            // A dedicated 6400 for this temporary cleanup workflow. Normal
            // material documents remain unchanged and use their old issuer.
            // Generate this number only after the regular 6400 (if any) has
            // been inserted. A single closing transaction can legitimately
            // create two 6400 documents, so pre-generating both would give
            // them the same sequence value.
            $excessMaterialNumber = $excessMaterials === []
                ? null
                : $this->numbers->next($this->connection, '6400', $now);
            $excessMaterialResult = $excessMaterialNumber === null ? null : $this->materialDocuments->create(
                $this->connection,
                $excessMaterialNumber,
                $primaryReceiptNumber,
                $workOrder,
                $excessMaterials,
                $now,
                $userId,
                [
                    'receiver' => $consignee,
                    'issuer' => $this->excessStock->warehouse(),
                    'receiver_stock' => 'N',
                    'issuer_stock' => 'Y',
                    'maker' => $maker,
                    'department' => $department,
                    'department_qid' => $departmentQId,
                    'way_of_sale' => 'I',
                    'internal_note' => $this->excessStock->documentMarker(),
                ]
            );
            if ($excessMaterialResult !== null) {
                $this->materialStock->issue($this->connection, $this->excessStock->warehouse(), $excessMaterials, $now, $userId);
            }

            $operationResult = $this->operationDocuments->create(
                $this->connection,
                $operationNumber,
                $primaryReceiptNumber,
                $workOrder,
                $operations,
                $now,
                $userId,
                $producedQuantity,
                [
                    'receiver' => $consignee,
                    'issuer' => (string) config('work_order_closing.operation_warehouse', 'RN skladište'),
                    'receiver_stock' => 'N',
                    'issuer_stock' => 'Y',
                    'maker' => $maker,
                    'department' => $department,
                    'department_qid' => $departmentQId,
                    'way_of_sale' => 'I',
                ]
            );

            $receiptResults = [];
            foreach ($receipts as $index => $receipt) {
                $quantity = $receipt['quantity'];
                $receiptResults[] = $this->receiptDocuments->create(
                    $this->connection,
                    $receiptNumbers[$index],
                    $workOrder,
                    $this->receiptCalculationForQuantity($receiptCalculation, $quantity),
                    $now,
                    $userId,
                    $quantity,
                    [
                        'receiver' => $receipt['target'] === 'scrap'
                            ? (string) config('work_order_closing.scrap_receipt_warehouse', 'Skladište škarta')
                            : (string) config('work_order_closing.receipt_warehouse', 'Veleprodajno skladište'),
                        'issuer' => $consignee,
                        'receiver_stock' => 'Y',
                        'issuer_stock' => 'N',
                        'maker' => $maker,
                        'department' => $department,
                        'department_qid' => $departmentQId,
                        'way_of_sale' => 'U',
                    ]
                );
            }

            if ($hasPendingMaterials) {
                $this->markPartiallyClosed($workOrder, $now, $userId);
            } else {
                $this->markClosed($workOrder, $producedQuantity, $now, $userId, $operationalScrapQuantity);
                $this->syncClosedWorkOrderCompletion($workOrder, $now, $userId);
            }

            Log::info('Work order closed through eNalog.', [
                'work_order_key' => $workOrder['acKey'],
                'material_document' => $materialResult['document_number'] ?? null,
                'excess_material_document' => $excessMaterialResult['document_number'] ?? null,
                'operation_document' => $operationResult['document_number'],
                'receipt_documents' => array_column($receiptResults, 'document_number'),
                'created_work_order_items' => $closingItems['created_items'],
                'excess_stock_shortages' => $excessShortages,
                'user_id' => $userId,
            ]);
            if ($excessShortages !== []) {
                Log::warning('Work order closed with an excess-stock issue shortfall.', [
                    'work_order_key' => $workOrder['acKey'],
                    'shortages' => $excessShortages,
                    'excess_material_document' => $excessMaterialResult['document_number'] ?? null,
                ]);
            }

            $excessShortageNotices = array_map(static function (array $shortage): string {
                $unit = trim($shortage['unit']);
                return 'Dodatni materijal ' . $shortage['code'] . ': planirano ' . $shortage['requested']
                    . ', razduženo ' . $shortage['issued'] . ', nerazduženo ' . $shortage['missing']
                    . ($unit === '' ? '' : ' ' . $unit) . ' zbog nedovoljne zalihe.';
            }, $excessShortages);

            $createdDocumentsMessage = 'kreirani dokumenti ' . implode(' i ', array_filter([
                ($preparationResult['created'] ?? false) ? $preparationResult['document_number'] : null,
                $materialResult['document_number'] ?? null,
                $excessMaterialResult['document_number'] ?? null,
                $operationResult['document_number'],
                ...array_column($receiptResults, 'document_number'),
            ]));

            return [
                'already_closed' => false,
                'partial' => $hasPendingMaterials,
                'status' => $hasPendingMaterials ? 'djelomično zaključen' : 'zaključen',
                'work_order_key' => $workOrder['acKey'],
                'work_order_number' => $this->formatNumber((string) ($workOrder['acKeyView'] ?? $workOrder['acKey'])),
                'message' => implode(' ', array_filter([
                    $hasPendingMaterials ? 'Radni nalog je djelomično zaključen jer materijal nema unesenu količinu.' : null,
                    $materialFallbackNotice,
                    $excessShortageNotices === [] ? null : 'Dio dodatnog materijala nije razdužen zbog nedovoljne zalihe.',
                    $createdDocumentsMessage,
                ])),
                'notices' => array_merge($materialFallbackNotice === null ? [] : [$materialFallbackNotice], $excessShortageNotices),
                'documents' => array_values(array_filter([
                    ($preparationResult['created'] ?? false) ? $preparationResult : null,
                    $materialResult,
                    $excessMaterialResult,
                    $operationResult,
                    ...$receiptResults,
                ])),
                'costs' => $receiptCalculation,
                'pending_materials' => $missingNamedMaterials,
                'excess_stock_shortages' => $excessShortages,
                'measured_work' => $measuredWork['measured'],
            ];
        }, 3);

        // Ledger nije dio SQL transakcije. Intervali se označavaju tek nakon
        // potvrđenog 6600, a neuspjeh oznake ne poništava zaključeni RN.
        $operationDocument = collect($result['documents'] ?? [])->firstWhere('document_type', (string) config('work_order_closing.operation_document_type', '6600'));
        if ($settledIntervalIds !== [] && $operationDocument !== null && $this->operatorWork !== null) {
            try {
                $this->operatorWork->markSettled($settledIntervalIds, (string) $operationDocument['document_number'], $now);
            } catch (\Throwable $exception) {
                Log::error('Operator work intervals were not marked as settled.', [
                    'work_order_key' => $result['work_order_key'] ?? null,
                    'document' => $operationDocument['document_number'],
                    'message' => $exception->getMessage(),
                ]);
            }
        }

        return $result;
    }

    /**
     * Pregled mjerenog rada za modal Zaključi RN, bez zaključavanja RN-a.
     */
    public function closingWorkSummary(string $locator): array
    {
        $workOrder = $this->findWorkOrder($locator);
        $measured = $this->measuredWork((string) $workOrder['acKey']);
        $quality = $this->closingQuality($workOrder);
        $format = fn (float $minutes): float => round($minutes, 2);

        return [
            'mode' => $measured['measured'] ? 'intervals' : 'manual',
            'work_order_key' => (string) $workOrder['acKey'],
            'net_minutes' => $format($measured['net_minutes']),
            'blocking' => array_values(array_unique(array_merge($quality['blocking'] ?? [], $measured['blocking']))),
            'quality' => $quality,
            'missing' => $measured['missing'],
            'notices' => $measured['notices'],
            'operations' => array_map(fn (array $operation) => [
                'item_qid' => $operation['item_qid'],
                'position' => $operation['position'],
                'code' => $operation['code'],
                'name' => $operation['name'],
                'gross_minutes' => $format($operation['gross_minutes']),
                'holdup_minutes' => $format($operation['holdup_minutes']),
                'break_minutes' => $format($operation['break_minutes']),
                'net_minutes' => $format($operation['net_minutes']),
                'repair_net_minutes' => $format($operation['repair_net_minutes'] ?? 0.0),
                'open' => $operation['open'],
                'entries' => array_map(fn (array $entry) => [
                    'kind' => $entry['kind'] ?? 'regular',
                    'worker' => $entry['worker'],
                    'machine' => $entry['machine'],
                    'started_at' => $entry['started_at']->toIso8601String(),
                    'ended_at' => $entry['ended_at']->toIso8601String(),
                    'gross_minutes' => $format($entry['gross_minutes']),
                    'holdup_minutes' => $format($entry['holdup_minutes']),
                    'break_minutes' => $format($entry['break_minutes']),
                    'net_minutes' => $format($entry['net_minutes']),
                    'holdups' => $entry['holdups'],
                    'manual' => $entry['manual'],
                    'corrected' => $entry['corrected'],
                ], $operation['entries']),
            ], $measured['operations']),
        ];
    }

    /**
     * Nalaz kontrole za modal Zaključi RN (task 04/05), za svakog korisnika:
     * količine prijema i razlozi blokade. Null kad RN nema nalaz kontrole.
     */
    public function closingQualitySummary(string $locator): ?array
    {
        return $this->closingQuality($this->findWorkOrder($locator));
    }

    private function closingQuality(array $workOrder): ?array
    {
        return $this->quality?->closingQuantities((string) $workOrder['acKey'], $workOrder['anPlanQty'] ?? 0);
    }

    private function sameReceipts(array $submitted, array $quality, string $producedQuantity): bool
    {
        try {
            return $this->prepareReceipts($submitted, $producedQuantity) == $this->prepareReceipts($quality, $producedQuantity);
        } catch (RuntimeException) {
            return false;
        }
    }

    private function measuredWork(string $workOrderKey): array
    {
        // Task 05: dorada koja nije ponovo pregledana blokira zaključivanje.
        $qualityBlocking = $this->quality?->closingBlockers($workOrderKey) ?? [];
        $empty = ['measured' => false, 'operations' => [], 'net_minutes' => 0.0, 'blocking' => $qualityBlocking, 'missing' => [], 'notices' => []];
        if ($this->operatorWork === null || $this->intervalSource === null) {
            return $empty;
        }

        $intervals = $this->operatorWork->rawIntervalsForWorkOrder($workOrderKey);
        if ($intervals === []) {
            return $empty;
        }

        $operations = $this->operationRows($workOrderKey)->map(function ($row) {
            $code = strtoupper(trim((string) $row->acIdent));

            return [
                'item_qid' => (int) $row->anQId,
                'position' => (int) $row->anNo,
                'code' => $code,
                'name' => trim((string) ($row->acDescr ?? $code)),
                // Isto pravilo kao u ručnom toku: OP30 nije obavezna.
                'optional' => $code === 'OP30',
                'checkpoint' => $this->isScanCheckpointOperation($code, (string) ($row->acDescr ?? '')),
            ];
        })->all();

        $summary = $this->intervalSource->summarize($intervals, $operations);
        $summary['blocking'] = array_merge($summary['blocking'], $qualityBlocking);

        return $summary;
    }

    /**
     * Operacije za 6600 iz završenih intervala. Ukupne minute 6600 su zbir
     * neto minuta svih operatera. Na radnikovom redu je anTn = neto ÷ (ispravno
     * + škart), a anTime su neto minute tog intervala.
     */
    private function prepareMeasuredOperations(array $measuredWork, string $producedQuantity, string $pieces): array
    {
        $prepared = [];
        foreach ($measuredWork['operations'] as $operation) {
            if ($operation['entries'] === []) {
                continue;
            }

            $catalog = $this->connection->table('dbo.tHE_SetItem')
                ->whereRaw("LTRIM(RTRIM(ISNULL(acIdent, ''))) = ?", [$operation['code']])
                ->first(['anPrStPrice']);
            if ($catalog === null) {
                throw new RuntimeException('Pantheon operacija nije pronađena: ' . $operation['code']);
            }

            $operationNet = '0';
            $workerEntries = [];
            foreach ($operation['entries'] as $entry) {
                $worker = $this->workers->findActive($entry['worker_qid']);
                if ($worker === null) {
                    throw new RuntimeException('Radnik ' . $entry['worker'] . ' iz evidencije rada nije aktivan u Pantheonu.');
                }

                $net = $this->minutesDecimal($entry['net_minutes']);
                $operationNet = $this->calculator->add($operationNet, $net);
                $workerEntries[] = [
                    'worker' => $worker,
                    'minutes_per_unit' => $this->calculator->divide($net, $producedQuantity),
                    'total_minutes' => $net,
                    'minutes_per_piece' => $this->calculator->divide($net, $pieces),
                    'downtime' => $this->minutesDecimal($entry['holdup_minutes']),
                    'start_time' => $entry['started_at']->format('H:i'),
                    'end_time' => $entry['ended_at']->format('H:i'),
                    'begin_at' => $entry['started_at'],
                    'end_at' => $entry['ended_at'],
                    'note' => trim((($entry['kind'] ?? 'regular') === 'repair' ? 'Dorada. ' : '')
                        . ($entry['machine'] !== '' ? 'Mašina: ' . $entry['machine'] . '. ' : '') . 'eNalog interval ' . $entry['interval_id']),
                    // Task 03: šifrirani zastoji idu u tHF_WOExItemWorkHoldUps.
                    // "Ostalo" nema Pantheon šifru i ostaje samo u anHoldUp i u e-Nalogu.
                    'holdup_details' => array_values(array_map(fn (array $holdup) => [
                        'reason_qid' => (int) $holdup['reason_qid'],
                        'minutes' => $this->minutesDecimal($holdup['minutes']),
                    ], array_filter($entry['holdups'], fn (array $holdup) => (int) ($holdup['reason_qid'] ?? 0) > 0 && $holdup['minutes'] > 0))),
                ];
            }

            $prepared[] = [
                'item_qid' => $operation['item_qid'],
                'position' => $operation['position'],
                'code' => $operation['code'],
                'name' => $operation['name'],
                'minutes_per_unit' => $this->calculator->divide($operationNet, $producedQuantity),
                'price_per_minute' => $this->calculator->normalizeNonNegative($catalog->anPrStPrice ?? null, 'Cijena operacije'),
                'worker_entries' => $workerEntries,
            ];
        }

        return ['complete' => true, 'operations' => $prepared];
    }

    /** Ispravno + škart iz prijema. Bez škarta je to planirana količina. */
    private function receiptPieces(?array $submittedReceipts, string $producedQuantity): string
    {
        $pieces = $this->calculator->add(...array_column($this->prepareReceipts($submittedReceipts, $producedQuantity), 'quantity'));

        return bccomp($pieces, '0', WorkOrderClosingCalculator::SCALE) > 0 ? $pieces : $producedQuantity;
    }

    private function minutesDecimal(float $minutes): string
    {
        return number_format(max(0.0, round($minutes, WorkOrderClosingCalculator::SCALE)), WorkOrderClosingCalculator::SCALE, '.', '');
    }

    /**
     * Repairs only a missing dedicated excess-stock 6400 on an otherwise
     * closed RN. This is intentionally separate from regular closing logic.
     */
    public function recoverMissingExcessStock6400(string $locator, int $userId, string $userName = ''): ?array
    {
        if (!$this->excessStock->isEnabled()) return null;
        $now = Carbon::now();

        return $this->connection->transaction(function () use ($locator, $userId, $userName, $now) {
            $workOrder = $this->lockWorkOrder($locator);
            $existing = $this->existingClosingDocuments((string) $workOrder['acKey']);
            $receipt = $existing['6100'] ?? $existing['7100'] ?? null;
            if (!isset($existing['6600']) || $receipt === null) {
                throw new RuntimeException('RN nema kompletne završne dokumente potrebne za recovery posebnog 6400.');
            }
            if (isset($existing['6400_excess'])) {
                return null;
            }

            $materials = $this->excessStock->closeMaterials($this->connection, (string) $workOrder['acKey']);
            if ($materials === []) {
                return null;
            }
            if (!$this->materialStock->canIssue($this->connection, $this->excessStock->warehouse(), $materials)) {
                throw new RuntimeException('Nema dovoljno zalihe u skladištu dodatnih sirovina za recovery posebnog 6400.');
            }

            $consignee = trim((string) ($workOrder['acReceiver'] ?: $workOrder['acConsignee'] ?? ''));
            if ($consignee === '') {
                throw new RuntimeException('Pantheon primalac radnog naloga nije pronađen.');
            }
            $number = $this->numbers->next($this->connection, '6400', $now);
            $receiptNumber = [
                'key' => (string) $receipt['acKey'],
                'number' => (string) ($receipt['acKeyView'] ?? $receipt['acKey']),
                'type' => (string) ($receipt['acDocType'] ?? '6100'),
            ];
            $result = $this->materialDocuments->create(
                $this->connection,
                $number,
                $receiptNumber,
                $workOrder,
                $materials,
                $now,
                $userId,
                [
                    'receiver' => $consignee,
                    'issuer' => $this->excessStock->warehouse(),
                    'receiver_stock' => 'N',
                    'issuer_stock' => 'Y',
                    'maker' => $this->resolveMaker($userName),
                    'department' => $this->workOrderDepartment($workOrder),
                    'department_qid' => $workOrder['anDeptQId'] ?? null,
                    'way_of_sale' => 'I',
                    'internal_note' => $this->excessStock->documentMarker(),
                ]
            );
            $this->materialStock->issue($this->connection, $this->excessStock->warehouse(), $materials, $now, $userId);

            Log::warning('Recovered missing excess-stock 6400 for a closed work order.', [
                'work_order_key' => $workOrder['acKey'],
                'document_number' => $result['document_number'],
                'user_id' => $userId,
            ]);

            return $result;
        }, 3);
    }

    private function lockWorkOrder(string $locator): array
    {
        return $this->findWorkOrder($locator, true);
    }

    private function findWorkOrder(string $locator, bool $lock = false): array
    {
        $normalized = preg_replace('/\D+/', '', trim($locator));
        $normalized = is_string($normalized) ? $normalized : '';
        $row = $this->connection->selectOne(
            "SELECT TOP 1 * FROM dbo.tHF_WOEx" . ($lock ? ' WITH (UPDLOCK, HOLDLOCK)' : '') . "
             WHERE LTRIM(RTRIM(acKey)) = ?
                OR LTRIM(RTRIM(acKeyView)) = ?
                OR REPLACE(REPLACE(LTRIM(RTRIM(acKeyView)), '-', ''), ' ', '') = ?",
            [trim($locator), trim($locator), $normalized]
        );

        if ($row === null) {
            throw new RuntimeException('Radni nalog nije pronađen.');
        }

        return (array) $row;
    }

    private function operationRows(string $workOrderKey): \Illuminate\Support\Collection
    {
        return $this->connection->table('dbo.tHF_WOExItem as wi')
            ->leftJoin('dbo.tHE_SetItem as si', 'si.acIdent', '=', 'wi.acIdent')
            ->where('wi.acKey', $workOrderKey)
            ->where(function ($query) {
                $query->whereIn('wi.acOperationType', ['D', 'O'])
                    ->orWhereRaw("LTRIM(RTRIM(ISNULL(si.acSetOfItem, ''))) = 'OPR'");
            })
            ->orderBy('wi.anNo')
            ->get([
                'wi.anQId', 'wi.anNo', 'wi.acIdent', 'wi.acDescr', 'wi.acIssueFinished',
                'si.anQId as ident_qid', 'si.anPrStPrice',
            ]);
    }

    private function prepareOperations(string $workOrderKey, array $submitted, string $producedQuantity): array
    {
        $rows = $this->operationRows($workOrderKey);

        $workOrderHasItems = $this->connection->table('dbo.tHF_WOExItem')
            ->where('acKey', $workOrderKey)
            ->exists();
        $submittedByItem = [];
        $manualInputs = [];
        foreach ($submitted as $operation) {
            $qid = (int) ($operation['item_qid'] ?? 0);
            if ($qid > 0) {
                // A closing modal can retain an old client-side item id. For
                // an entirely empty WO there is no valid item to match, so a
                // coded row is manual input and receives a fresh WO item QId
                // later in the same close transaction.
                if (!$workOrderHasItems && trim((string) ($operation['code'] ?? '')) !== '') {
                    Log::warning('Ignoring stale operation item QId on empty work order closing.', [
                        'work_order_key' => $workOrderKey,
                        'submitted_item_qid' => $qid,
                        'operation_code' => strtoupper(trim((string) $operation['code'])),
                    ]);
                    $operation['item_qid'] = null;
                    $manualInputs[] = $operation;
                    continue;
                }

                $submittedByItem[$qid][] = $operation;
            } elseif (!$this->isEmptyOperationInput($operation)) {
                $manualInputs[] = $operation;
            }
        }

        $rowsByItemQId = $rows->keyBy(fn ($row) => (int) $row->anQId);
        if (array_diff(array_keys($submittedByItem), array_keys($rowsByItemQId->all())) !== []) {
            throw new RuntimeException('Zahtjev sadrži operaciju koja ne pripada radnom nalogu.');
        }

        $prepared = [];
        $complete = true;
        foreach ($rows as $row) {
            $itemQId = (int) $row->anQId;
            $inputs = $submittedByItem[$itemQId] ?? [];
            $operationCode = strtoupper(trim((string) ($inputs[0]['code'] ?? $row->acIdent)));
            // Bravarija and Kontrola are scan checkpoints, not production
            // work. They must never require a worker/duration or result in a
            // 6600 line (or a worker-time record) while closing the RN.
            if ($this->isScanCheckpointOperation($operationCode, (string) ($row->acDescr ?? ''))) {
                continue;
            }
            if ($inputs === []) {
                if ($operationCode !== 'OP30') {
                    $complete = false;
                }
                continue;
            }

            $price = null;
            $minutesPerUnit = '0';
            $workerEntries = [];

            foreach ($inputs as $input) {
                // OP30 is optional only when an individual row is completely
                // empty. A partially entered OP30 row still needs both a
                // worker and duration before final documents can be created.
                if ($operationCode === 'OP30' && $this->isEmptyOperationInput($input)) {
                    continue;
                }

                if (!$this->hasCompleteOperationInput($input)) {
                    $complete = false;
                    continue;
                }

                if ($price === null) {
                    $catalog = $this->connection->table('dbo.tHE_SetItem')
                        ->whereRaw("LTRIM(RTRIM(ISNULL(acIdent, ''))) = ?", [$operationCode])
                        ->first(['anPrStPrice']);
                    if ($catalog === null) {
                        throw new RuntimeException('Pantheon operacija nije pronađena: ' . $operationCode);
                    }
                    $price = $this->calculator->normalizeNonNegative($catalog->anPrStPrice ?? null, 'Cijena operacije');
                }

                $worker = $this->workers->findActive((int) ($input['worker_id'] ?? 0));
                if ($worker === null) {
                    throw new RuntimeException('Odabrani radnik ne postoji ili nije aktivan u Pantheonu.');
                }

                $timing = $this->operationTiming($input, $producedQuantity);
                $minutesPerUnit = $this->calculator->add($minutesPerUnit, $timing['minutes']);
                $workerEntries[] = [
                    'worker' => $worker,
                    'minutes_per_unit' => $timing['minutes'],
                    'downtime' => $timing['downtime'],
                    'start_time' => $timing['start_time'],
                    'end_time' => $timing['end_time'],
                ];
            }

            if ($workerEntries === []) {
                continue;
            }

            // Multiple copied rows are one Pantheon operation. Their entered
            // times are summed before document and operation-cost creation.
            $prepared[] = [
                'item_qid' => $itemQId,
                'position' => (int) $row->anNo,
                'code' => $operationCode,
                'name' => trim((string) ($row->acDescr ?? $operationCode)),
                'minutes_per_unit' => $minutesPerUnit,
                'price_per_minute' => $price,
                'worker_entries' => $workerEntries,
            ];
        }

        foreach ($manualInputs as $input) {
            if ($this->isScanCheckpointOperation((string) ($input['code'] ?? ''))) {
                continue;
            }
            if (!$this->hasCompleteOperationInput($input)) {
                $complete = false;
                continue;
            }

            $code = strtoupper(trim((string) ($input['code'] ?? '')));
            if ($code === '') {
                throw new RuntimeException('Šifra ručno unesene operacije je obavezna.');
            }

            $catalog = $this->connection->table('dbo.tHE_SetItem')
                ->whereRaw("LTRIM(RTRIM(ISNULL(acIdent, ''))) = ?", [$code])
                ->first(['acIdent', 'acName', 'anPrStPrice']);
            if ($catalog === null) {
                throw new RuntimeException('Pantheon operacija nije pronađena: ' . $code);
            }

            $worker = $this->workers->findActive((int) ($input['worker_id'] ?? 0));
            if ($worker === null) {
                throw new RuntimeException('Odabrani radnik ne postoji ili nije aktivan u Pantheonu.');
            }
            $timing = $this->operationTiming($input, $producedQuantity);
            $prepared[] = [
                'item_qid' => 0,
                'position' => 0,
                'code' => trim((string) $catalog->acIdent),
                'name' => trim((string) ($catalog->acName ?? $code)),
                'minutes_per_unit' => $timing['minutes'],
                'price_per_minute' => $this->calculator->normalizeNonNegative($catalog->anPrStPrice ?? null, 'Cijena operacije'),
                'worker_entries' => [[
                    'worker' => $worker,
                    'minutes_per_unit' => $timing['minutes'],
                    'downtime' => $timing['downtime'],
                    'start_time' => $timing['start_time'],
                    'end_time' => $timing['end_time'],
                ]],
            ];
        }

        if ($rows->isEmpty() && $prepared === []) {
            $complete = false;
        }

        return ['complete' => $complete, 'operations' => $prepared];
    }

    private function isScanCheckpointOperation(string $code, string $name = ''): bool
    {
        $code = strtoupper(trim($code));
        if (in_array($code, ['OP50', 'OP60'], true)) {
            return true;
        }

        $name = strtolower(trim($name));

        return str_contains($name, 'bravar') || str_contains($name, 'kontrol');
    }

    private function hasCompleteOperationInput(array $input): bool
    {
        $workerId = (int) ($input['worker_id'] ?? 0);
        $duration = trim((string) ($input['duration'] ?? ''));
        $time = trim((string) ($input['time'] ?? ''));
        $start = trim((string) ($input['start_time'] ?? ''));
        $end = trim((string) ($input['end_time'] ?? ''));

        return $workerId > 0 && ($duration !== '' || $time !== '' || ($start !== '' && $end !== ''));
    }

    private function isEmptyOperationInput(array $input): bool
    {
        // The code is prefilled for existing WO positions and can be selected
        // in a manual row. A code alone is not work performed, therefore it
        // must be treated as an empty placeholder instead of an incomplete
        // operation that blocks the rest of the closing request.
        return (int) ($input['worker_id'] ?? 0) < 1
            && trim((string) ($input['duration'] ?? '')) === ''
            && trim((string) ($input['time'] ?? '')) === ''
            && trim((string) ($input['start_time'] ?? '')) === ''
            && trim((string) ($input['end_time'] ?? '')) === '';
    }

    private function operationTiming(array $input, string $producedQuantity): array
    {
        $start = trim((string) ($input['start_time'] ?? ''));
        $end = trim((string) ($input['end_time'] ?? ''));
        $downtime = trim((string) ($input['downtime'] ?? '')) === ''
            ? '0.000000'
            : $this->calculator->normalizeNonNegative($input['downtime'], 'Zastoj');

        if ($start === '' && $end === '') {
            $totalDuration = trim((string) ($input['duration'] ?? ''));
            $minutes = $totalDuration !== ''
                ? $this->calculator->divide(
                    $this->calculator->normalizeNonNegative($totalDuration, 'Trajanje'),
                    $producedQuantity
                )
                : $this->calculator->normalizeNonNegative($input['time'] ?? null, 'Trajanje (min/jedinici)');

            return [
                'minutes' => $minutes,
                'downtime' => $downtime,
                'start_time' => '',
                'end_time' => '',
            ];
        }

        if ($start === '' || $end === '') {
            throw new RuntimeException('Početno i završno vrijeme moraju biti uneseni zajedno.');
        }

        $startMinutes = $this->clockMinutes($start);
        $endMinutes = $this->clockMinutes($end);
        if ($startMinutes === null || $endMinutes === null) {
            throw new RuntimeException('Vrijeme operacije mora biti u formatu HH:MM.');
        }

        if ($endMinutes < $startMinutes) {
            throw new RuntimeException('Završno vrijeme ne može biti prije početnog vremena.');
        }

        // Start/end is the row's total elapsed labour time. Convert it to the
        // per-piece duration required by Pantheon's quantity-scaled 6600 line.
        return [
            'minutes' => $this->calculator->divide($this->netOperationMinutes(
                (string) (($endMinutes - $startMinutes) - $this->breakOverlapMinutes($startMinutes, $endMinutes)),
                $downtime
            ), $producedQuantity),
            'downtime' => $downtime,
            'start_time' => $this->formatClockMinutes($startMinutes),
            'end_time' => $this->formatClockMinutes($endMinutes),
        ];
    }

    private function netOperationMinutes(string $grossMinutes, string $downtime): string
    {
        $netMinutes = bcsub($grossMinutes, $downtime, WorkOrderClosingCalculator::SCALE);

        if (bccomp($netMinutes, '0', WorkOrderClosingCalculator::SCALE) < 0) {
            throw new RuntimeException('Zastoj ne može biti veći od trajanja operacije.');
        }

        return $netMinutes;
    }

    private function clockMinutes(string $value): ?int
    {
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $value, $matches) !== 1) {
            return null;
        }

        return ((int) $matches[1] * 60) + (int) $matches[2];
    }

    private function breakOverlapMinutes(int $operationStart, int $operationEnd): int
    {
        $overlap = 0;

        foreach (\App\Services\OperatorWork\WorkIntervalTiming::SHIFT_BREAKS as [$start, $end]) {
            $overlap += max(0, min($operationEnd, $end) - max($operationStart, $start));
        }

        return $overlap;
    }

    private function formatClockMinutes(int $minutes): string
    {
        return str_pad((string) intdiv($minutes, 60), 2, '0', STR_PAD_LEFT)
            . ':' . str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT);
    }

    private function materialCostTotal(string $workOrderKey): string
    {
        $value = $this->connection->table('dbo.tHE_Move as m')
            ->join('dbo.tHF_LinkMoveWOEx as l', 'l.acKey', '=', 'm.acKey')
            ->where('l.acLnkKey', $workOrderKey)
            ->where('m.acDocType', '6400')
            ->sum('m.anValue');

        return $this->calculator->normalizeNonNegative($value ?? 0, 'Trošak materijala');
    }

    private function submittedMaterialCostTotal(array $submitted): string
    {
        $total = '0';
        foreach ($submitted as $material) {
            $code = strtoupper(trim((string) ($material['code'] ?? '')));
            $quantity = trim((string) ($material['quantity'] ?? ''));
            if ($code === '' && $quantity === '') {
                continue;
            }
            if ($code === '' || $quantity === '') {
                throw new RuntimeException('Šifra i količina materijala moraju biti unesene zajedno.');
            }
            $catalog = $this->connection->table('dbo.tHE_SetItem')
                ->whereRaw("LTRIM(RTRIM(ISNULL(acIdent, ''))) = ?", [$code])
                ->first(['anPrStPrice']);
            if ($catalog === null) {
                throw new RuntimeException('Pantheon materijal nije pronađen: ' . $code);
            }
            $total = $this->calculator->add($total, $this->calculator->operation(
                $this->calculator->normalizeNonNegative(str_replace(',', '.', $quantity), 'Količina materijala'),
                $this->calculator->normalizeNonNegative($catalog->anPrStPrice ?? null, 'Cijena materijala'),
                '1'
            )['totalCost']);
        }

        return $total;
    }

    private function prepareReceipts(?array $submitted, string $producedQuantity): array
    {
        // The modal always supplies this. Keeping a default here preserves older
        // internal callers while the HTTP request requires an explicit tab value.
        $submitted ??= [['target' => 'vp', 'quantity' => $producedQuantity]];
        $prepared = [];
        $total = '0';

        foreach ($submitted as $receipt) {
            $target = trim((string) ($receipt['target'] ?? ''));
            $quantity = trim((string) ($receipt['quantity'] ?? ''));
            if ($target === '' && $quantity === '') {
                continue;
            }
            if (!in_array($target, ['vp', 'scrap'], true) || $quantity === '') {
                throw new RuntimeException('Prijem mora imati odredište i količinu.');
            }

            $normalizedQuantity = $this->calculator->normalizeNonNegative($quantity, 'Količina prijema');
            if (bccomp($normalizedQuantity, '0', WorkOrderClosingCalculator::SCALE) <= 0) {
                throw new RuntimeException('Količina prijema mora biti veća od nule.');
            }
            if (isset($prepared[$target])) {
                throw new RuntimeException('Za svako skladište može se unijeti samo jedan prijem.');
            }

            $prepared[$target] = ['target' => $target, 'quantity' => $normalizedQuantity];
            $total = $this->calculator->add($total, $normalizedQuantity);
        }

        if (
            $prepared === []
            || bccomp($total, $producedQuantity, WorkOrderClosingCalculator::SCALE) < 0
            || (
                !isset($prepared['scrap'])
                && bccomp($total, $producedQuantity, WorkOrderClosingCalculator::SCALE) > 0
            )
        ) {
            throw new RuntimeException('Ukupna količina prijema mora biti jednaka planiranoj količini, osim kada je dodat škart.');
        }

        // Keep VP first so the 6400 and 6600 cross-reference uses it whenever
        // both receipts are present.
        $ordered = [];
        foreach (['vp', 'scrap'] as $target) {
            if (isset($prepared[$target])) {
                $ordered[] = $prepared[$target];
            }
        }

        return $ordered;
    }

    private function receiptCalculationForQuantity(array $calculation, string $quantity): array
    {
        $calculation['totalPrice'] = $this->calculator->multiply((string) $calculation['pricePerUnit'], $quantity);
        $calculation['materialTotal'] = $this->calculator->multiply((string) $calculation['materialCostPerUnit'], $quantity);
        $calculation['operationTotal'] = $this->calculator->multiply((string) $calculation['operationCostPerUnit'], $quantity);

        return $calculation;
    }

    /**
     * Closing-material quantities are entered per finished piece. Convert them
     * to the total quantity required by this work order before creating any
     * material documents or changing warehouse stock.
     */
    private function prepareMaterials(array $submitted, string $producedQuantity): array
    {
        $prepared = [];

        foreach ($submitted as $material) {
            $code = strtoupper(trim((string) ($material['code'] ?? '')));
            $quantity = trim((string) ($material['quantity'] ?? ''));
            if ($code === '' && $quantity === '') {
                continue;
            }
            if ($code === '' || $quantity === '') {
                throw new RuntimeException('Material code and quantity must be entered together.');
            }

            $normalizedQuantity = $this->calculator->normalizeNonNegative(
                str_replace(',', '.', $quantity),
                'Material quantity'
            );
            // A zero line is intentionally not released. The close action
            // detects a named zero line first and leaves the RN partial.
            if (bccomp($normalizedQuantity, '0', WorkOrderClosingCalculator::SCALE) <= 0) continue;

            // Match established 6400 material-consumption documents: use the
            // issuing raw-material warehouse's last price, which Pantheon
            // stores on tHE_Stock.anLastPrice and uses as the RN unit price.
            $rawMaterialWarehouse = trim((string) config('work_order_closing.raw_material_warehouse', 'Skladište sirovina'));
            $catalog = $this->connection->table('dbo.tHE_SetItem as i')
                ->leftJoin('dbo.tHE_Stock as s', function ($join) use ($rawMaterialWarehouse) {
                    $join->whereRaw("LTRIM(RTRIM(ISNULL(s.acIdent, ''))) = LTRIM(RTRIM(ISNULL(i.acIdent, ''))) ")
                        ->whereRaw("LTRIM(RTRIM(ISNULL(s.acWarehouse, ''))) = ?", [$rawMaterialWarehouse]);
                })
                ->whereRaw("LTRIM(RTRIM(ISNULL(i.acIdent, ''))) = ?", [$code])
                ->first([
                    'i.anQId', 'i.acIdent', 'i.acName', 'i.acUM',
                    's.anLastPrice as warehouse_last_price',
                ]);
            if ($catalog === null || (int) ($catalog->anQId ?? 0) < 1) {
                throw new RuntimeException('Pantheon material was not found: ' . $code);
            }
            $price = $this->calculator->normalizeNonNegative($catalog->warehouse_last_price ?? 0, 'Material price');
            $unit = strtoupper(substr(trim((string) ($catalog->acUM ?? 'KOM')), 0, 3));
            if ($unit === '') {
                $unit = 'KOM';
            }

            $totalQuantity = $this->materialTotalQuantity($normalizedQuantity, $producedQuantity);

            $prepared[] = [
                'item_qid' => (int) ($material['item_qid'] ?? 0),
                'requires_close_time_preparation' => (int) ($material['item_qid'] ?? 0) < 1,
                'position' => 0,
                'code' => trim((string) $catalog->acIdent),
                'name' => trim((string) ($catalog->acName ?? $catalog->acIdent)),
                'unit' => $unit,
                'quantity' => $totalQuantity,
                'price' => $price,
                'total' => $this->calculator->operation($totalQuantity, $price, '1')['totalCost'],
                'ident_qid' => (int) $catalog->anQId,
            ];
        }

        return $prepared;
    }

    /** A named material at zero is an unfinished requirement, not an error. */
    private function zeroQuantityNamedMaterials(array $submittedMaterials): array
    {
        $pending = [];
        foreach ($submittedMaterials as $material) {
            $name = trim((string) ($material['name'] ?? ''));
            $quantity = trim((string) ($material['quantity'] ?? ''));
            if ($name === '' || $quantity === '') continue;
            $normalized = $this->calculator->normalizeNonNegative(str_replace(',', '.', $quantity), 'Material quantity');
            if (bccomp($normalized, '0', WorkOrderClosingCalculator::SCALE) <= 0) {
                $pending[] = ['code' => strtoupper(trim((string) ($material['code'] ?? ''))), 'name' => $name];
            }
        }
        return $pending;
    }

    private function materialTotalQuantity(string $perPieceQuantity, string $producedQuantity): string
    {
        return $this->calculator->multiply($perPieceQuantity, $producedQuantity);
    }

    /**
     * Replenish only the material missing from WIP before the closing 6400.
     * This keeps 2005 -> 6400 as the normal flow even when an RN has a linked
     * 2005 that does not contain every material selected at closing time.
     */
    private function prepareCloseTimeMaterials(array $workOrder, array $materials, Carbon $now, int $userId, string $maker): ?array
    {
        $wip = trim((string) config('work_order_closing.work_in_progress_warehouse', config('work_order_closing.operation_warehouse', '')));
        if ($wip === '') {
            throw new RuntimeException('Konfiguracija međuskladišta nije postavljena.');
        }

        $items = $this->materialStock->shortages($this->connection, $wip, $materials);
        if ($items === []) {
            return null;
        }

        $existing = $this->materialPreparationDocument((string) $workOrder['acKey']);

        if ($existing === null) {
            return $this->materialPreparation->prepare($this->connection, $workOrder, $items, $now, $userId, $maker) + ['created' => true];
        }

        return $this->materialPreparation->append($this->connection, $workOrder, $items, $now, $userId) + ['created' => false];
    }

    private function materialPreparationDocument(string $workOrderKey): ?object
    {
        return $this->connection->table('dbo.tHE_Move as m')
            ->join('dbo.tHF_LinkMoveWOEx as l', 'l.acKey', '=', 'm.acKey')
            ->where('l.acLnkKey', $workOrderKey)
            ->where('m.acDocType', '2005')
            ->orderByDesc('m.acKey')
            ->first(['m.acKey', 'm.acKeyView']);
    }

    private function preparedMaterialCostTotal(array $materials): string
    {
        $total = '0';
        foreach ($materials as $material) {
            $total = $this->calculator->add($total, (string) ($material['total'] ?? '0'));
        }

        return $total;
    }

    private function resolveMaterialFlow(array $workOrder, array $submittedMaterials, string $producedQuantity): array
    {
        $createdAt = $this->workOrderCreatedAt($workOrder);
        $cutoff = Carbon::parse((string) config('work_order_closing.work_order_2005_flow_start_date', '2026-07-21 00:00:00'));
        $priority = $this->workOrderPriority($workOrder);
        // Backfilled rows are resolved independently and issued only by the
        // dedicated excess 6400. Do not let a closing form submit them again
        // through the regular WIP/raw-material flow.
        $excessMaterials = $this->excessStock->closeMaterials($this->connection, (string) $workOrder['acKey']);
        $excessItemQids = array_fill_keys(array_map(fn (array $item) => (int) $item['item_qid'], $excessMaterials), true);
        $submittedMaterials = array_values(array_filter($submittedMaterials, fn (array $item) => !isset($excessItemQids[(int) ($item['item_qid'] ?? 0)])));
        $submitted = $this->prepareMaterials($submittedMaterials, $producedQuantity);
        // A date change must not reissue raw stock for a WO that was already
        // prepared by 2005 under an earlier configuration.
        $uses2005Flow = $createdAt->gte($cutoff)
            || $this->materialPreparationDocument((string) $workOrder['acKey']) !== null;
        $legacyItemQids = !$uses2005Flow
            ? $this->legacyMaterialItemQids((string) $workOrder['acKey'])
            : [];
        $materials = array_values(array_filter($submitted, function (array $material) use ($legacyItemQids) {
            return !isset($legacyItemQids[(int) ($material['item_qid'] ?? 0)]);
        }));
        $hasLegacyRows = $legacyItemQids !== [];

        return [
            'materials' => $materials,
            // Keep flagged rows out of regular consumption even after retirement.
            'excess_materials' => $this->excessStock->isEnabled() ? $excessMaterials : [],
            'source_warehouse' => $uses2005Flow
                ? trim((string) config('work_order_closing.work_in_progress_warehouse', config('work_order_closing.operation_warehouse', '')))
                : trim((string) config('work_order_closing.raw_material_warehouse', 'SkladiĹˇte sirovina')),
            'name' => $uses2005Flow
                ? 'current_proizvodnja_u_toku_to_veleprodajno'
                : ($hasLegacyRows
                    ? 'legacy_6400_scan_and_skladiste_sirovina_to_veleprodajno'
                    : 'legacy_skladiste_sirovina_to_veleprodajno'),
            'created_at' => $createdAt,
            'cutoff' => $cutoff,
            'document_2005_id' => null,
            'uses_2005_flow' => $uses2005Flow,
            'priority' => $priority,
        ];
    }

    private function legacyMaterialItemQids(string $workOrderKey): array
    {
        $rows = $this->connection->table('dbo.tHF_WOExItem as wi')
            ->leftJoin('dbo.tHE_SetItem as si', 'si.acIdent', '=', 'wi.acIdent')
            ->join('dbo.tHF_LinkMoveItemWOExItem as li', 'li.anWOExItemQid', '=', 'wi.anQId')
            ->join('dbo.tHE_Move as m', 'm.acKey', '=', 'li.acKey')
            ->where('wi.acKey', $workOrderKey)
            ->where('m.acDocType', '6400')
            ->where(function ($query) {
                $query->whereNull('wi.acOperationType')
                    ->orWhereNotIn('wi.acOperationType', ['D', 'O']);
            })
            ->whereRaw("LTRIM(RTRIM(ISNULL(si.acSetOfItem, ''))) <> 'OPR'")
            ->pluck('wi.anQId');

        return array_fill_keys(array_map(fn ($qid) => (int) $qid, $rows->all()), true);
    }

    private function workOrderCreatedAt(array $workOrder): Carbon
    {
        foreach (['created_at', 'adDateIns', 'adTimeIns', 'adDate'] as $field) {
            $value = $workOrder[$field] ?? null;
            if (trim((string) $value) !== '') {
                return Carbon::parse((string) $value);
            }
        }

        throw new RuntimeException('Radni nalog nema datum kreiranja potreban za odabir toka materijala.');
    }

    private function workOrderPriority(array $workOrder): int
    {
        foreach (['anPriority', 'acPriority', 'priority'] as $field) {
            $value = trim((string) ($workOrder[$field] ?? ''));
            if (preg_match('/^\d+/', $value, $matches) === 1) {
                return (int) $matches[0];
            }
        }

        return 0;
    }


    private function existingClosingDocuments(string $workOrderKey): array
    {
        return $this->connection->table('dbo.tHE_Move as m')
            ->join('dbo.tHF_LinkMoveWOEx as l', 'l.acKey', '=', 'm.acKey')
            ->where('l.acLnkKey', $workOrderKey)
            ->whereIn('m.acDocType', ['6100', '6400', '6600', '7100'])
            ->orderByDesc('m.acKey')
            ->get(['m.acKey', 'm.acKeyView', 'm.acDocType', 'm.anValue', 'm.acInternalNote'])
            ->mapWithKeys(function ($row): array {
                $type = trim((string) $row->acDocType);
                $internalNote = strtoupper((string) $row->acInternalNote);
                $isExcess6400 = $type === '6400';
                if ($isExcess6400) {
                    $isExcess6400 = false;
                    foreach ($this->excessStock->documentMarkers() as $marker) {
                        if (str_contains($internalNote, strtoupper($marker))) {
                            $isExcess6400 = true;
                            break;
                        }
                    }
                }

                return [$isExcess6400 ? '6400_excess' : $type => (array) $row];
            })
            ->all();
    }

    private function alreadyClosedResult(array $workOrder, array $existing, bool $statusWasRestored = false): array
    {
        $operations = $existing['6600'];
        $receipt = $existing['6100'] ?? $existing['7100'];
        $operationNumber = $this->formatNumber((string) ($operations['acKeyView'] ?? $operations['acKey']));
        $receiptNumber = $this->formatNumber((string) ($receipt['acKeyView'] ?? $receipt['acKey']));
        $quantity = $this->calculator->normalizeNonNegative($workOrder['anPlanQty'] ?? 0, 'Planirana količina');
        $operationCost = $this->calculator->normalizeNonNegative($operations['anValue'] ?? 0, 'Trošak operacija');
        $receiptTotal = $this->calculator->normalizeNonNegative($receipt['anValue'] ?? 0, 'Vrijednost prijema');
        $materialCost = bccomp($receiptTotal, $operationCost, WorkOrderClosingCalculator::SCALE) >= 0
            ? bcsub($receiptTotal, $operationCost, WorkOrderClosingCalculator::SCALE)
            : '0.000000';
        $pricePerUnit = bccomp($quantity, '0', WorkOrderClosingCalculator::SCALE) > 0
            ? $this->calculator->divide($receiptTotal, $quantity)
            : '0.000000';

        return [
            'already_closed' => true,
            'status' => 'zaključen',
            'work_order_key' => $workOrder['acKey'],
            'work_order_number' => $this->formatNumber((string) ($workOrder['acKeyView'] ?? $workOrder['acKey'])),
            'message' => $statusWasRestored
                ? 'radni nalog je ponovo zaključen korištenjem postojećih dokumenata ' . $operationNumber . ' i ' . $receiptNumber
                : 'već postoje dokumenti ' . $operationNumber . ' i ' . $receiptNumber,
            'documents' => [
                ['document_key' => $operations['acKey'], 'document_number' => $operationNumber, 'document_type' => '6600', 'work_order_code' => $workOrder['acKeyView'] ?? $workOrder['acKey'], 'quantity' => $quantity, 'operation_cost' => $operationCost],
                ['document_key' => $receipt['acKey'], 'document_number' => $receiptNumber, 'document_type' => $receipt['acDocType'] ?? '6100', 'work_order_code' => $workOrder['acKeyView'] ?? $workOrder['acKey'], 'item_code' => $workOrder['acIdent'] ?? '', 'quantity' => $quantity, 'price_per_unit' => $pricePerUnit, 'total_price' => $receiptTotal, 'operation_cost' => $operationCost, 'material_cost' => $materialCost],
            ],
        ];
    }

    private function alreadyClosedPreviewResult(array $workOrder, array $existing, bool $statusWasRestored = false): array
    {
        $operations = $existing['6600'];
        $operationNumber = $this->formatNumber((string) ($operations['acKeyView'] ?? $operations['acKey']));
        $quantity = $this->calculator->normalizeNonNegative($workOrder['anPlanQty'] ?? 0, 'Planirana količina');
        $operationCost = $this->calculator->normalizeNonNegative($operations['anValue'] ?? 0, 'Trošak operacija');
        // A retry must show both the good-goods and scrap receipts, with
        // their actual quantities, rather than hiding 7100 behind 6100.
        $receiptDocuments = [];
        foreach (['6100', '7100'] as $type) {
            if (!isset($existing[$type])) continue;
            $document = $existing[$type];
            $documentQuantity = $this->calculator->normalizeNonNegative(
                $this->connection->table('dbo.tHE_MoveItem')->where('acKey', $document['acKey'])->sum('anQty'),
                'Količina postojećeg prijema'
            );
            $documentValue = $this->calculator->normalizeNonNegative($document['anValue'] ?? 0, 'Vrijednost prijema');
            $receiptDocuments[] = [
                'document_key' => $document['acKey'],
                'document_number' => $this->formatNumber((string) ($document['acKeyView'] ?? $document['acKey'])),
                'document_type' => $type, 'work_order_code' => $workOrder['acKeyView'] ?? $workOrder['acKey'],
                'item_code' => $workOrder['acIdent'] ?? '', 'quantity' => $documentQuantity,
                'price_per_unit' => bccomp($documentQuantity, '0', WorkOrderClosingCalculator::SCALE) > 0
                    ? $this->calculator->divide($documentValue, $documentQuantity) : '0.000000',
                'total_price' => $documentValue,
            ];
        }
        $documentNumbers = implode(' i ', [$operationNumber, ...array_column($receiptDocuments, 'document_number')]);

        return [
            'already_closed' => true,
            'status' => 'zaključen',
            'work_order_key' => $workOrder['acKey'],
            'work_order_number' => $this->formatNumber((string) ($workOrder['acKeyView'] ?? $workOrder['acKey'])),
            'message' => $statusWasRestored
                ? 'radni nalog je ponovo zaključen korištenjem postojećih dokumenata ' . $documentNumbers
                : 'već postoje dokumenti ' . $documentNumbers,
            'documents' => [
                ['document_key' => $operations['acKey'], 'document_number' => $operationNumber, 'document_type' => '6600', 'work_order_code' => $workOrder['acKeyView'] ?? $workOrder['acKey'], 'quantity' => $quantity, 'operation_cost' => $operationCost],
                ...$receiptDocuments,
            ],
        ];
    }

    private function markClosed(array $workOrder, string $quantity, Carbon $now, int $userId, ?string $scrapQuantity = null): void
    {
        $updated = $this->connection->table('dbo.tHF_WOEx')
            ->where('acKey', $workOrder['acKey'])
            ->update([
                'acStatus' => 'I',
                'acStatusMF' => 'Z',
                'anProducedQty' => $quantity,
                'acReceiveFinished' => 'Y',
                'adWOFinishDate' => $now,
                'adTimeChg' => $now,
                'anUserChg' => $userId,
            ] + ($scrapQuantity !== null ? ['anScrapQty' => $scrapQuantity] : []));

        if ($updated < 1) {
            throw new RuntimeException('Status radnog naloga nije ažuriran.');
        }
    }

    /**
     * Synchronize the fields used by Pantheon's Realizacija vs. Plan display.
     * Linked 6400/6600 lines are measured against their planned WO item
     * quantity. If Pantheon has no BOM baseline, a closed WO with final
     * documents is treated as fully completed.
     */
    private function syncClosedWorkOrderCompletion(array $workOrder, Carbon $now, int $userId): void
    {
        $workOrderKey = (string) $workOrder['acKey'];
        $materialDoneByItem = $this->connection->table('dbo.tHF_LinkMoveItemWOExItem as li')
            ->join('dbo.tHE_MoveItem as mi', function ($join) {
                $join->on('mi.acKey', '=', 'li.acKey')
                    ->on('mi.anNo', '=', 'li.anNo');
            })
            ->join('dbo.tHE_Move as m', 'm.acKey', '=', 'mi.acKey')
            ->join('dbo.tHF_LinkMoveWOEx as l', 'l.acKey', '=', 'm.acKey')
            ->where('l.acLnkKey', $workOrderKey)
            ->where('m.acDocType', '6400')
            ->groupBy('li.anWOExItemQid')
            ->selectRaw('li.anWOExItemQid, SUM(mi.anQty) as material_quantity')
            ->pluck('material_quantity', 'li.anWOExItemQid')
            ->all();

        $items = $this->connection->table('dbo.tHF_WOExItem as wi')
            ->leftJoin('dbo.tHE_SetItem as si', 'si.acIdent', '=', 'wi.acIdent')
            ->where('wi.acKey', $workOrderKey)
            ->orderBy('wi.anNo')
            ->get(['wi.anQId', 'wi.anNo', 'wi.acOperationType', 'wi.anPlanQty', 'si.acSetOfItem']);

        foreach ($items as $item) {
            $itemQid = (int) $item->anQId;
            $isOperation = in_array(strtoupper(trim((string) $item->acOperationType)), ['D', 'O'], true)
                || strtoupper(trim((string) $item->acSetOfItem)) === 'OPR';

            if ($isOperation) {
                if ($this->isScanCheckpointOperation((string) ($item->acIdent ?? ''))) {
                    // Its completion is owned by the Bravarija/Kontrola scan,
                    // rather than calculated from closing-time labour.
                    continue;
                }
                $this->closingWorkOrderItems->ensureOperationResourceRow(
                    $this->connection,
                    $itemQid,
                    $workOrderKey,
                    (int) $item->anNo,
                    $now,
                    $userId
                );
                $resource = $this->connection->table('dbo.tHF_WOExItemResources')
                    ->where('anWOExItemQId', $itemQid)
                    ->first(['anQty', 'anPlanQty']);
                $percent = $this->completionPercent($resource->anQty ?? 0, $resource->anPlanQty ?? 0, true);

                $this->connection->table('dbo.tHF_WOExItemResources')
                    ->where('anWOExItemQId', $itemQid)
                    ->update([
                        'anExecutionPerc' => $percent,
                        'acIssueFinished' => $percent >= 100 ? 'Y' : 'N',
                        'adTimeChg' => $now,
                        'anUserChg' => $userId,
                    ]);
                $this->connection->table('dbo.tHF_WOExItem')
                    ->where('anQId', $itemQid)
                    ->update([
                        'acIssueFinished' => $percent >= 100 ? 'Y' : 'N',
                        'adTimeChg' => $now,
                        'anUserChg' => $userId,
                    ]);

                continue;
            }

            $actual = $materialDoneByItem[$itemQid] ?? 0;
            $percent = $this->completionPercent($actual, $item->anPlanQty ?? 0, true);
            $this->connection->table('dbo.tHF_WOExItem')
                ->where('anQId', $itemQid)
                ->update([
                    'anQty' => $actual,
                    'anQty1' => $actual,
                    'anIssuePerc' => $percent,
                    'acIssueFinished' => $percent >= 100 ? 'Y' : 'N',
                    'adTimeChg' => $now,
                    'anUserChg' => $userId,
                ]);
        }
    }

    private function completionPercent(mixed $actual, mixed $planned, bool $closedWithDocuments): float
    {
        $actual = is_numeric((string) $actual) ? max(0.0, (float) $actual) : 0.0;
        $planned = is_numeric((string) $planned) ? max(0.0, (float) $planned) : 0.0;

        if ($planned <= 0) {
            return $closedWithDocuments ? 100.0 : 0.0;
        }

        return min(100.0, ($actual / $planned) * 100);
    }

    private function markPartiallyClosed(array $workOrder, Carbon $now, int $userId): void
    {
        $updated = $this->connection->table('dbo.tHF_WOEx')
            ->where('acKey', $workOrder['acKey'])
            ->update([
                // Confirmed from Pantheon records: partial = N/R, full = I/Z.
                'acStatus' => 'N',
                'acStatusMF' => 'R',
                'adTimeChg' => $now,
                'anUserChg' => $userId,
            ]);

        if ($updated < 1) {
            throw new RuntimeException('Status radnog naloga nije ažuriran.');
        }
    }

    private function resolveMaker(string $userName, string $fullName = ''): string
    {
        $loginName = trim($userName);
        $fullName = trim($fullName);
        $candidates = [];

        foreach ((array) config('work_order_closing.pantheon_maker_map', []) as $login => $pantheonSubject) {
            if (mb_strtolower(trim((string) $login)) === mb_strtolower($loginName)) {
                $candidates[] = trim((string) $pantheonSubject);
                break;
            }
        }

        // If no explicit username mapping applies, use the application's full
        // name (ime i prezime). Only an exact active Pantheon subject is
        // accepted; this deliberately avoids ambiguous partial-name matches.
        $candidates[] = $fullName;
        $candidates[] = $loginName;

        foreach (array_unique(array_filter($candidates, static fn (string $candidate): bool => $candidate !== '')) as $maker) {
            if ($this->connection->table('dbo.tHE_SetSubj')
                ->whereRaw("LTRIM(RTRIM(ISNULL(acSubject, ''))) = ?", [$maker])
                ->where('acActive', 'T')
                ->exists()) {
                return $maker;
            }
        }

        throw new RuntimeException('Pantheon odgovorna osoba nije pronađena: ' . ($fullName !== '' ? $fullName : ($loginName !== '' ? $loginName : '[prazno]')));
    }

    private function workOrderDepartment(array $workOrder): string
    {
        return trim((string) ($workOrder['acDept'] ?? ''));
    }

    private function formatNumber(string $value): string
    {
        $digits = preg_replace('/\D+/', '', trim($value));
        return is_string($digits) && strlen($digits) >= 12
            ? substr($digits, 0, 2) . '-' . substr($digits, 2, 4) . '-' . substr($digits, -6)
            : trim($value);
    }
}
