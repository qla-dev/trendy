<?php

namespace App\Services\OrderAi\Support;

use App\Models\OrderAiScan;
use App\Support\Utf8Sanitizer;
use App\Support\AiScanLog as Log;
use Illuminate\Support\Str;

class OrderAiDigitalPdfRulesParser
{
    private const TRENDY_DE_PARTY_NAME = 'Trendy Germany GmbH';
    private const TRENDY_DE_VAT_CODE = 'I0';
    private const LOCAL_PROVIDER = 'digital_pdf_rules';
    private const LOCAL_MODEL = 'local-digital-pdf-rules-v1';

    public function parse(OrderAiScan $scan, array $preparedDocument): ?array
    {
        if (trim((string) ($preparedDocument['pdf_type'] ?? '')) !== 'digital') {
            return null;
        }

        $profileKey = trim((string) ($scan->document_profile ?? ''));
        $startedAt = microtime(true);

        return match ($profileKey) {
            'grob' => $this->parseGrob($scan, $preparedDocument, $startedAt),
            'trendy_de' => $this->parseTrendyDe($scan, $preparedDocument, $startedAt),
            'kostwein' => $this->parseKostwein($scan, $preparedDocument, $startedAt),
            default => null,
        };
    }

    private function parseGrob(OrderAiScan $scan, array $preparedDocument, float $startedAt): ?array
    {
        $searchableText = $this->resolvePreparedSearchableText($preparedDocument);
        $processedPages = $this->extractPreparedPages($preparedDocument);
        $parsedItems = $processedPages !== []
            ? $this->parseGrobItemsFromPages($processedPages)
            : $this->parseGrobItemsFromText($searchableText);

        if ($parsedItems === []) {
            Log::warning('Order AI GROB digital PDF rules parser found no items.', [
                'scan_id' => $scan->id,
                'source_file_name' => (string) ($scan->source_file_name ?? ''),
                'source' => (string) data_get($preparedDocument, 'digital_extraction.source', ''),
                'line_count' => count($this->flattenPreparedLines($preparedDocument)),
                'text_character_count' => (int) data_get($preparedDocument, 'digital_extraction.text_character_count', mb_strlen($searchableText)),
                'diagnostics' => $this->buildGrobParserDiagnostics($preparedDocument, $searchableText),
                'hint' => 'The GROB parser could not find a recognizable position/code/quantity row before the stop marker.',
            ]);

            return null;
        }

        $supplierName = $this->extractFieldValue($searchableText, [
            '/\b(GROB-WERKE\s+GmbH\s*&\s*Co\.\s*KG)\b/iu',
            '/\b(GROB-WERKE)\b/iu',
        ]);
        $customerName = $this->resolveGrobCustomerName($searchableText);
        $documentNumber = $this->extractFieldValue($searchableText, [
            '/\bBestell-Nr\.?\s*:?\s*([A-Z0-9\-\/\.]+)/iu',
            '/\bBestellung\s*:?\s*([A-Z0-9\-\/\.]+)/iu',
        ]);
        $externalDocumentDate = $this->extractGrobExternalDocumentDate($searchableText);
        $requesterCode = $this->extractGrobRequesterCode($searchableText);
        $currency = $this->extractCurrency($searchableText);
        $pageCount = max(
            0,
            (int) ($preparedDocument['effective_page_count'] ?? 0),
            (int) ($preparedDocument['source_page_count'] ?? 0)
        );
        $lineTotalSum = round(array_reduce($parsedItems, function (float $carry, array $item): float {
            return $carry + max(0, (float) ($item['line_total'] ?? 0));
        }, 0.0), 4);
        $netTotal = $this->extractLastGermanAmountAfterLabels($searchableText, ['Nettowert', 'Gesamtbetrag']);
        $grossTotal = $this->extractLastGermanAmountAfterLabels($searchableText, ['Gesamtbetrag', 'Bruttobetrag']);

        if ($netTotal <= 0) {
            $netTotal = $lineTotalSum;
        }

        if ($grossTotal <= 0) {
            $grossTotal = $netTotal;
        }

        $warnings = [];

        if ($customerName === '') {
            $warnings[] = 'Kupac nije eksplicitno pronadjen u GROB dokumentu; primijenjen je profilni fallback.';
        }

        $payload = [
            'order' => [
                'customer_name' => $customerName,
                'supplier_name' => $supplierName,
                'requester_code' => $requesterCode,
                'page_count' => $pageCount,
                'receiver_name' => $customerName,
                'contact_name' => '',
                'external_document_number' => $documentNumber,
                'external_document_date' => $externalDocumentDate,
                'document_type' => (string) config('ai-order-scan.default_doc_type', '0110'),
                'currency' => $currency !== '' ? $currency : 'EUR',
                'delivery_deadline' => '',
                'note' => '',
                'way_of_sale' => (string) config('ai-order-scan.default_way_of_sale', 'D'),
                'confidence' => $this->resolveGrobConfidence($parsedItems, $documentNumber, $supplierName),
                'warnings' => $warnings,
            ],
            'items' => array_values(array_map(function (array $item): array {
                return [
                    'line_number' => (int) ($item['line_number'] ?? 0),
                    'product_code' => $this->normalizeScannedProductCode((string) ($item['product_code'] ?? '')),
                    'product_name' => $this->normalizeScannedProductName((string) ($item['product_name'] ?? '')),
                    'drawing_reference' => trim((string) ($item['drawing_reference'] ?? '')),
                    'material_hint' => trim((string) ($item['material_hint'] ?? '')),
                    'quantity' => (float) ($item['quantity'] ?? 0),
                    'unit' => $this->normalizeScannedUnit((string) ($item['unit'] ?? '')),
                    'delivery_deadline' => trim((string) ($item['delivery_deadline'] ?? '')),
                    'unit_price' => (float) ($item['unit_price'] ?? 0),
                    'line_total' => (float) ($item['line_total'] ?? 0),
                    'vat_rate' => 0.0,
                    'vat_code' => (string) config('ai-order-scan.default_vat_code', 'P1'),
                    'discount_percent' => 0.0,
                    'priority' => '',
                    'note' => '',
                ];
            }, $parsedItems)),
            'summary' => [
                'subtotal' => $netTotal,
                'vat_total' => max(0, round($grossTotal - $netTotal, 4)),
                'grand_total' => $grossTotal,
            ],
        ];

        return $this->buildResult($scan, $preparedDocument, $payload, 'grob_rules_v1', $startedAt, [
            'profile' => 'grob',
            'matched_item_count' => count($parsedItems),
            'line_total_sum' => $lineTotalSum,
        ]);
    }

    private function parseKostwein(OrderAiScan $scan, array $preparedDocument, float $startedAt): ?array
    {
        $text = $this->resolvePreparedSearchableText($preparedDocument);
        $amount = $this->compactGermanAmountPattern();
        $date = '\d{1,2}\.\d{1,2}\.\d{2,4}';

        if (
            preg_match('/^\h*(KOSTWEIN\h+Proizvodnja\h+Strojeva\h+d\.o\.o\b\.?)/imu', $text, $supplier) !== 1
            || preg_match('/\bBestellung\h+Nr\.?\h*:\h*(\d+)\h+vom\h+(' . $date . ')/iu', $text, $order) !== 1
            || preg_match('/\bWert\h*\[\h*EUR\h*\]/iu', $text) !== 1
            || preg_match('/^\h*Summe\h*:\h*(' . $amount . ')/imu', $text, $total) !== 1
        ) {
            return null;
        }

        $lines = $this->flattenPreparedLines($preparedDocument);
        $rowPattern = '/^(?<position>\d+)\h+(?<code>[A-Z\d][A-Z\d.\/-]*(?:\h+[A-Z\d][A-Z\d.\/-]*)*?)'
            . '\h+[A-Z\d]{1,4}\h+(?<quantity>' . $amount . ')\h+(?<unit>[A-Z]{1,5})\h+(?<date>' . $date . ')'
            . '\h+(?<price>' . $amount . ')\h+(?<discount>' . $this->germanAmountPattern(true) . ')\h*%'
            . '\h+(?<total>' . $amount . ')$/iu';
        $items = [];

        foreach ($lines as $index => $line) {
            if (preg_match($rowPattern, $line, $row) !== 1) {
                continue;
            }

            // The description is followed by the separate customs-code column on some rows.
            $description = '';
            if (preg_match('/^Preis\/EH\h*=/iu', $lines[$index + 2] ?? '') === 1) {
                $description = $lines[$index + 1];
                $description = preg_replace('/\h+\d{8}$/u', '', $description) ?? $description;
            }

            $items[] = [
                'line_number' => (int) $row['position'],
                'product_code' => $this->normalizeScannedProductCode($row['code']),
                'product_name' => $this->normalizeScannedProductName($description),
                'quantity' => $this->parseGermanNumber($row['quantity']),
                'unit' => $this->normalizeScannedUnit($row['unit']),
                'delivery_deadline' => $this->expandKostweinDate($row['date']),
                'unit_price' => $this->parseGermanNumber($row['price']),
                'discount_percent' => $this->parseGermanNumber($row['discount']),
                'line_total' => $this->parseGermanNumber($row['total']),
                'vat_rate' => 0.0,
                'vat_code' => (string) config('ai-order-scan.default_vat_code', 'P1'),
            ];
        }

        $expectedTotal = $this->parseGermanNumber($total[1]);
        $lineTotalSum = round(array_sum(array_column($items, 'line_total')), 4);

        return $this->buildResult($scan, $preparedDocument, [
            'order' => [
                'customer_name' => $this->extractFieldValue($text, ['/^(Trendy\h+d\.o\.o\.?)(?=\h|$)/imu']),
                'supplier_name' => $supplier[1],
                'document_type' => (string) config('ai-order-scan.default_doc_type', '0110'),
                'external_document_number' => $order[1],
                'external_document_date' => $this->expandKostweinDate($order[2]),
                'currency' => 'EUR',
                'page_count' => (int) ($preparedDocument['source_page_count'] ?? 0),
            ],
            'items' => $items,
            'summary' => ['subtotal' => $expectedTotal, 'vat_total' => 0.0, 'grand_total' => $expectedTotal],
        ], 'kostwein_rules_v1', $startedAt, [
            'matched_item_count' => count($items),
            'expected_total' => $expectedTotal,
            'line_total_sum' => $lineTotalSum,
        ]);
    }

    private function expandKostweinDate(string $date): string
    {
        return preg_replace('/\.(\d{2})$/', '.20$1', $date) ?? $date;
    }

    private function parseTrendyDe(OrderAiScan $scan, array $preparedDocument, float $startedAt): ?array
    {
        $searchableText = $this->resolvePreparedSearchableText($preparedDocument);
        $lines = $this->flattenPreparedLines($preparedDocument);
        $tableRowLines = $this->flattenPreparedTableRowLines($preparedDocument);
        $searchableLines = $this->splitVisibleTextLines($searchableText);
        $noteSourceLines = array_merge(
            $lines,
            $tableRowLines,
            $searchableLines
        );
        $this->logTrendyDeExtractedTextTableSnapshot($preparedDocument, $lines, $tableRowLines);
        $expectedTotal = $this->extractTrendyDeTotal($preparedDocument, $searchableText);
        [$items, $itemSource, $itemSourceCandidates] = $this->parseTrendyDeItemsFromBestSource([
            'prepared_lines' => $lines,
            'table_rows' => $tableRowLines,
            'searchable_text' => $searchableLines,
        ], $noteSourceLines, $expectedTotal, $this->parseTrendyDePositionedItems($preparedDocument));

        $sourceNotes = $this->recoverTrendyDePositionNotes($preparedDocument, $items);
        foreach ($items as $index => $item) {
            $lineNumber = (int) ($item['line_number'] ?? 0);
            if ($lineNumber > 0 && trim((string) ($item['note'] ?? '')) === '' && trim((string) ($sourceNotes[$lineNumber] ?? '')) !== '') {
                $items[$index]['note'] = $sourceNotes[$lineNumber];
            }
        }

        if ($items === []) {
            Log::warning('Order AI Trendy DE digital PDF rules parser found no items.', [
                'scan_id' => $scan->id,
                'source_file_name' => (string) ($scan->source_file_name ?? ''),
                'source' => (string) data_get($preparedDocument, 'digital_extraction.source', ''),
                'line_count' => count($lines),
                'text_character_count' => (int) data_get($preparedDocument, 'digital_extraction.text_character_count', mb_strlen($searchableText)),
                'diagnostics' => $this->buildTrendyDeParserDiagnostics($lines),
                'hint' => 'The Trendy DE parser did not find a complete item table row with product code, description, quantity/unit, and line total.',
            ]);

            return null;
        }

        $header = $this->extractTrendyDeHeader($preparedDocument, $searchableText);
        $documentNumber = $header['document_number'] !== ''
            ? $header['document_number']
            : $this->extractTrendyDeDocumentNumber(
                $searchableText,
                (string) ($scan->source_file_name ?? '')
            );
        $supplierName = $this->resolveTrendyDeSupplierName($searchableText);
        $deliveryDeadline = $header['delivery_deadline'];
        $contactName = $header['contact_name'];
        $receiverName = $header['receiver_name'];
        $currency = $this->extractCurrency($searchableText);
        $pageCount = max(
            0,
            (int) ($preparedDocument['effective_page_count'] ?? 0),
            (int) ($preparedDocument['source_page_count'] ?? 0)
        );
        $lineTotalSum = round(array_reduce($items, function (float $carry, array $item): float {
            return $carry + max(0, (float) ($item['line_total'] ?? 0));
        }, 0.0), 4);
        $netTotal = $expectedTotal;

        if ($netTotal <= 0) {
            $netTotal = $this->extractLastGermanAmountAfterLabels($searchableText, ['Nettowert', 'Gesamtbetrag', 'Betrag']);
        }

        if ($netTotal <= 0 || ($lineTotalSum > 0 && $netTotal < $lineTotalSum)) {
            $netTotal = $lineTotalSum;
        }

        $noteParts = [];

        foreach ([$header['supplier_note']] as $notePart) {
            if ($notePart === '') {
                continue;
            }

            $noteParts[$notePart] = $notePart;
        }

        $payload = [
            'order' => [
                'customer_name' => self::TRENDY_DE_PARTY_NAME,
                'supplier_name' => $supplierName,
                'page_count' => $pageCount,
                'receiver_name' => $receiverName !== '' ? $receiverName : self::TRENDY_DE_PARTY_NAME,
                'contact_name' => $contactName,
                'external_document_number' => $documentNumber,
                'external_document_date' => (string) ($header['document_date'] ?? ''),
                'document_type' => (string) config('ai-order-scan.default_doc_type', '0110'),
                'currency' => $currency !== '' ? $currency : 'EUR',
                'delivery_deadline' => $deliveryDeadline,
                'note' => implode(' | ', array_values($noteParts)),
                'way_of_sale' => (string) config('ai-order-scan.default_way_of_sale', 'D'),
                'confidence' => $this->resolveTrendyDeConfidence($items, $documentNumber, $receiverName),
                'warnings' => [],
            ],
            'items' => array_values(array_map(function (array $item) use ($deliveryDeadline): array {
                $itemDeadline = trim((string) ($item['delivery_deadline'] ?? ''));
                $item['_delivery_deadline_explicit'] = $itemDeadline !== '';
                $item['delivery_deadline'] = $itemDeadline !== '' ? $itemDeadline : $deliveryDeadline;

                return $item;
            }, $items)),
            'summary' => [
                'subtotal' => $netTotal,
                'vat_total' => 0.0,
                'grand_total' => $netTotal,
            ],
        ];

        return $this->buildResult($scan, $preparedDocument, $payload, 'trendy_de_rules_v1', $startedAt, [
            'profile' => 'trendy_de',
            'matched_item_count' => count($items),
            'line_total_sum' => $lineTotalSum,
            'expected_total' => $expectedTotal > 0 ? $expectedTotal : $netTotal,
            'item_source' => $itemSource,
            'item_source_candidates' => $itemSourceCandidates,
        ]);
    }

    private function buildResult(
        OrderAiScan $scan,
        array $preparedDocument,
        array $payload,
        string $parserName,
        float $startedAt,
        array $rawMeta = []
    ): ?array {
        $items = is_array($payload['items'] ?? null) ? $payload['items'] : [];

        if ($items === []) {
            return null;
        }

        $parseDurationMs = (int) round((microtime(true) - $startedAt) * 1000);
        $payload['order']['warnings'] = array_values(array_unique(array_filter(array_map(function ($warning) {
            return Utf8Sanitizer::clean(trim((string) $warning));
        }, is_array($payload['order']['warnings'] ?? null) ? $payload['order']['warnings'] : []))));

        return [
            'provider' => self::LOCAL_PROVIDER,
            'model' => self::LOCAL_MODEL,
            'credits_spent' => 0.0,
            'raw_response' => Utf8Sanitizer::cleanRecursive(array_merge([
                'strategy' => 'digital_pdf_rules',
                'parser' => $parserName,
                'profile' => trim((string) ($scan->document_profile ?? '')),
                'provider_input_mode' => trim((string) ($preparedDocument['provider_input_mode'] ?? '')),
                'pdf_type' => trim((string) ($preparedDocument['pdf_type'] ?? '')),
            ], $rawMeta)),
            'normalized_payload' => Utf8Sanitizer::cleanRecursive($payload),
            'prepared_document' => $preparedDocument,
            'extraction_duration_ms' => max(
                0,
                (int) ($preparedDocument['extraction_duration_ms'] ?? 0) + $parseDurationMs
            ),
            'ai_duration_ms' => 0,
            'supports_live_transfer' => true,
        ];
    }

    private function parseTrendyDeItems(array $lines, array $noteSourceLines = []): array
    {
        $lines = $this->expandTrendyDeEmbeddedItemLines($lines);
        // Notes belong to the item whose row precedes them and end at the
        // next item row. Read that sequence from one source at a time instead
        // of merging sources, which duplicates note lines and loses text that
        // is not on a hard-coded material/finishing list.
        $items = [];
        $openItem = null;
        $queuedItem = null;
        $tableStarted = false;

        foreach ($lines as $lineIndex => $line) {
            $line = trim($line);
            $keywordLine = $this->normalizeKeywordText($line);

            if (!$tableStarted) {
                if ($this->isTrendyDeTableHeaderLine($keywordLine)) {
                    $tableStarted = true;
                }

                continue;
            }

            if (
                $line === ''
                || $this->isTrendyDeNoiseLine($keywordLine)
                || $this->isTrendyDeTableHeaderLine($keywordLine)
            ) {
                continue;
            }

            $leadingPositionNote = $this->parseTrendyDeLeadingPositionNoteLine($line);

            if ($leadingPositionNote !== null) {
                if (is_array($openItem)) {
                    $noteLineNumber = (int) ($leadingPositionNote['line_number'] ?? 0);
                    $openLineNumber = (int) ($openItem['line_number'] ?? 0);

                    if ($openLineNumber <= 0 || $openLineNumber === $noteLineNumber) {
                        if ($openLineNumber <= 0 && $noteLineNumber > 0) {
                            $openItem['line_number'] = $noteLineNumber;
                        }

                        $this->appendTrendyDeParsedItemNote(
                            $openItem,
                            (string) ($leadingPositionNote['note'] ?? '')
                        );
                    }
                }

                continue;
            }

            if ($this->isTrendyDeSummaryLine($keywordLine)) {
                if ($this->hasRemainingTrendyDeItemCandidate($lines, $lineIndex + 1)) {
                    continue;
                }

                break;
            }

            if (is_array($openItem)
                && (int) ($openItem['line_number'] ?? 0) > 0
                && preg_match('/^' . preg_quote((string) $openItem['line_number'], '/') . '\s+(\d{6,})$/u', $line, $continuationMatches) === 1) {
                $this->appendTrendyDeParsedItemNote($openItem, (string) $continuationMatches[1]);
                continue;
            }

            if (is_array($openItem)
                && (int) ($openItem['line_number'] ?? 0) <= 0
                && $this->isTrendyDeItemReady($openItem)
                && preg_match('/^(\d{1,3})\s+(\d{6,})$/u', $line, $continuationMatches) === 1
                && (int) $continuationMatches[1] === count($items) + 1) {
                $openItem['line_number'] = (int) $continuationMatches[1];
                $this->appendTrendyDeParsedItemNote($openItem, (string) $continuationMatches[2]);
                continue;
            }

            $codeAmountItem = $this->parseTrendyDeCodeAmountRow($line);

            if ($codeAmountItem !== null) {
                if ($this->isTrendyDeItemReady($openItem)) {
                    $items[] = $this->finalizeTrendyDeItem($openItem);
                }

                $openItem = $codeAmountItem;
                $queuedItem = null;

                continue;
            }

            if ($queuedItem !== null && $this->isTrendyDeItemReady($openItem)) {
                $items[] = $this->finalizeTrendyDeItem($openItem);
                $openItem = $queuedItem;
                $queuedItem = null;
            }

            [$contentPart, $detectedNextItem, $startsNewItem] = $this->splitTrendyDeLineIntoContentAndNextItem($line);

            if (
                $detectedNextItem !== null
                && $this->isTrendyDeDetachedAmountItem($openItem)
            ) {
                $openItem['line_number'] = (int) ($detectedNextItem['line_number'] ?? 0);
                $detectedProductCode = trim((string) ($detectedNextItem['product_code'] ?? ''));

                if (trim((string) ($openItem['product_code'] ?? '')) === '') {
                    $openItem['product_code'] = $detectedProductCode;
                } elseif ($detectedProductCode !== '') {
                    // The Artikel Nr. column already supplied the code, so this
                    // token is the drawing number from the Beschreibung column.
                    $openItem['drawing_reference'] = $detectedProductCode;
                }

                foreach ((array) ($detectedNextItem['description_lines'] ?? []) as $descriptionLine) {
                    $this->appendTrendyDeDescriptionText($openItem, (string) $descriptionLine);
                }

                if ($contentPart !== '') {
                    $this->applyTrendyDeLineToItem($openItem, $contentPart);
                }

                // The row has been claimed; a later position line must be able
                // to start a genuinely new item.
                $openItem['detached_amount_row'] = false;
                $detectedNextItem = null;
                $contentPart = '';
                $startsNewItem = false;
            }

            if ($startsNewItem && $detectedNextItem !== null && $this->isTrendyDeItemReady($openItem)) {
                $items[] = $this->finalizeTrendyDeItem($openItem);
                $openItem = null;
            }

            if ($openItem === null && $detectedNextItem !== null) {
                $openItem = $detectedNextItem;
                $detectedNextItem = null;
            }

            if ($openItem === null && $queuedItem !== null) {
                $openItem = $queuedItem;
                $queuedItem = null;
            }

            if ($contentPart !== '' && $openItem !== null) {
                $this->applyTrendyDeLineToItem($openItem, $contentPart);
            }

            if ($detectedNextItem !== null) {
                if ($openItem === null) {
                    $openItem = $detectedNextItem;
                } else {
                    $queuedItem = $detectedNextItem;
                }
            }
        }

        if ($queuedItem !== null && $this->isTrendyDeItemReady($openItem)) {
            $items[] = $this->finalizeTrendyDeItem($openItem);
            $openItem = $queuedItem;
            $queuedItem = null;
        }

        if (is_array($openItem)) {
            $items[] = $this->finalizeTrendyDeItem($openItem);
        }

        if (is_array($queuedItem)) {
            $items[] = $this->finalizeTrendyDeItem($queuedItem);
        }

        $items = array_values(array_filter($items, function ($item) {
            return is_array($item)
                && trim((string) ($item['product_code'] ?? '')) !== '';
        }));

        $items = $this->normalizeTrendyDeParsedLineNumbers($items);

        $positionNoteMap = $this->extractTrendyDePositionNoteMap($lines, $items);
        if ($noteSourceLines !== []) {
            $fallbackPositionNoteMap = $this->extractTrendyDePositionNoteMap($noteSourceLines, $items);

            foreach ($fallbackPositionNoteMap as $lineNumber => $note) {
                if (!array_key_exists($lineNumber, $positionNoteMap)
                    || $this->isMoreCompleteTrendyDeNote($note, $positionNoteMap[$lineNumber])) {
                    $positionNoteMap[$lineNumber] = $note;
                }
            }
        }

        return $this->applyTrendyDePositionNoteMap($items, $positionNoteMap);
    }

    private function parseTrendyDeItemsFromBestSource(
        array $sourceLinesByName,
        array $noteSourceLines,
        float $expectedTotal,
        array $positionedItems = []
    ): array {
        $bestItems = [];
        $bestSource = '';
        $bestScore = [
            'item_count' => -1,
            'total_delta' => PHP_FLOAT_MAX,
            'line_total_sum' => 0.0,
        ];
        $candidates = [];
        $seenFingerprints = [];

        foreach ($sourceLinesByName as $sourceName => $sourceLines) {
            $sourceLines = array_values(array_filter(array_map(function ($line) {
                return trim((string) (preg_replace('/\s+/u', ' ', (string) $line) ?? $line));
            }, is_array($sourceLines) ? $sourceLines : [])));

            if ($sourceLines === []) {
                continue;
            }

            $fingerprint = sha1(implode("\n", $sourceLines));

            if (isset($seenFingerprints[$fingerprint])) {
                continue;
            }

            $seenFingerprints[$fingerprint] = true;
            $items = $this->parseTrendyDeItems($sourceLines, $noteSourceLines);
            $lineTotalSum = round(array_reduce($items, function (float $carry, array $item): float {
                return $carry + max(0, (float) ($item['line_total'] ?? 0));
            }, 0.0), 4);
            $totalDelta = $expectedTotal > 0
                ? abs($lineTotalSum - $expectedTotal)
                : PHP_FLOAT_MAX;
            $score = [
                'item_count' => count($items),
                'distinct_position_count' => count(array_unique(array_filter(array_column($items, 'line_number')))),
                'total_delta' => $totalDelta,
                'line_total_sum' => $lineTotalSum,
            ];

            $candidates[] = [
                'source' => (string) $sourceName,
                'line_count' => count($sourceLines),
                'item_count' => $score['item_count'],
                'line_total_sum' => $lineTotalSum,
                'total_delta' => is_finite($totalDelta) ? round($totalDelta, 4) : null,
            ];

            if ($this->isBetterTrendyDeItemSourceScore($score, $bestScore)) {
                $bestItems = $items;
                $bestSource = (string) $sourceName;
                $bestScore = $score;
            }
        }

        if ($positionedItems !== []) {
            $lineTotalSum = round(array_reduce($positionedItems, static function (float $carry, array $item): float {
                return $carry + max(0, (float) ($item['line_total'] ?? 0));
            }, 0.0), 4);
            $totalDelta = $expectedTotal > 0 ? abs($lineTotalSum - $expectedTotal) : PHP_FLOAT_MAX;
            $score = [
                'item_count' => count($positionedItems),
                'distinct_position_count' => count(array_unique(array_filter(array_column($positionedItems, 'line_number')))),
                'total_delta' => $totalDelta,
                'line_total_sum' => $lineTotalSum,
            ];
            $candidates[] = [
                'source' => 'positioned_cells',
                'item_count' => $score['item_count'],
                'line_total_sum' => $lineTotalSum,
                'total_delta' => is_finite($totalDelta) ? round($totalDelta, 4) : null,
            ];

            if ($this->isBetterTrendyDeItemSourceScore($score, $bestScore)) {
                $bestItems = $positionedItems;
                $bestSource = 'positioned_cells';
                $bestScore = $score;
            }
        }

        Log::info('Order AI Trendy DE item source selected.', [
            'selected_source' => $bestSource,
            'selected_item_count' => count($bestItems),
            'selected_line_total_sum' => round((float) ($bestScore['line_total_sum'] ?? 0), 4),
            'expected_total' => $expectedTotal > 0 ? round($expectedTotal, 4) : null,
            'candidates' => $candidates,
        ]);

        return [$bestItems, $bestSource, $candidates];
    }

    private function parseTrendyDePositionedItems(array $preparedDocument): array
    {
        $items = [];

        foreach ($this->extractPreparedPages($preparedDocument) as $page) {
            $tableStarted = false;
            $openItem = null;

            foreach ((array) ($page['items'] ?? []) as $row) {
                if (!is_array($row)) {
                    continue;
                }

                $text = trim((string) ($row['text'] ?? ''));
                $normalized = $this->normalizeKeywordText($text);

                if ($this->isTrendyDeTableHeaderLine($normalized)) {
                    $tableStarted = true;
                    continue;
                }

                if (!$tableStarted) {
                    continue;
                }

                if ($this->isTrendyDeSummaryLine($normalized)) {
                    break;
                }

                $cells = array_values(array_filter(
                    is_array($row['cells'] ?? null) ? $row['cells'] : [],
                    static fn ($cell): bool => is_array($cell) && is_numeric($cell['x'] ?? null)
                ));
                usort($cells, static fn (array $left, array $right): int => (float) $left['x'] <=> (float) $right['x']);
                $code = trim((string) ($cells[0]['text'] ?? ''));
                $amounts = [];

                foreach (array_slice($cells, 1) as $cell) {
                    $cellText = trim((string) ($cell['text'] ?? ''));
                    if (preg_match('/^' . $this->compactGermanAmountPattern() . '$/u', $cellText) === 1) {
                        $amounts[] = $this->parseGermanNumber($cellText);
                    }
                }

                if (
                    preg_match('/^(?=.*\d)[\pL\pN._\/\-]+(?:\s+[\pL\pN._\/\-]+)+$/u', $code) === 1
                    && str_contains($normalized, 'betrag')
                    && str_contains($normalized, 'vat %')
                    && count($amounts) === 4
                    && $this->extractTrendyDeUnitToken($text) !== ''
                    && $amounts[2] > 0
                    && $amounts[3] > 0
                    && abs($amounts[2] * $amounts[3] - $amounts[0]) <= 0.02
                ) {
                    if ($this->isTrendyDeItemReady($openItem)) {
                        $items[] = $this->finalizeTrendyDeItem($openItem);
                    }

                    $openItem = $this->initializeTrendyDeParsedItem(0, $code);
                    $openItem['line_total'] = $amounts[0];
                    $openItem['vat_rate'] = $amounts[1];
                    $openItem['quantity'] = $amounts[2];
                    $openItem['unit_price'] = $amounts[3];
                    $openItem['unit'] = $this->extractTrendyDeUnitToken($text);
                    $openItem['has_explicit_amounts'] = true;
                    continue;
                }

                if (is_array($openItem) && $text !== '') {
                    $this->applyTrendyDeLineToItem($openItem, $text);
                }
            }

            if ($this->isTrendyDeItemReady($openItem)) {
                $items[] = $this->finalizeTrendyDeItem($openItem);
            }
        }

        return $this->normalizeTrendyDeParsedLineNumbers($items);
    }

    public function recoverTrendyDePositionNotes(array $preparedDocument, array $items): array
    {
        if ($items === []) {
            return [];
        }

        $sources = [
            $this->flattenPreparedTableRowLines($preparedDocument),
            $this->flattenPreparedLines($preparedDocument),
            $this->splitVisibleTextLines($this->resolvePreparedSearchableText($preparedDocument)),
        ];
        $recovered = [];
        $itemNamesByLine = [];

        foreach ($items as $item) {
            if (is_array($item) && (int) ($item['line_number'] ?? 0) > 0) {
                $itemNamesByLine[(int) $item['line_number']] = trim((string) ($item['product_name'] ?? ''));
            }
        }

        foreach ($sources as $lines) {
            if ($lines === []) {
                continue;
            }

            foreach ($this->extractTrendyDePositionNoteMap($lines, $items) as $lineNumber => $note) {
                $lineNumber = (int) $lineNumber;
                $note = $this->withoutTrendyDeProductNameLines(
                    (string) $note,
                    (string) ($itemNamesByLine[$lineNumber] ?? '')
                );

                if ($lineNumber > 0 && isset($itemNamesByLine[$lineNumber])
                    && $note !== '' && $note !== $itemNamesByLine[$lineNumber]
                    && (!isset($recovered[$lineNumber])
                        || $this->isMoreCompleteTrendyDeNote($note, $recovered[$lineNumber]))) {
                    $recovered[$lineNumber] = $note;
                }
            }
        }

        foreach ($this->extractTrendyDeCarriedDescriptionNotes($preparedDocument, $items) as $lineNumber => $note) {
            $existingLines = preg_split('/\R/u', (string) ($recovered[$lineNumber] ?? '')) ?: [];
            foreach (preg_split('/\R/u', $note) ?: [] as $noteLine) {
                $noteLine = trim($noteLine);
                if ($noteLine !== '' && !in_array($noteLine, $existingLines, true)) {
                    $existingLines[] = $noteLine;
                }
            }
            $recovered[$lineNumber] = implode("\n", array_values(array_filter($existingLines)));
        }

        return $recovered;
    }

    private function extractTrendyDeCarriedDescriptionNotes(array $preparedDocument, array $items): array
    {
        $orderedItems = array_values(array_filter($items, static fn (mixed $item): bool => is_array($item)
            && (int) ($item['line_number'] ?? 0) > 0
            && trim((string) ($item['product_code'] ?? '')) !== ''));
        $itemIndexByCode = [];

        foreach ($orderedItems as $index => $item) {
            $code = strtoupper(trim((string) $item['product_code']));
            if (!isset($itemIndexByCode[$code])) {
                $itemIndexByCode[$code] = $index;
            }
        }

        $notes = [];
        foreach ($this->extractPreparedPages($preparedDocument) as $page) {
            $rows = array_values((array) ($page['items'] ?? []));
            foreach ($rows as $rowIndex => $row) {
                if (!is_array($row)) {
                    continue;
                }

                $currentItem = $this->parseTrendyDeCodeAmountRow((string) ($row['text'] ?? ''));
                if ($currentItem === null || (int) ($currentItem['line_number'] ?? 0) > 0) {
                    continue;
                }

                $code = strtoupper(trim((string) ($currentItem['product_code'] ?? '')));
                $currentIndex = $itemIndexByCode[$code] ?? null;
                if (!is_int($currentIndex) || $currentIndex <= 0) {
                    continue;
                }

                $currentName = trim((string) ($orderedItems[$currentIndex]['product_name'] ?? ''));
                $followingRow = trim((string) ($rows[$rowIndex + 1]['text'] ?? ''));
                if ($currentName === '' || !str_starts_with(mb_strtolower($followingRow), mb_strtolower($currentName))) {
                    continue;
                }

                $previousLineNumber = (int) ($orderedItems[$currentIndex - 1]['line_number'] ?? 0);
                if ($previousLineNumber <= 0) {
                    continue;
                }

                foreach ((array) ($row['cells'] ?? []) as $cell) {
                    $text = is_array($cell) ? trim((string) ($cell['text'] ?? '')) : '';
                    if ($text === '' || $text === (string) ($currentItem['product_code'] ?? '')
                        || preg_match('/^' . $this->germanAmountPattern(true) . '$/u', $text) === 1
                        || preg_match('/^(?:STU|ST|PCS|PIECE|KO|Betrag|VAT\s*%)$/iu', $text) === 1) {
                        continue;
                    }

                    $notes[$previousLineNumber] = $this->appendTrendyDeBoundaryNoteLine(
                        (string) ($notes[$previousLineNumber] ?? ''),
                        $text
                    );
                }
            }
        }

        return $notes;
    }

    private function isBetterTrendyDeItemSourceScore(array $candidateScore, array $bestScore): bool
    {
        $candidateDelta = (float) ($candidateScore['total_delta'] ?? PHP_FLOAT_MAX);
        $bestDelta = (float) ($bestScore['total_delta'] ?? PHP_FLOAT_MAX);

        // A source can invent extra zero-value rows while omitting a real
        // position; reconcile the document total before comparing row counts.
        if (is_finite($candidateDelta) && !is_finite($bestDelta)) {
            return true;
        }

        if (is_finite($candidateDelta) && is_finite($bestDelta) && abs($candidateDelta - $bestDelta) > 0.0001) {
            return $candidateDelta < $bestDelta;
        }

        $candidateDistinctPositions = (int) ($candidateScore['distinct_position_count'] ?? 0);
        $bestDistinctPositions = (int) ($bestScore['distinct_position_count'] ?? 0);

        if ($candidateDistinctPositions !== $bestDistinctPositions) {
            return $candidateDistinctPositions > $bestDistinctPositions;
        }

        $candidateItemCount = (int) ($candidateScore['item_count'] ?? 0);
        $bestItemCount = (int) ($bestScore['item_count'] ?? 0);

        if ($candidateItemCount !== $bestItemCount) {
            return $candidateItemCount > $bestItemCount;
        }

        return (float) ($candidateScore['line_total_sum'] ?? 0) > (float) ($bestScore['line_total_sum'] ?? 0);
    }

    private function buildTrendyDeParserDiagnostics(array $lines): array
    {
        $lineSamples = [];
        $tableHeaderLine = '';
        $codeAmountRows = [];
        $codeOnlyRows = [];
        $summaryLines = [];

        foreach ($lines as $line) {
            $line = trim((string) $line);

            if ($line === '') {
                continue;
            }

            if (count($lineSamples) < 12) {
                $lineSamples[] = $line;
            }

            $normalized = $this->normalizeKeywordText($line);

            if ($tableHeaderLine === '' && str_contains($normalized, 'artikel nr')) {
                $tableHeaderLine = $line;
            }

            if ($this->parseTrendyDeCodeAmountRow($line) !== null && count($codeAmountRows) < 5) {
                $codeAmountRows[] = $line;
            }

            if (preg_match('/^\d{6,12}$/u', $line) === 1 && count($codeOnlyRows) < 5) {
                $codeOnlyRows[] = $line;
            }

            if ($this->isTrendyDeSummaryLine($normalized) && count($summaryLines) < 5) {
                $summaryLines[] = $line;
            }
        }

        return [
            'has_table_header_with_artikel_nr' => $tableHeaderLine !== '',
            'table_header_line' => $tableHeaderLine,
            'code_amount_row_count' => count($codeAmountRows),
            'code_amount_row_samples' => $codeAmountRows,
            'code_only_row_count' => count($codeOnlyRows),
            'code_only_row_samples' => $codeOnlyRows,
            'summary_line_samples' => $summaryLines,
            'first_line_samples' => $lineSamples,
        ];
    }

    private function buildGrobParserDiagnostics(array $preparedDocument, string $searchableText): array
    {
        $lines = $this->flattenPreparedLines($preparedDocument);
        $positionRows = [];
        $keywordRows = [];
        $lineSamples = [];

        foreach ($lines !== [] ? $lines : $this->splitVisibleTextLines($searchableText) as $line) {
            $line = trim((string) $line);

            if ($line === '') {
                continue;
            }

            if (count($lineSamples) < 12) {
                $lineSamples[] = $line;
            }

            if ($this->createGrobParsedItemFromLine($line) !== null && count($positionRows) < 5) {
                $positionRows[] = $line;
            }

            if ($this->isGrobKeywordLine($line) && count($keywordRows) < 8) {
                $keywordRows[] = $line;
            }
        }

        return [
            'position_row_count' => count($positionRows),
            'position_row_samples' => $positionRows,
            'keyword_row_samples' => $keywordRows,
            'first_line_samples' => $lineSamples,
        ];
    }

    private function parseTrendyDeCodeAmountRow(string $line): ?array
    {
        $normalized = trim($line);
        $amountFirstItem = $this->parseTrendyDeAmountFirstRow($normalized);

        if ($amountFirstItem !== null) {
            return $amountFirstItem;
        }

        $detachedAmountItem = $this->parseTrendyDeDetachedAmountRow($normalized);

        if ($detachedAmountItem !== null) {
            return $detachedAmountItem;
        }

        if (preg_match('/^(' . $this->trendyDeProductCodePattern() . ')\s+(.+)$/u', $normalized, $matches) !== 1) {
            return null;
        }

        $productCode = trim((string) ($matches[1] ?? ''));
        $remainder = trim((string) ($matches[2] ?? ''));
        $unit = $this->extractTrendyDeUnitToken($remainder);
        $amounts = $this->extractGermanAmounts($remainder, true);

        if ($productCode === '' || $unit === '' || count($amounts) < 3) {
            return null;
        }

        $item = $this->initializeTrendyDeParsedItem(0, $productCode, '');
        $item['line_total'] = (float) ($amounts[0] ?? 0);

        if (count($amounts) >= 4) {
            $item['vat_rate'] = (float) ($amounts[1] ?? 0);
            $item['quantity'] = (float) ($amounts[2] ?? 0);
            $item['unit_price'] = (float) ($amounts[3] ?? 0);
        } else {
            $item['quantity'] = (float) ($amounts[1] ?? 0);
            $item['unit_price'] = (float) ($amounts[2] ?? 0);
        }

        $item['unit'] = $unit;
        $item['has_explicit_amounts'] = true;

        return $item;
    }

    private function parseTrendyDeDetachedAmountRow(string $line): ?array
    {
        if (
            preg_match('/^(\S+)\$\s+(.+)$/u', trim($line), $matches) !== 1
            || !str_contains($this->normalizeKeywordText($line), 'betrag')
            || !str_contains($this->normalizeKeywordText($line), 'vat %')
        ) {
            return null;
        }

        $remainder = trim((string) ($matches[2] ?? ''));
        $unit = $this->extractTrendyDeUnitToken($remainder);
        $amounts = $this->extractGermanAmounts($remainder, true);

        if ($unit === '' || count($amounts) < 4) {
            return null;
        }

        // The token before the "$" marker sits in the Artikel Nr. column. The
        // code-shaped token that follows on the position line belongs to the
        // second Beschreibung line and is the drawing number, not the article.
        $item = $this->initializeTrendyDeParsedItem(
            0,
            $this->extractTrendyDeDetachedAmountProductCode((string) ($matches[1] ?? '')),
            ''
        );
        $item['line_total'] = (float) ($amounts[0] ?? 0);
        $item['vat_rate'] = (float) ($amounts[1] ?? 0);
        $item['quantity'] = (float) ($amounts[2] ?? 0);
        $item['unit_price'] = (float) ($amounts[3] ?? 0);
        $item['unit'] = $unit;
        $item['has_explicit_amounts'] = true;
        $item['detached_amount_row'] = true;

        return $item;
    }

    private function extractTrendyDeDetachedAmountProductCode(string $token): string
    {
        $token = trim($token);

        if (preg_match('/^(?=[A-Za-z0-9._\-\/]*\d)[A-Za-z0-9][A-Za-z0-9._\-\/]{2,}$/u', $token) !== 1) {
            return '';
        }

        return $token;
    }

    private function isTrendyDeDetachedAmountItem(mixed $item): bool
    {
        return is_array($item) && (bool) ($item['detached_amount_row'] ?? false);
    }

    private function parseTrendyDeAmountFirstRow(string $line): ?array
    {
        $amountPattern = $this->compactGermanAmountPattern();

        if (
            preg_match(
                '/^(' . $amountPattern . ')\s+(' . $amountPattern . ')\s*(STU|ST|PCS|PIECE|KO)\s+'
                . '(' . $amountPattern . ')\s*(' . $amountPattern . ')\s*(' . $this->trendyDeProductCodePattern() . ')\s+(.+)$/u',
                trim($line),
                $matches
            ) !== 1
        ) {
            return null;
        }

        [$description, $lineNumber] = $this->splitTrendyDeTrailingLineNumber((string) ($matches[7] ?? ''));

        if ($description === '' || $lineNumber <= 0) {
            return null;
        }

        $item = $this->initializeTrendyDeParsedItem(
            $lineNumber,
            trim((string) ($matches[6] ?? '')),
            $description
        );
        $item['quantity'] = $this->parseGermanNumber((string) ($matches[1] ?? '0'));
        $item['unit_price'] = $this->parseGermanNumber((string) ($matches[2] ?? '0'));
        $item['unit'] = trim((string) ($matches[3] ?? ''));
        $item['line_total'] = $this->parseGermanNumber((string) ($matches[4] ?? '0'));
        $item['vat_rate'] = $this->parseGermanNumber((string) ($matches[5] ?? '0'));
        $item['has_explicit_amounts'] = true;

        return $item;
    }

    private function splitTrendyDeTrailingLineNumber(string $value): array
    {
        $value = trim($value);

        if ($value === '') {
            return ['', 0];
        }

        $bestDescription = '';
        $bestLineNumber = 0;

        for ($length = 1; $length <= 3; $length++) {
            if (strlen($value) <= $length) {
                break;
            }

            $suffix = substr($value, -$length);

            if (!ctype_digit($suffix) || ($length > 1 && str_starts_with($suffix, '0'))) {
                continue;
            }

            $description = trim(substr($value, 0, -$length));
            $lineNumber = (int) $suffix;

            if ($description === '' || $lineNumber <= 0) {
                continue;
            }

            $bestDescription = $description;
            $bestLineNumber = $lineNumber;
        }

        return [$bestDescription, $bestLineNumber];
    }

    private function normalizeTrendyDeParsedLineNumbers(array $items): array
    {
        return array_values(array_map(function ($item, int $index) {
            if (!is_array($item)) {
                return $item;
            }

            $lineNumber = (int) ($item['line_number'] ?? 0);
            $expectedLineNumber = $index + 1;

            if ($lineNumber <= 0) {
                $item['line_number'] = $expectedLineNumber;
            } elseif ($lineNumber !== $expectedLineNumber) {
                $lineNumberText = (string) $lineNumber;
                $expectedText = (string) $expectedLineNumber;

                // Amount-first PDF text has no separator between descriptions
                // ending in digits and the position number ("Z032" + "2"
                // becomes "Z0322"). Restore digits consumed by the generic
                // longest-suffix splitter when the expected sequence is clear.
                if (
                    strlen($lineNumberText) > strlen($expectedText)
                    && str_ends_with($lineNumberText, $expectedText)
                ) {
                    $descriptionSuffix = substr($lineNumberText, 0, -strlen($expectedText));

                    if ($descriptionSuffix !== '') {
                        $item['product_name'] = trim((string) ($item['product_name'] ?? '') . $descriptionSuffix);
                    }

                    $item['line_number'] = $expectedLineNumber;
                }
            }

            return $item;
        }, $items, array_keys($items)));
    }

    private function extractTrendyDePositionNoteMap(array $lines, array $knownItems = []): array
    {
        $notesByLineNumber = [];
        $currentLineNumber = 0;
        $currentItemKeepsDeliveryLabelInNote = false;
        $lineNumbersByCode = [];
        $productNamesByLineNumber = [];
        $codeFirstRowNeedsName = false;

        foreach ($knownItems as $item) {
            if (!is_array($item)) {
                continue;
            }

            $code = strtoupper(trim((string) ($item['product_code'] ?? '')));
            $lineNumber = (int) ($item['line_number'] ?? 0);

            if ($code !== '' && $lineNumber > 0) {
                $lineNumbersByCode[$code][] = $lineNumber;
                $productName = trim((string) ($item['product_name'] ?? ''));
                if ($productName !== '' && !isset($productNamesByLineNumber[$lineNumber])) {
                    $productNamesByLineNumber[$lineNumber] = $productName;
                }
            }
        }

        foreach (array_values($lines) as $line) {
            $line = trim((string) $line);

            if ($line === '') {
                continue;
            }

            if ($currentLineNumber > 0
                && preg_match('/^' . preg_quote((string) $currentLineNumber, '/') . '\s+(\d{6,})$/u', $line, $continuationMatches) === 1) {
                $notesByLineNumber[$currentLineNumber] = $this->appendTrendyDeBoundaryNoteLine(
                    (string) ($notesByLineNumber[$currentLineNumber] ?? ''),
                    (string) $continuationMatches[1]
                );
                continue;
            }

            $leadingPositionNote = $this->parseTrendyDeLeadingPositionNoteLine($line);

            if ($leadingPositionNote !== null) {
                $lineNumber = (int) ($leadingPositionNote['line_number'] ?? 0);
                $note = trim((string) ($leadingPositionNote['note'] ?? ''));

                if ($lineNumber > 0 && $note !== '') {
                    $notesByLineNumber[$lineNumber] = $this->appendTrendyDeBoundaryNoteLine(
                        (string) ($notesByLineNumber[$lineNumber] ?? ''),
                        $note
                    );
                    $currentLineNumber = $lineNumber;
                    $codeFirstRowNeedsName = false;
                }

                continue;
            }

            $codeAmountItem = $this->parseTrendyDeCodeAmountRow($line);

            if ($codeAmountItem !== null) {
                $currentLineNumber = (int) ($codeAmountItem['line_number'] ?? 0);
                $codeFirstRowNeedsName = $currentLineNumber <= 0;
                if ($currentLineNumber <= 0) {
                    $matchingPositions = $lineNumbersByCode[strtoupper(trim((string) ($codeAmountItem['product_code'] ?? '')))] ?? [];
                    $currentLineNumber = count($matchingPositions) === 1 ? (int) $matchingPositions[0] : 0;
                }
                $currentItemKeepsDeliveryLabelInNote = $this->isTrendyDeSpacedNumericArticleCode(
                    (string) ($codeAmountItem['product_code'] ?? '')
                );
                continue;
            }

            if ($currentLineNumber > 0 && $line === (string) $currentLineNumber) {
                continue;
            }

            $productName = $productNamesByLineNumber[$currentLineNumber] ?? '';
            if ($productName !== '' && mb_strtolower($line) === mb_strtolower($productName)) {
                $codeFirstRowNeedsName = false;
                continue;
            }
            if ($codeFirstRowNeedsName && $productName !== ''
                && preg_match('/^' . preg_quote($productName, '/') . '(?:\s+' . preg_quote((string) $currentLineNumber, '/') . ')?(?:\s+(.*))?$/iu', $line, $nameMatches) === 1) {
                $codeFirstRowNeedsName = false;
                $inlineNote = trim((string) ($nameMatches[1] ?? ''));
                if ($inlineNote !== '') {
                    $notesByLineNumber[$currentLineNumber] = $this->appendTrendyDeBoundaryNoteLine(
                        (string) ($notesByLineNumber[$currentLineNumber] ?? ''),
                        $inlineNote
                    );
                }
                continue;
            }

            [, $detectedNextItem] = $this->splitTrendyDeLineIntoContentAndNextItem($line);

            if ($detectedNextItem !== null && (int) ($detectedNextItem['line_number'] ?? 0) > 0) {
                $currentLineNumber = (int) ($detectedNextItem['line_number'] ?? 0);
                $codeFirstRowNeedsName = false;
                $currentItemKeepsDeliveryLabelInNote = $this->isTrendyDeSpacedNumericArticleCode(
                    (string) ($detectedNextItem['product_code'] ?? '')
                );
                continue;
            }

            if ($this->isTrendyDeSummaryLine($this->normalizeKeywordText($line))) {
                $currentLineNumber = 0;
                $currentItemKeepsDeliveryLabelInNote = false;
                $codeFirstRowNeedsName = false;
                continue;
            }

            [$contentPart, $detectedNextItem] = $this->splitTrendyDeLineIntoContentAndNextItem($line);
            if ($detectedNextItem !== null && (int) ($detectedNextItem['line_number'] ?? 0) > 0) {
                if ($currentLineNumber > 0 && $contentPart !== '') {
                    $notesByLineNumber[$currentLineNumber] = $this->appendTrendyDeBoundaryNoteLine(
                        (string) ($notesByLineNumber[$currentLineNumber] ?? ''),
                        $contentPart
                    );
                }

                $currentLineNumber = (int) $detectedNextItem['line_number'];
                $currentItemKeepsDeliveryLabelInNote = $this->isTrendyDeSpacedNumericArticleCode(
                    (string) ($detectedNextItem['product_code'] ?? '')
                );
                continue;
            }

            if (
                $currentLineNumber > 0
                && !$this->isTrendyDeNoteBoundaryNoise($line, $currentItemKeepsDeliveryLabelInNote)
            ) {
                $notesByLineNumber[$currentLineNumber] = $this->appendTrendyDeBoundaryNoteLine(
                    (string) ($notesByLineNumber[$currentLineNumber] ?? ''),
                    $line
                );
            }
        }

        return $notesByLineNumber;
    }

    private function appendTrendyDeBoundaryNoteLine(string $existingNote, string $line): string
    {
        $line = trim((string) $line);

        if ($line === '') {
            return $existingNote;
        }

        foreach (preg_split('/\R/u', $existingNote) ?: [] as $existingLine) {
            if (trim((string) $existingLine) === $line) {
                return $existingNote;
            }
        }

        return $existingNote === '' ? $line : $existingNote . "\n" . $line;
    }

    private function isMoreCompleteTrendyDeNote(string $candidate, string $existing): bool
    {
        $candidateLines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $candidate) ?: [])));
        $existingLines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $existing) ?: [])));

        return count($candidateLines) > count($existingLines)
            && array_diff($existingLines, $candidateLines) === [];
    }

    private function isTrendyDeNoteBoundaryNoise(string $line, bool $keepDeliveryLabelInNote = false): bool
    {
        $normalized = $this->normalizeKeywordText($line);

        return $this->isTrendyDeNoiseLine($normalized)
            || $this->isTrendyDeTableHeaderLine($normalized)
            || (!$keepDeliveryLabelInNote && $this->containsTrendyDeDeliveryLabel($line))
            || preg_match('/^page\s*\d+(?:\s*\/\s*\d+)?$/iu', trim($line)) === 1;
    }

    private function applyTrendyDePositionNoteMap(array $items, array $positionNoteMap): array
    {
        if ($positionNoteMap === []) {
            return $items;
        }

        return array_values(array_map(function (array $item) use ($positionNoteMap): array {
            $lineNumber = (int) ($item['line_number'] ?? 0);

            if ($lineNumber <= 0 || !array_key_exists($lineNumber, $positionNoteMap)) {
                return $item;
            }

            $note = $this->withoutTrendyDeProductNameLines(
                (string) ($positionNoteMap[$lineNumber] ?? ''),
                (string) ($item['product_name'] ?? '')
            );

            if ($note === '') {
                $item['note'] = $this->withoutTrendyDeProductNameLines(
                    (string) ($item['note'] ?? ''),
                    (string) ($item['product_name'] ?? '')
                );
                return $item;
            }

            // The boundary map is the authoritative source for the text
            // between this item's row and the next item's row. Replacing the
            // parser guess prevents duplicated process labels such as
            // "- Graviranje".
            $item['note'] = $note;

            return $item;
        }, $items));
    }

    private function withoutTrendyDeProductNameLines(string $note, string $productName): string
    {
        $productName = trim($productName);
        $lines = array_filter(preg_split('/\R/u', $note) ?: [], static function (string $line) use ($productName): bool {
            return trim($line) !== ''
                && ($productName === '' || mb_strtolower(trim($line)) !== mb_strtolower($productName));
        });

        return trim(implode("\n", $lines));
    }

    private function appendTrendyDeNoteSegments(string $existingNote, string $extraNote): string
    {
        $notes = [];

        foreach ([$existingNote, $extraNote] as $noteGroup) {
            foreach (preg_split('/\s*\|\s*/u', trim($noteGroup)) ?: [] as $note) {
                $note = trim((string) $note);

                if ($note === '') {
                    continue;
                }

                $notes[$note] = $note;
            }
        }

        return implode(' | ', array_values($notes));
    }

    private function parseTrendyDeLeadingPositionNoteLine(string $line): ?array
    {
        $line = trim((string) (preg_replace('/\s+/u', ' ', $line) ?? $line));

        if ($line === '') {
            return null;
        }

        if (preg_match('/^(\d{1,3})\s+(.+)$/u', $line, $matches) !== 1) {
            return null;
        }

        $lineNumber = (int) ($matches[1] ?? 0);
        $note = trim((string) ($matches[2] ?? ''));

        if ($lineNumber <= 0 || !$this->isTrendyDeStandaloneNoteText($note)) {
            return null;
        }

        return [
            'line_number' => $lineNumber,
            'note' => $note,
        ];
    }

    private function appendTrendyDeParsedItemNote(array &$item, string $note): void
    {
        $note = trim((string) (preg_replace('/\s+/u', ' ', $note) ?? $note));

        if ($note === '') {
            return;
        }

        if (!empty($item['description_lines'])) {
            $item['description_lines'][] = $note;
            return;
        }

        $item['note_lines'][] = $note;
    }

    private function splitTrendyDeLineIntoContentAndNextItem(string $line): array
    {
        $normalized = trim($line);
        $productCodePattern = $this->trendyDeProductCodePattern();

        if ($normalized === '') {
            return ['', null, false];
        }

        if (preg_match('/^(\d{1,3})\s+(' . $productCodePattern . ')(?:\s+(.*))?$/u', $normalized, $matches) === 1) {
            $inlineContent = trim((string) ($matches[3] ?? ''));

            return [
                $inlineContent,
                $this->initializeTrendyDeParsedItem(
                    (int) ($matches[1] ?? 0),
                    (string) ($matches[2] ?? ''),
                    ''
                ),
                true,
            ];
        }

        if (
            preg_match('/^(.*?)(?:\s+)(\d{1,3})\s+(' . $productCodePattern . ')(?:\s+([^\d].*))?$/u', $normalized, $matches) === 1
            && trim((string) ($matches[1] ?? '')) !== ''
        ) {
            return [
                trim((string) ($matches[1] ?? '')),
                $this->initializeTrendyDeParsedItem(
                    (int) ($matches[2] ?? 0),
                    (string) ($matches[3] ?? ''),
                    trim((string) ($matches[4] ?? ''))
                ),
                false,
            ];
        }

        return [$normalized, null, false];
    }

    private function expandTrendyDeEmbeddedItemLines(array $lines): array
    {
        $expandedLines = [];

        foreach ($lines as $line) {
            $expanded = $this->splitTrendyDeLineAtEmbeddedItemStarts((string) $line);

            foreach ($expanded as $expandedLine) {
                $expandedLines[] = $expandedLine;
            }
        }

        return $expandedLines;
    }

    private function splitTrendyDeLineAtEmbeddedItemStarts(string $line): array
    {
        $line = trim($line);

        if ($line === '') {
            return [''];
        }

        if (
            $this->parseTrendyDeAmountFirstRow($line) !== null
            || $this->parseTrendyDeCodeAmountRow($line) !== null
        ) {
            return [$line];
        }

        $pattern = '/(?:^|\s+)(?:page\s+)?(\d{1,3})\s+(' . $this->trendyDeProductCodePattern() . ')\b/iu';

        if (preg_match_all($pattern, $line, $matches, PREG_OFFSET_CAPTURE) < 1 || empty($matches[0])) {
            return [$line];
        }

        $starts = array_map(function (array $match): int {
            return max(0, (int) ($match[1] ?? 0));
        }, $matches[0]);

        if (count($starts) === 1 && $starts[0] === 0) {
            return [$this->normalizeTrendyDeEmbeddedItemSegment($line)];
        }

        $segments = [];
        $firstStart = (int) ($starts[0] ?? 0);
        $prefix = $this->normalizeTrendyDeEmbeddedItemPrefix(substr($line, 0, $firstStart));

        if ($prefix !== '') {
            $segments[] = $prefix;
        }

        $matchCount = count($starts);

        for ($index = 0; $index < $matchCount; $index++) {
            $start = (int) $starts[$index];
            $end = $index + 1 < $matchCount ? (int) $starts[$index + 1] : strlen($line);
            $segment = $this->normalizeTrendyDeEmbeddedItemSegment(substr($line, $start, $end - $start));

            if ($segment !== '') {
                $segments[] = $segment;
            }
        }

        return $segments !== [] ? $segments : [$line];
    }

    private function normalizeTrendyDeEmbeddedItemPrefix(string $value): string
    {
        $value = trim((string) (preg_replace('/\bpage\s*$/iu', '', $value) ?? $value));

        return trim((string) (preg_replace('/\s+/u', ' ', $value) ?? $value));
    }

    private function normalizeTrendyDeEmbeddedItemSegment(string $value): string
    {
        $value = trim($value);
        $value = preg_replace('/^page\s+/iu', '', $value) ?? $value;

        return trim((string) (preg_replace('/\s+/u', ' ', $value) ?? $value));
    }

    private function trendyDeProductCodePattern(): string
    {
        return '(?:EMPTY|(?:[A-Za-z]{1,6}\d{1,4}|[A-Za-z]?\d{3,4})(?:\s+\d{2,4}){2,3}|[A-Za-z]{1,6}\s+\d{1,4}\s+\d{1,6}|(?=[A-Za-z0-9._\-\/]*\d)[A-Za-z0-9][A-Za-z0-9._\-\/]{4,24})';
    }

    private function isTrendyDeSpacedNumericArticleCode(string $productCode): bool
    {
        return preg_match('/^[A-Za-z]?\d{3,4}(?:\s+\d{2,4}){2,3}$/u', trim($productCode)) === 1;
    }

    private function initializeTrendyDeParsedItem(int $lineNumber, string $productCode, string $initialDescription = ''): array
    {
        $item = [
            'line_number' => $lineNumber,
            'product_code' => trim($productCode),
            'drawing_reference' => '',
            'description_lines' => [],
            'note_lines' => [],
            'quantity' => 0.0,
            'unit' => '',
            'unit_price' => 0.0,
            'vat_rate' => 0.0,
            'line_total' => 0.0,
            'has_explicit_amounts' => false,
            'delivery_deadline' => '',
        ];

        if (trim($initialDescription) !== '') {
            $this->appendTrendyDeDescriptionText($item, $initialDescription);
        }

        return $item;
    }

    private function applyTrendyDeLineToItem(array &$item, string $line): void
    {
        $line = trim($line);

        if ($line === '') {
            return;
        }

        if (
            (int) ($item['line_number'] ?? 0) > 0
            && preg_match('/^\d{1,3}$/u', $line) === 1
            && (int) $line === (int) ($item['line_number'] ?? 0)
        ) {
            return;
        }

        if (
            (int) ($item['line_number'] ?? 0) <= 0
            && preg_match('/^\d{1,3}$/u', $line) === 1
        ) {
            $item['line_number'] = (int) $line;
            return;
        }

        if (
            (int) ($item['line_number'] ?? 0) <= 0
            && preg_match('/^(.+?)\s+(\d{1,3})(?:\s+(.+))?$/u', $line, $matches) === 1
        ) {
            $descriptionCandidate = trim((string) ($matches[1] ?? ''));
            $trailingDescription = trim((string) ($matches[3] ?? ''));

            if (
                $descriptionCandidate !== ''
                && (
                    $trailingDescription === ''
                    || $this->isTrendyDeProcessOrFinishText($trailingDescription)
                )
            ) {
                $item['line_number'] = (int) ($matches[2] ?? 0);
                $line = trim($descriptionCandidate . ' ' . $trailingDescription);
            }
        }

        if ($this->containsTrendyDeDeliveryLabel($line)) {
            $deliveryDeadline = $this->extractVisibleDateFromLine($line);

            if ($deliveryDeadline !== '') {
                $item['delivery_deadline'] = $deliveryDeadline;
            }

            return;
        }

        $unitMatch = $this->extractTrendyDeUnitToken($line);
        $amounts = $this->extractGermanAmounts($line, true);
        $descriptionText = $this->stripTrendyDeNumbersAndUnits($line);

        if ($descriptionText !== '') {
            $this->appendTrendyDeDescriptionText($item, $descriptionText);
        }

        if ($unitMatch !== '') {
            $item['unit'] = $unitMatch;
        }

        if ($amounts === []) {
            return;
        }

        $item['has_explicit_amounts'] = true;

        if (count($amounts) >= 4) {
            $item['quantity'] = (float) ($amounts[0] ?? $item['quantity']);
            $item['unit_price'] = (float) ($amounts[1] ?? $item['unit_price']);
            $item['vat_rate'] = (float) ($amounts[2] ?? $item['vat_rate']);
            $item['line_total'] = (float) ($amounts[3] ?? $item['line_total']);
            return;
        }

        if (count($amounts) === 3) {
            $item['quantity'] = (float) ($amounts[0] ?? $item['quantity']);
            $item['vat_rate'] = (float) ($amounts[1] ?? $item['vat_rate']);
            $item['line_total'] = (float) ($amounts[2] ?? $item['line_total']);
            return;
        }

        if (count($amounts) === 2) {
            if ($descriptionText === '' && $unitMatch === '' && (float) ($item['quantity'] ?? 0) <= 0) {
                $item['quantity'] = (float) ($amounts[0] ?? 0);
                $item['unit_price'] = (float) ($amounts[1] ?? 0);
                return;
            }

            if ($descriptionText === '' && (float) ($item['quantity'] ?? 0) > 0 && (float) ($item['line_total'] ?? 0) <= 0) {
                $item['vat_rate'] = (float) ($amounts[0] ?? $item['vat_rate']);
                $item['line_total'] = (float) ($amounts[1] ?? $item['line_total']);
                return;
            }

            if ($unitMatch !== '' && (float) ($item['unit_price'] ?? 0) <= 0) {
                $item['unit_price'] = (float) ($amounts[1] ?? 0);
                return;
            }

            if ((float) ($item['quantity'] ?? 0) <= 0) {
                $item['quantity'] = (float) ($amounts[0] ?? 0);
            }

            if ((float) ($item['unit_price'] ?? 0) <= 0) {
                $item['unit_price'] = (float) ($amounts[1] ?? 0);
            }

            return;
        }

        if (count($amounts) === 1 && $unitMatch !== '' && (float) ($item['unit_price'] ?? 0) <= 0) {
            $item['unit_price'] = (float) ($amounts[0] ?? 0);
        }
    }

    private function isTrendyDeItemReady(?array $item): bool
    {
        if (!is_array($item)) {
            return false;
        }

        return trim((string) ($item['product_code'] ?? '')) !== ''
            && !empty($item['description_lines'])
            && trim((string) ($item['unit'] ?? '')) !== ''
            && (bool) ($item['has_explicit_amounts'] ?? false);
    }

    private function extractTrendyDeUnitToken(string $line): string
    {
        if (preg_match('/\b(STU|ST|PCS|PIECE|KO)\b/u', $line, $matches) === 1) {
            return trim((string) ($matches[1] ?? ''));
        }

        return '';
    }

    private function stripTrendyDeNumbersAndUnits(string $line): string
    {
        $value = preg_replace('/' . $this->germanAmountPattern() . '/u', ' ', $line) ?? $line;
        $value = preg_replace('/\b(STU|ST|PCS|PIECE|KO)\b/u', ' ', $value) ?? $value;
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return trim($value);
    }

    private function appendTrendyDeDescriptionText(array &$item, string $descriptionText): void
    {
        $descriptionText = trim((string) (preg_replace('/\s+/u', ' ', $descriptionText) ?? $descriptionText));

        if ($descriptionText === '' || $this->isTrendyDeDescriptionNoise($descriptionText)) {
            return;
        }

        [$productText, $noteText] = $this->splitTrendyDeDescriptionAndNote($descriptionText);

        if ($productText !== '') {
            $item['description_lines'][] = $productText;
        }

        if ($noteText !== '' && ($productText !== '' || !empty($item['description_lines']))) {
            $item['description_lines'][] = $noteText;
        } elseif ($noteText !== '') {
            $item['note_lines'][] = $noteText;
        }
    }

    private function splitTrendyDeDescriptionAndNote(string $descriptionText): array
    {
        $descriptionText = trim($descriptionText);

        if ($descriptionText === '') {
            return ['', ''];
        }

        if ($this->isTrendyDeStandaloneNoteText($descriptionText)) {
            return ['', $descriptionText];
        }

        if (
            preg_match(
                '/^(.*?)(\b(?:' . $this->trendyDeProcessOrFinishPattern() . ')\b.*)$/iu',
                $descriptionText,
                $matches
            ) === 1
        ) {
            $productText = trim((string) ($matches[1] ?? ''));
            $noteText = trim((string) ($matches[2] ?? ''));

            if ($productText !== '') {
                return [$productText, $noteText];
            }

            if ($noteText !== '') {
                return ['', $noteText];
            }
        }

        return [$descriptionText, ''];
    }

    private function isTrendyDeProcessOrFinishText(string $value): bool
    {
        return $this->isTrendyDeStandaloneNoteText($value)
            || preg_match('/\b(?:' . $this->trendyDeProcessOrFinishPattern() . ')\b/iu', $value) === 1;
    }

    private function trendyDeProcessOrFinishPattern(): string
    {
        return 'Graviranje|Br[üu]niert|Brueniert|chemisch\s+vernickelt|vernickelt|warm\s+browned|nickel\s+plated|galvanized\s+blue|anodized|paint(?:\s+acc\.?\s+drawing)?|untreated|nickel\s+\d+\s*my\s*\+\s*polish';
    }

    private function isTrendyDeStandaloneNoteText(string $value): bool
    {
        $value = trim((string) (preg_replace('/\s+/u', ' ', $value) ?? $value));

        if ($value === '') {
            return false;
        }

        if (preg_match('/^(?:' . $this->trendyDeProcessOrFinishPattern() . ')\b.*$/iu', $value) === 1) {
            return true;
        }

        return preg_match(
            '/^(?:ALUMINIUM|ALUMINUM|WARM\s+BROWNED|NICKEL(?:\s+\d+\s*MY)?(?:\s*\+\s*POLISH)?|NICKEL\s+PLATED|GALVANIZED\s+BLUE|BRASS|ANODIZED|PAINT(?:\s+ACC\.?\s+DRAWING)?|UNTREATED|CHEM\.?\s*NICKEL\s+PLATED|VERNICKELT(?:\s+AUF\s+\d+\s+Y?M\s+UND\s+POLIERT)?)$/iu',
            $value
        ) === 1;
    }

    private function isTrendyDeDescriptionNoise(string $descriptionText): bool
    {
        $normalized = $this->normalizeKeywordText($descriptionText);

        return $normalized === 'page'
            || preg_match('/^page\s+\d+(?:\s*\/\s*\d+)?$/u', $normalized) === 1;
    }

    private function finalizeTrendyDeItem(array $item): array
    {
        if (
            (float) ($item['unit_price'] ?? 0) <= 0
            && (float) ($item['quantity'] ?? 0) > 0
            && (float) ($item['line_total'] ?? 0) > 0
        ) {
            $item['unit_price'] = round((float) $item['line_total'] / max(0.0001, (float) $item['quantity']), 4);
        }

        $descriptionLines = array_values(array_filter(array_map(function ($line) {
            return trim((string) $line);
        }, $item['description_lines'] ?? [])));
        $productName = trim((string) ($descriptionLines[0] ?? ''));
        $noteLines = array_merge(
            array_slice($descriptionLines, 1),
            array_values(array_filter(array_map(function ($line) {
                return trim((string) $line);
            }, $item['note_lines'] ?? [])))
        );
        $note = implode(' | ', array_values(array_unique(array_filter($noteLines))));

        return [
            'line_number' => (int) ($item['line_number'] ?? 0),
            'product_code' => $this->normalizeScannedProductCode((string) ($item['product_code'] ?? '')),
            'product_name' => $this->normalizeScannedProductName($productName),
            'drawing_reference' => trim((string) ($item['drawing_reference'] ?? '')),
            'material_hint' => '',
            'quantity' => (float) ($item['quantity'] ?? 0),
            'unit' => $this->normalizeScannedUnit((string) ($item['unit'] ?? '')),
            'delivery_deadline' => trim((string) ($item['delivery_deadline'] ?? '')),
            'unit_price' => (float) ($item['unit_price'] ?? 0),
            'line_total' => (float) ($item['line_total'] ?? 0),
            'vat_rate' => (float) ($item['vat_rate'] ?? 0),
            'vat_code' => self::TRENDY_DE_VAT_CODE,
            'discount_percent' => 0.0,
            'priority' => '',
            'note' => $note,
            // Used only while the payload is being post-processed. It keeps
            // a genuine zero-value PDF position from being mistaken for a
            // continuation note; normalisation removes it before persistence.
            'has_explicit_amounts' => (bool) ($item['has_explicit_amounts'] ?? false),
        ];
    }

    private function isTrendyDeSummaryLine(string $normalizedLine): bool
    {
        return $normalizedLine !== ''
            && (
                str_contains($normalizedLine, 'nettowert')
                || str_contains($normalizedLine, 'gesamtbetrag')
                || preg_match('/\btotal\b/u', $normalizedLine) === 1
                || str_contains($normalizedLine, 'subtotal')
                || str_contains($normalizedLine, 'grand total')
            );
    }

    private function hasRemainingTrendyDeItemCandidate(array $lines, int $startIndex): bool
    {
        $lineCount = count($lines);

        for ($index = max(0, $startIndex); $index < $lineCount; $index++) {
            $line = trim((string) ($lines[$index] ?? ''));

            if ($line === '') {
                continue;
            }

            $normalized = $this->normalizeKeywordText($line);

            if (
                $this->isTrendyDeNoiseLine($normalized)
                || $this->isTrendyDeTableHeaderLine($normalized)
                || $this->isTrendyDeSummaryLine($normalized)
            ) {
                continue;
            }

            if ($this->parseTrendyDeCodeAmountRow($line) !== null) {
                return true;
            }

            [, $detectedNextItem] = $this->splitTrendyDeLineIntoContentAndNextItem($line);

            if ($detectedNextItem !== null) {
                return true;
            }
        }

        return false;
    }

    private function isTrendyDeTableHeaderLine(string $normalizedLine): bool
    {
        return $normalizedLine !== ''
            && str_contains($normalizedLine, 'artikel nr')
            && (
                str_contains($normalizedLine, 'pos')
                || str_contains($normalizedLine, 'beschreibung')
            );
    }

    private function isTrendyDeNoiseLine(string $normalizedLine): bool
    {
        return $normalizedLine === ''
            || str_contains($normalizedLine, '%pdf-')
            || preg_match('/^page\s+\d+\/\d+$/u', $normalizedLine) === 1
            || str_contains($normalizedLine, 'trendy germany gmbh')
            || str_contains($normalizedLine, 'lieferant')
            || str_contains($normalizedLine, 'anlieferadresse')
            || str_contains($normalizedLine, 'person responsible')
            || str_contains($normalizedLine, 'bestellung')
            || str_contains($normalizedLine, 'datum ');
    }

    private function extractPreparedPages(array $preparedDocument): array
    {
        foreach (['processed_pages', 'pages'] as $key) {
            if (is_array($preparedDocument[$key] ?? null) && $preparedDocument[$key] !== []) {
                return array_values($preparedDocument[$key]);
            }
        }

        $digitalPages = data_get($preparedDocument, 'digital_extraction.pages');

        return is_array($digitalPages) ? array_values($digitalPages) : [];
    }

    private function resolvePreparedSearchableText(array $preparedDocument): string
    {
        $searchableText = trim((string) ($preparedDocument['searchable_text'] ?? ''));

        if ($searchableText !== '') {
            return $searchableText;
        }

        $digitalText = trim((string) data_get($preparedDocument, 'digital_extraction.text', ''));

        if ($digitalText !== '') {
            return $digitalText;
        }

        $pageText = trim(implode("\n\n", array_values(array_filter(array_map(function ($page) {
            return is_array($page) ? trim((string) ($page['text'] ?? '')) : '';
        }, $this->extractPreparedPages($preparedDocument))))));

        return $pageText;
    }

    private function flattenPreparedLines(array $preparedDocument): array
    {
        $pages = $this->extractPreparedPages($preparedDocument);
        $lines = [];

        foreach ($pages as $page) {
            foreach ($this->extractPageLines($page) as $line) {
                $lines[] = $line;
            }
        }

        if ($lines !== []) {
            return $lines;
        }

        return $this->splitVisibleTextLines($this->resolvePreparedSearchableText($preparedDocument));
    }

    private function flattenPreparedTableRowLines(array $preparedDocument): array
    {
        $rows = [];

        foreach ($this->extractPreparedPages($preparedDocument) as $page) {
            foreach ((array) ($page['items'] ?? []) as $row) {
                if (!is_array($row)) {
                    continue;
                }

                $text = trim((string) (preg_replace('/\s+/u', ' ', (string) ($row['text'] ?? '')) ?? ''));

                if ($text !== '') {
                    $rows[] = $text;
                    continue;
                }

                $cellText = $this->joinTrendyDeRowCellTexts(is_array($row['cells'] ?? null) ? $row['cells'] : []);

                if ($cellText !== '') {
                    $rows[] = $cellText;
                }
            }
        }

        return $rows;
    }

    private function logTrendyDeExtractedTextTableSnapshot(
        array $preparedDocument,
        array $lines,
        array $tableRowLines
    ): void {
        Log::info('Order AI Trendy DE extracted text table snapshot.', [
            'source' => (string) data_get($preparedDocument, 'digital_extraction.source', ''),
            'provider_input_mode' => (string) ($preparedDocument['provider_input_mode'] ?? ''),
            'text_character_count' => (int) data_get($preparedDocument, 'digital_extraction.text_character_count', mb_strlen($this->resolvePreparedSearchableText($preparedDocument))),
            'line_count' => count($lines),
            'table_row_line_count' => count($tableRowLines),
            'lines' => $this->buildTrendyDeLineSnapshot($lines),
            'table_rows' => $this->buildTrendyDeTableRowSnapshot($preparedDocument),
        ]);
    }

    private function buildTrendyDeLineSnapshot(array $lines, int $limit = 24): array
    {
        $snapshot = [];

        foreach (array_values($lines) as $index => $line) {
            if (count($snapshot) >= $limit) {
                break;
            }

            $text = trim((string) (preg_replace('/\s+/u', ' ', (string) $line) ?? $line));

            if ($text === '') {
                continue;
            }

            $snapshot[] = [
                'index' => $index,
                'text' => $text,
            ];
        }

        return $snapshot;
    }

    private function buildTrendyDeTableRowSnapshot(array $preparedDocument, int $limit = 24): array
    {
        $snapshot = [];

        foreach ($this->extractPreparedPages($preparedDocument) as $pageIndex => $page) {
            if (!is_array($page)) {
                continue;
            }

            foreach ((array) ($page['items'] ?? []) as $rowIndex => $row) {
                if (!is_array($row)) {
                    continue;
                }

                if (count($snapshot) >= $limit) {
                    return $snapshot;
                }

                $cells = is_array($row['cells'] ?? null)
                    ? array_values(array_filter(array_map(function ($cell): ?array {
                        if (!is_array($cell)) {
                            return null;
                        }

                        $text = trim((string) (preg_replace('/\s+/u', ' ', (string) ($cell['text'] ?? '')) ?? ''));

                        if ($text === '') {
                            return null;
                        }

                        return [
                            'x' => round((float) ($cell['x'] ?? 0), 2),
                            'text' => $text,
                        ];
                    }, $row['cells'])))
                    : [];

                $snapshot[] = [
                    'page' => (int) ($page['page'] ?? $page['page_number'] ?? ($pageIndex + 1)),
                    'row_number' => (int) ($row['row_number'] ?? ($rowIndex + 1)),
                    'y' => round((float) ($row['y'] ?? 0), 2),
                    'text' => trim((string) (preg_replace('/\s+/u', ' ', (string) ($row['text'] ?? '')) ?? '')),
                    'cells' => array_slice($cells, 0, 16),
                ];
            }
        }

        return $snapshot;
    }

    private function joinTrendyDeRowCellTexts(array $cells): string
    {
        $parts = [];

        foreach ($cells as $cell) {
            if (!is_array($cell)) {
                continue;
            }

            $text = trim((string) (preg_replace('/\s+/u', ' ', (string) ($cell['text'] ?? '')) ?? ''));

            if ($text !== '') {
                $parts[] = $text;
            }
        }

        return trim(implode(' ', $parts));
    }

    private function extractTrendyDeHeader(array $preparedDocument, string $searchableText): array
    {
        $partyRows = [];

        foreach ($this->extractPreparedPages($preparedDocument) as $page) {
            foreach ((array) ($page['items'] ?? []) as $row) {
                if (is_array($row)) {
                    $partyRows[] = $row;
                }
            }
        }

        $partyLineTexts = array_values(array_map(function ($row) {
            return is_array($row) ? trim((string) ($row['text'] ?? '')) : '';
        }, $partyRows));
        $supplierLines = [];
        $receiverLines = [];
        $partySectionMode = null;
        $deliveryDeadline = '';
        $documentDate = $this->extractTrendyDeDocumentDateFromLines($partyLineTexts);
        $contactName = '';
        $documentNumber = '';
        $tableStarted = false;
        $headerDeadlineResolved = false;
        $leadingTextDates = $this->resolveTrendyDeHeaderDeadlineFromLeadingLines(
            $this->splitVisibleTextLines($searchableText)
        );
        $positionedHeaderDeadline = $this->extractTrendyDePositionedHeaderDeadline($partyLineTexts);
        $leadingHeaderDeadline = $this->resolveTrendyDeHeaderDeadlineFromLeadingLines($partyLineTexts);

        if ((bool) ($leadingTextDates['resolved'] ?? false) && ($leadingTextDates['value'] ?? '') !== '') {
            $documentDate = trim((string) ($leadingTextDates['document_date'] ?? ''));
            $deliveryDeadline = trim((string) $leadingTextDates['value']);
            $headerDeadlineResolved = true;
        } elseif ($positionedHeaderDeadline !== '') {
            $deliveryDeadline = $positionedHeaderDeadline;
            $headerDeadlineResolved = true;
        } elseif ((bool) ($leadingHeaderDeadline['resolved'] ?? false)) {
            $deliveryDeadline = trim((string) ($leadingHeaderDeadline['value'] ?? ''));
            if ($documentDate === '') {
                $documentDate = trim((string) ($leadingHeaderDeadline['document_date'] ?? ''));
            }
            $headerDeadlineResolved = true;
        }

        foreach ($partyRows as $row) {
            $text = trim((string) ($row['text'] ?? ''));
            $normalized = $this->normalizeKeywordText($text);
            $cells = is_array($row['cells'] ?? null) ? $row['cells'] : [];

            if ($normalized === '') {
                continue;
            }

            if ($this->isTrendyDeTableHeaderLine($normalized) || $this->isTrendyDeItemStartLine($text)) {
                $partySectionMode = null;
                $tableStarted = true;
                continue;
            }

            if ($tableStarted) {
                continue;
            }

            if (str_contains($normalized, 'lieferant') && str_contains($normalized, 'anlieferadresse')) {
                if (str_contains($normalized, 'artikel nr') || str_contains($normalized, 'pos.')) {
                    $partySectionMode = null;
                    continue;
                }

                $partySectionMode = 'combined';
                continue;
            }

            if ($normalized === 'lieferant:') {
                $partySectionMode = 'supplier';
                continue;
            }

            if ($normalized === 'anlieferadresse:') {
                $partySectionMode = 'receiver';
                continue;
            }

            if ($partySectionMode !== null) {
                if (str_starts_with($normalized, 'datum ') || $this->containsTrendyDeDeliveryLabel($text)) {
                    $partySectionMode = null;
                } elseif ($this->isTrendyDeTableOrItemRow($normalized, $text)) {
                    $partySectionMode = null;
                } else {
                    if ($partySectionMode === 'combined') {
                        [$leftText, $rightText] = $this->splitTrendyDeRowByColumns($cells, 220.0);

                        if ($leftText !== '') {
                            $supplierLines[$leftText] = $leftText;
                        }

                        if ($rightText !== '') {
                            $receiverLines[$rightText] = $rightText;
                        }
                    } elseif ($partySectionMode === 'supplier') {
                        $supplierLines[$text] = $text;
                    } elseif ($partySectionMode === 'receiver') {
                        $receiverLines[$text] = $text;
                    }

                    continue;
                }
            }

            if (
                ($documentNumber === '' || $contactName === '')
                && preg_match('/\b([0-9]{2}-[0-9]{3}-[0-9]+)\b\s+(.+)$/u', $text, $matches) === 1
            ) {
                $documentNumber = $documentNumber !== ''
                    ? $documentNumber
                    : trim((string) ($matches[1] ?? ''));
                $contactName = $contactName !== ''
                    ? $contactName
                    : $this->normalizeProfileWhitespace((string) ($matches[2] ?? ''));
            }

            if (!$headerDeadlineResolved && $deliveryDeadline === '' && $this->containsTrendyDeDeliveryLabel($text)) {
                $deliveryDeadline = $this->extractDateAfterTrendyDeDeliveryLabel($text);
            }

            if ($documentDate === '' && str_starts_with($normalized, 'datum ')) {
                $documentDate = $this->extractVisibleDateFromLine($text);
            }

            if ($contactName === '' && preg_match('/person\s+responsible\s+(.+)$/iu', $text, $matches) === 1) {
                $contactName = $this->normalizeProfileWhitespace((string) ($matches[1] ?? ''));
            }

            if ($documentNumber === '' && str_contains($normalized, 'bestellung')) {
                $documentNumber = $this->extractTrendyDeDocumentNumber($text, '');
            }
        }

        if ($contactName === '') {
            $contactName = $this->extractProfileFieldValue($searchableText, 'Person responsible');
        }

        if (!$headerDeadlineResolved && $deliveryDeadline === '') {
            $deliveryDeadline = $this->extractTrendyDeHeaderDeliveryDeadlineFromText($searchableText);
        }

        if ($documentNumber === '') {
            $documentNumber = $this->extractTrendyDeDocumentNumber($searchableText, '');
        }

        $receiverName = '';

        if ($receiverLines !== []) {
            $receiverName = trim((string) reset($receiverLines));
        }

        if ($receiverName === '') {
            $receiverName = $this->extractTrendyDeReceiverFallback($preparedDocument, $searchableText);
        }

        return [
            'supplier_note' => implode(' | ', array_values($supplierLines)),
            'receiver_name' => $receiverName,
            'document_date' => $documentDate,
            'delivery_deadline' => $deliveryDeadline,
            'contact_name' => $contactName,
            'document_number' => $documentNumber,
        ];
    }

    private function extractTrendyDePositionedHeaderDeadline(array $lines): string
    {
        foreach ($lines as $line) {
            $line = trim((string) $line);
            $normalized = $this->normalizeKeywordText($line);

            if ($this->isTrendyDeTableHeaderLine($normalized) || $this->isTrendyDeItemStartLine($line)) {
                break;
            }

            if (!$this->containsTrendyDeDeliveryLabel($line)) {
                continue;
            }

            // A date-only line before a blank Liefertermin label represents
            // Datum in older templates. The reversed coordinate layout we
            // repair here also contains the supplier name before the date.
            if (preg_match('/^\d{1,2}\.\s*\d{1,2}\.\s*\d{2,4}\.?\s+/u', $line) === 1) {
                continue;
            }

            $deliveryDeadline = $this->extractDateForTrendyDeDeliveryLabel($line);

            if ($deliveryDeadline !== '') {
                return $deliveryDeadline;
            }
        }

        return '';
    }

    private function isTrendyDeTableOrItemRow(string $normalizedLine, string $line): bool
    {
        return str_contains($normalizedLine, 'artikel nr')
            || str_contains($normalizedLine, 'pos.')
            || $this->isTrendyDeSummaryLine($normalizedLine)
            || $this->parseTrendyDeCodeAmountRow($line) !== null
            || $this->isTrendyDeItemStartLine($line);
    }

    private function isTrendyDeItemStartLine(string $line): bool
    {
        [, $detectedNextItem] = $this->splitTrendyDeLineIntoContentAndNextItem($line);

        return $detectedNextItem !== null || $this->parseTrendyDeCodeAmountRow($line) !== null;
    }

    private function extractTrendyDeHeaderDeliveryDeadlineFromText(string $searchableText): string
    {
        $leadingHeaderDeadline = $this->resolveTrendyDeHeaderDeadlineFromLeadingLines(
            $this->splitVisibleTextLines($searchableText)
        );

        if ((bool) ($leadingHeaderDeadline['resolved'] ?? false)) {
            return trim((string) ($leadingHeaderDeadline['value'] ?? ''));
        }

        $pendingDeliveryLabel = false;

        foreach ($this->splitVisibleTextLines($searchableText) as $line) {
            $normalized = $this->normalizeKeywordText($line);

            if ($this->isTrendyDeTableHeaderLine($normalized) || $this->isTrendyDeItemStartLine($line)) {
                break;
            }

            if ($pendingDeliveryLabel) {
                $deliveryDeadline = $this->extractVisibleDateFromLine($line);

                if ($deliveryDeadline !== '') {
                    return $deliveryDeadline;
                }
            }

            $pendingDeliveryLabel = false;

            if (!$this->containsTrendyDeDeliveryLabel($line)) {
                continue;
            }

            $deliveryDeadline = $this->extractDateAfterTrendyDeDeliveryLabel($line);

            if ($deliveryDeadline !== '') {
                return $deliveryDeadline;
            }

            $pendingDeliveryLabel = true;
        }

        return '';
    }

    private function extractTrendyDeDocumentDateFromLines(array $lines): string
    {
        $pendingDateLabel = false;

        foreach ($lines as $line) {
            $line = trim((string) $line);

            if ($line === '') {
                continue;
            }

            $normalized = $this->normalizeKeywordText($line);

            if (str_starts_with($normalized, '%pdf-')) {
                continue;
            }

            if (
                $this->isTrendyDeTableHeaderLine($normalized)
                || $this->isTrendyDeItemStartLine($line)
            ) {
                break;
            }

            if ($pendingDateLabel) {
                $documentDate = $this->extractVisibleDateFromLine($line);

                if ($documentDate !== '') {
                    return $documentDate;
                }
            }

            $pendingDateLabel = false;

            if (!str_starts_with($normalized, 'datum')) {
                continue;
            }

            $documentDate = $this->extractTrendyDeDocumentDateFromDatumLine($line);

            if ($documentDate !== '') {
                return $documentDate;
            }

            $pendingDateLabel = true;
        }

        $leadingHeaderDeadline = $this->resolveTrendyDeHeaderDeadlineFromLeadingLines($lines);

        return (bool) ($leadingHeaderDeadline['resolved'] ?? false)
            ? trim((string) ($leadingHeaderDeadline['document_date'] ?? ''))
            : '';
    }

    private function extractTrendyDeDocumentDateFromDatumLine(string $line): string
    {
        $candidate = trim((string) preg_replace('/^\s*datum\b\s*:?\s*/iu', '', $line));

        if ($candidate === '') {
            return '';
        }

        if (preg_match('/\b(?:liefertermin|lieferdatum)\b/iu', $candidate, $matches, PREG_OFFSET_CAPTURE) === 1) {
            $beforeDeliveryLabel = trim(substr($candidate, 0, (int) ($matches[0][1] ?? 0)));
            $documentDate = $this->extractVisibleDateFromLine($beforeDeliveryLabel);

            if ($documentDate !== '') {
                return $documentDate;
            }

            return '';
        }

        return $this->extractVisibleDateFromLine($candidate);
    }

    private function resolveTrendyDeHeaderDeadlineFromLeadingLines(array $lines): array
    {
        $companyIndex = null;
        $leadingLines = [];

        foreach (array_values($lines) as $line) {
            $line = trim((string) $line);

            if ($line === '') {
                continue;
            }

            if (str_starts_with($this->normalizeKeywordText($line), '%pdf-')) {
                continue;
            }

            if (str_contains($this->normalizeKeywordText($line), 'trendy germany gmbh')) {
                $companyIndex = count($leadingLines);
                break;
            }

            $leadingLines[] = $line;

            if (count($leadingLines) >= 8) {
                break;
            }
        }

        if ($companyIndex === null || $companyIndex <= 0) {
            return [
                'resolved' => false,
                'value' => '',
            ];
        }

        $dates = [];

        foreach (array_slice($leadingLines, 0, $companyIndex) as $line) {
            if (preg_match('/^\d{1,2}\.\s*\d{1,2}\.\s*\d{2,4}\.?\s*$/u', trim($line)) !== 1) {
                return [
                    'resolved' => false,
                    'value' => '',
                ];
            }

            if (preg_match_all('/(\d{1,2}\.\s*\d{1,2}\.\s*\d{2,4}\.?)/u', $line, $matches) < 1) {
                continue;
            }

            foreach ($matches[1] ?? [] as $date) {
                $dates[] = trim((string) $date);
            }
        }

        return [
            'resolved' => true,
            'document_date' => (string) ($dates[0] ?? ''),
            'value' => (string) ($dates[1] ?? ''),
        ];
    }

    private function extractTrendyDeReceiverFallback(array $preparedDocument, string $searchableText): string
    {
        foreach ($this->flattenPreparedLines($preparedDocument) as $line) {
            if (preg_match('/\bTrendy\s+d\.?o\.?o\.?\b/iu', $line, $matches) === 1) {
                return $this->normalizeProfileWhitespace((string) ($matches[0] ?? ''));
            }
        }

        if (preg_match('/\bTrendy\s+d\.?o\.?o\.?\b/iu', $searchableText, $matches) === 1) {
            return $this->normalizeProfileWhitespace((string) ($matches[0] ?? ''));
        }

        return '';
    }

    private function extractTrendyDeTotal(array $preparedDocument, string $searchableText): float
    {
        $total = 0.0;

        foreach ($this->flattenPreparedLines($preparedDocument) as $line) {
            $normalized = $this->normalizeKeywordText($line);

            if (!str_contains($normalized, 'total') && !str_contains($normalized, 'gesamtpreis')) {
                continue;
            }

            $amounts = $this->extractGermanAmounts($line, true);

            if ($amounts !== []) {
                $total = (float) ($amounts[0] ?? 0);
            }
        }

        if ($total > 0) {
            return $total;
        }

        if (preg_match('/Total\s*(' . $this->germanAmountPattern() . ')/iu', $searchableText, $matches) === 1) {
            return $this->parseGermanNumber((string) ($matches[1] ?? ''));
        }

        return 0.0;
    }

    private function splitTrendyDeRowByColumns(array $cells, float $rightColumnThreshold): array
    {
        if ($cells === []) {
            return ['', ''];
        }

        $leftParts = [];
        $rightParts = [];

        foreach ($cells as $cell) {
            if (!is_array($cell)) {
                continue;
            }

            $text = trim((string) ($cell['text'] ?? ''));

            if ($text === '') {
                continue;
            }

            if ((float) ($cell['x'] ?? 0) >= $rightColumnThreshold) {
                $rightParts[] = $text;
            } else {
                $leftParts[] = $text;
            }
        }

        return [
            trim(implode(' ', $leftParts)),
            trim(implode(' ', $rightParts)),
        ];
    }

    private function parseGrobItemsFromPages(array $pages): array
    {
        $items = [];
        $currentItem = null;
        $stopParsing = false;

        foreach ($pages as $page) {
            $pageLines = $this->extractPageLines($page);

            if ($pageLines === []) {
                continue;
            }

            if (($items !== [] || is_array($currentItem)) && $this->isGrobAttachmentPageForParsing($pageLines)) {
                break;
            }

            $page['lines'] = $pageLines;

            foreach ($this->prepareGrobPageLinesForParsing($page, is_array($currentItem)) as $line) {
                if ($this->isGrobAttentionMarkerLine($line)) {
                    $stopParsing = true;
                    break;
                }

                $newItem = $this->createGrobParsedItemFromLine($line);

                if ($newItem !== null) {
                    if (is_array($currentItem)) {
                        $items[] = $this->finalizeGrobParsedItem($currentItem);
                    }

                    $currentItem = $newItem;
                    continue;
                }

                if (!is_array($currentItem) || $this->isGrobNonItemNoiseLine($line)) {
                    continue;
                }

                if (
                    trim((string) ($currentItem['unit'] ?? '')) === ''
                    && preg_match('/^[A-Z]{1,5}$/u', $line) === 1
                ) {
                    $currentItem['unit'] = trim($line);
                    continue;
                }

                if (
                    $currentItem['product_code'] === ''
                    && preg_match('/^[A-Z0-9][A-Z0-9.\-\/]{2,}$/iu', $line) === 1
                    && !$this->isGrobKeywordLine($line)
                ) {
                    $currentItem['product_code'] = trim($line);
                    continue;
                }

                if ($this->extractKeywordSegment($line, 'zeichnung') !== null) {
                    $prefix = $this->extractGrobPrefixBeforeKeyword($line, 'zeichnung');

                    if ($prefix !== '') {
                        $currentItem['product_name_lines'][] = $prefix;
                    }

                    $currentItem['product_name_capture_complete'] = true;
                    $currentItem['drawing_reference'] = trim(implode(' | ', array_filter([
                        $currentItem['drawing_reference'],
                        $this->extractKeywordSegment($line, 'zeichnung'),
                    ])));
                    continue;
                }

                $materialHint = $this->extractGrobMaterialHint($line);

                if ($materialHint !== '') {
                    $currentItem['product_name_capture_complete'] = true;
                    $currentItem['material_hint'] = $materialHint;
                    continue;
                }

                if ($this->containsGrobKeyword($line, ['kontierung', 'ref. des.'])) {
                    $currentItem['product_name_capture_complete'] = true;
                    $this->appendGrobItemNoteLine($currentItem, $line);
                    continue;
                }

                if (preg_match('/\bpreiseinheit\b.*?\b([A-Z]{1,5})\b/iu', $line, $matches) === 1) {
                    $currentItem['product_name_capture_complete'] = true;
                    $candidateUnit = trim((string) ($matches[1] ?? ''));

                    if (strcasecmp($candidateUnit, 'PRO') !== 0) {
                        $currentItem['unit'] = $candidateUnit;
                    }

                    continue;
                }

                if ($this->containsGrobKeyword($line, ['bruttopreis'])) {
                    $currentItem['product_name_capture_complete'] = true;
                    continue;
                }

                $nettoSegment = $this->extractKeywordSegment($line, 'nettopreis');

                if ($nettoSegment !== null) {
                    $currentItem['product_name_capture_complete'] = true;
                    $this->populateGrobItemFromNettoLine($currentItem, $nettoSegment);
                    continue;
                }

                if (preg_match('/\bwert\b\h*:?\h*(?:EUR\h+)?(' . $this->germanAmountPattern() . ')/iu', $line, $matches) === 1) {
                    $currentItem['product_name_capture_complete'] = true;
                    $currentItem['line_total'] = $this->parseGermanNumber((string) ($matches[1] ?? ''));
                    $currentItem['line_total_found'] = $currentItem['line_total'] > 0;
                    continue;
                }

                $deliverySegment = $this->extractKeywordSegment($line, 'lieferdatum');

                if ($deliverySegment !== null) {
                    $currentItem['product_name_capture_complete'] = true;
                    $currentItem['delivery_deadline'] = $this->extractVisibleDateFromLine($deliverySegment);

                    if (
                        !($currentItem['line_total_found'] ?? false)
                        && preg_match('/(' . $this->germanAmountPattern() . ')\s+lieferdatum\b/iu', $line, $matches) === 1
                    ) {
                        $currentItem['line_total'] = $this->parseGermanNumber((string) ($matches[1] ?? ''));
                        $currentItem['line_total_found'] = $currentItem['line_total'] > 0;
                    }

                    if (preg_match('/(' . $this->germanAmountPattern(true) . ')\s+([A-Z]{1,5})\b/u', $deliverySegment, $matches) === 1) {
                        if ((float) ($currentItem['quantity'] ?? 0) <= 0) {
                            $currentItem['quantity'] = $this->parseGermanNumber((string) ($matches[1] ?? ''));
                        }

                        if (trim((string) ($currentItem['unit'] ?? '')) === '') {
                            $currentItem['unit'] = trim((string) ($matches[2] ?? ''));
                        }
                    } elseif (
                        (float) ($currentItem['quantity'] ?? 0) <= 0
                        && preg_match('/(' . $this->germanAmountPattern(true) . ')\s+([A-Z]{1,5})\b/u', $line, $matches) === 1
                    ) {
                        $currentItem['quantity'] = $this->parseGermanNumber((string) ($matches[1] ?? ''));

                        if (trim((string) ($currentItem['unit'] ?? '')) === '') {
                            $currentItem['unit'] = trim((string) ($matches[2] ?? ''));
                        }
                    }

                    continue;
                }

                if (
                    ($currentItem['netto_price_found'] ?? false)
                    && !($currentItem['line_total_found'] ?? false)
                    && preg_match('/^' . $this->germanAmountPattern() . '$/u', trim($line)) === 1
                ) {
                    $currentItem['line_total'] = $this->parseGermanNumber(trim($line));
                    $currentItem['line_total_found'] = $currentItem['line_total'] > 0;
                    continue;
                }

                if ($this->isGrobKeywordLine($line)) {
                    $currentItem['product_name_capture_complete'] = true;
                    continue;
                }

                if (!($currentItem['product_name_capture_complete'] ?? false)) {
                    $currentItem['product_name_lines'][] = $line;
                    continue;
                }

                $this->appendGrobItemNoteLine($currentItem, $line);
            }

            if ($stopParsing) {
                break;
            }
        }

        if (is_array($currentItem)) {
            $items[] = $this->finalizeGrobParsedItem($currentItem);
        }

        return array_values(array_filter($items, function ($item) {
            return is_array($item)
                && (((int) ($item['line_number'] ?? 0)) > 0 || trim((string) ($item['product_code'] ?? '')) !== '');
        }));
    }

    private function parseGrobItemsFromText(string $searchableText): array
    {
        $items = [];
        $currentItem = null;

        foreach ($this->splitVisibleTextLines($searchableText) as $line) {
            $newItem = $this->createGrobParsedItemFromLine($line);

            if ($newItem !== null) {
                if (is_array($currentItem)) {
                    $items[] = $this->finalizeGrobParsedItem($currentItem);
                }

                $currentItem = $newItem;
                continue;
            }

            if (!is_array($currentItem) || $this->isGrobNonItemNoiseLine($line)) {
                continue;
            }

            if (
                trim((string) ($currentItem['unit'] ?? '')) === ''
                && preg_match('/^[A-Z]{1,5}$/u', $line) === 1
            ) {
                $currentItem['unit'] = trim($line);
                continue;
            }

            if (
                $currentItem['product_code'] === ''
                && preg_match('/^[A-Z0-9][A-Z0-9.\-\/]{2,}$/iu', $line) === 1
                && !$this->isGrobKeywordLine($line)
            ) {
                $currentItem['product_code'] = trim($line);
                continue;
            }

            if ($this->extractKeywordSegment($line, 'zeichnung') !== null) {
                $prefix = $this->extractGrobPrefixBeforeKeyword($line, 'zeichnung');

                if ($prefix !== '') {
                    $currentItem['product_name_lines'][] = $prefix;
                }

                $currentItem['product_name_capture_complete'] = true;
                $currentItem['drawing_reference'] = trim(implode(' | ', array_filter([
                    $currentItem['drawing_reference'],
                    $this->extractKeywordSegment($line, 'zeichnung'),
                ])));
                continue;
            }

            $materialHint = $this->extractGrobMaterialHint($line);

            if ($materialHint !== '') {
                $currentItem['product_name_capture_complete'] = true;
                $currentItem['material_hint'] = $materialHint;
                continue;
            }

            if ($this->containsGrobKeyword($line, ['kontierung', 'ref. des.'])) {
                $currentItem['product_name_capture_complete'] = true;
                $this->appendGrobItemNoteLine($currentItem, $line);
                continue;
            }

            if (preg_match('/\bpreiseinheit\b.*?\b([A-Z]{1,5})\b/iu', $line, $matches) === 1) {
                $currentItem['product_name_capture_complete'] = true;
                $candidateUnit = trim((string) ($matches[1] ?? ''));

                if (strcasecmp($candidateUnit, 'PRO') !== 0) {
                    $currentItem['unit'] = $candidateUnit;
                }

                continue;
            }

            if ($this->containsGrobKeyword($line, ['bruttopreis'])) {
                $currentItem['product_name_capture_complete'] = true;
                continue;
            }

            $nettoSegment = $this->extractKeywordSegment($line, 'nettopreis');

            if ($nettoSegment !== null) {
                $currentItem['product_name_capture_complete'] = true;
                $this->populateGrobItemFromNettoLine($currentItem, $nettoSegment);
                continue;
            }

            if (preg_match('/\bwert\b\h*:?\h*(?:EUR\h+)?(' . $this->germanAmountPattern() . ')/iu', $line, $matches) === 1) {
                $currentItem['product_name_capture_complete'] = true;
                $currentItem['line_total'] = $this->parseGermanNumber((string) ($matches[1] ?? ''));
                $currentItem['line_total_found'] = $currentItem['line_total'] > 0;
                continue;
            }

            $deliverySegment = $this->extractKeywordSegment($line, 'lieferdatum');

            if ($deliverySegment !== null) {
                $currentItem['product_name_capture_complete'] = true;
                $currentItem['delivery_deadline'] = $this->extractVisibleDateFromLine($deliverySegment);

                if (
                    !($currentItem['line_total_found'] ?? false)
                    && preg_match('/(' . $this->germanAmountPattern() . ')\s+lieferdatum\b/iu', $line, $matches) === 1
                ) {
                    $currentItem['line_total'] = $this->parseGermanNumber((string) ($matches[1] ?? ''));
                    $currentItem['line_total_found'] = $currentItem['line_total'] > 0;
                }

                if (preg_match('/(' . $this->germanAmountPattern(true) . ')\s+([A-Z]{1,5})\b/u', $deliverySegment, $matches) === 1) {
                    if ((float) ($currentItem['quantity'] ?? 0) <= 0) {
                        $currentItem['quantity'] = $this->parseGermanNumber((string) ($matches[1] ?? ''));
                    }

                    if (trim((string) ($currentItem['unit'] ?? '')) === '') {
                        $currentItem['unit'] = trim((string) ($matches[2] ?? ''));
                    }
                } elseif (
                    (float) ($currentItem['quantity'] ?? 0) <= 0
                    && preg_match('/(' . $this->germanAmountPattern(true) . ')\s+([A-Z]{1,5})\b/u', $line, $matches) === 1
                ) {
                    $currentItem['quantity'] = $this->parseGermanNumber((string) ($matches[1] ?? ''));

                    if (trim((string) ($currentItem['unit'] ?? '')) === '') {
                        $currentItem['unit'] = trim((string) ($matches[2] ?? ''));
                    }
                }

                continue;
            }

            if (
                ($currentItem['netto_price_found'] ?? false)
                && !($currentItem['line_total_found'] ?? false)
                && preg_match('/^' . $this->germanAmountPattern() . '$/u', trim($line)) === 1
            ) {
                $currentItem['line_total'] = $this->parseGermanNumber(trim($line));
                $currentItem['line_total_found'] = $currentItem['line_total'] > 0;
                continue;
            }

            if ($this->isGrobKeywordLine($line)) {
                $currentItem['product_name_capture_complete'] = true;
                continue;
            }

            if (!($currentItem['product_name_capture_complete'] ?? false)) {
                $currentItem['product_name_lines'][] = $line;
                continue;
            }

            $this->appendGrobItemNoteLine($currentItem, $line);
        }

        if (is_array($currentItem)) {
            $items[] = $this->finalizeGrobParsedItem($currentItem);
        }

        return array_values(array_filter($items, function ($item) {
            return is_array($item)
                && (((int) ($item['line_number'] ?? 0)) > 0 || trim((string) ($item['product_code'] ?? '')) !== '');
        }));
    }

    private function finalizeGrobParsedItem(array $item): array
    {
        $productNameLines = array_values(array_filter(array_map(function ($line) {
            return $this->stripGrobProductNameUnitPrefix((string) $line);
        }, $item['product_name_lines'] ?? [])));

        $item['product_name'] = $this->normalizeScannedProductName(
            trim(implode(' ', $productNameLines))
        );
        $item['note'] = implode(' | ', array_values(array_unique(array_filter($item['note_lines'] ?? []))));
        unset($item['product_name_lines']);
        unset($item['note_lines']);
        unset($item['product_name_capture_complete']);

        if (!($item['netto_price_found'] ?? false)) {
            $item['unit_price'] = 0.0;
            $item['line_total'] = ($item['line_total_found'] ?? false) ? (float) ($item['line_total'] ?? 0) : 0.0;
            $item['warnings'][] = 'NettoPreis nije pronadjen u GROB dokumentu.';
        } elseif (!($item['line_total_found'] ?? false)) {
            $item['line_total'] = 0.0;
            $item['warnings'][] = 'Wert za GROB stavku nije pronadjen uz NettoPreis.';
        }

        if (trim((string) ($item['unit'] ?? '')) !== '') {
            $item['unit'] = $this->normalizeScannedUnit((string) $item['unit']);
        }

        return $item;
    }

    private function stripGrobProductNameUnitPrefix(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        return trim((string) (preg_replace('/^(?:ST|STK|STUECK|STUCK|STU|PCS|PIECE|KO)\s+(?=\S)/iu', '', $value) ?? $value));
    }

    private function createGrobParsedItemFromLine(string $line): ?array
    {
        $candidate = $this->extractGrobItemStartCandidate($line);

        if (preg_match('/^(\d{1,4})\s+(\d{5,10})\s+(' . $this->germanAmountPattern(true) . ')\s+([A-Z]{1,5})\s*(.*)$/iu', $candidate, $matches) === 1) {
            return $this->initializeGrobParsedItem(
                (int) ($matches[1] ?? 0),
                trim((string) ($matches[2] ?? '')),
                $this->parseGermanNumber((string) ($matches[3] ?? '')),
                trim((string) ($matches[4] ?? '')),
                trim((string) ($matches[5] ?? ''))
            );
        }

        if (preg_match('/^(\d{1,4})\s+(\d{5,10})\s+(' . $this->germanAmountPattern(true) . ')\s*$/iu', $candidate, $matches) === 1) {
            return $this->initializeGrobParsedItem(
                (int) ($matches[1] ?? 0),
                trim((string) ($matches[2] ?? '')),
                $this->parseGermanNumber((string) ($matches[3] ?? '')),
                '',
                ''
            );
        }

        if (preg_match('/^pos(?:ition)?\.?\s*([0-9]+)\b(?:\s+([A-Z0-9.\-\/]+))?/iu', $candidate, $matches) === 1) {
            return $this->initializeGrobParsedItem(
                (int) ($matches[1] ?? 0),
                trim((string) ($matches[2] ?? '')),
                0.0,
                '',
                ''
            );
        }

        return null;
    }

    private function initializeGrobParsedItem(int $lineNumber, string $productCode, float $quantity, string $unit, string $productName): array
    {
        return [
            'line_number' => $lineNumber,
            'product_code' => $productCode,
            'quantity' => $quantity,
            'unit' => $unit,
            'product_name_lines' => $productName !== '' ? [$productName] : [],
            'note_lines' => [],
            'product_name_capture_complete' => false,
            'drawing_reference' => '',
            'material_hint' => '',
            'delivery_deadline' => '',
            'unit_price' => 0.0,
            'line_total' => 0.0,
            'line_total_found' => false,
            'netto_price_found' => false,
            'warnings' => [],
        ];
    }

    private function populateGrobItemFromNettoLine(array &$item, string $line): void
    {
        $amounts = $this->extractGermanAmounts($line);

        if ($amounts !== []) {
            $item['unit_price'] = $amounts[0];
            $item['netto_price_found'] = $item['unit_price'] > 0;
        }

        $lineTotal = $this->extractGrobNettoLineTotal($line);

        if ($lineTotal > 0) {
            $item['line_total'] = $lineTotal;
            $item['line_total_found'] = true;
        }

        if (
            trim((string) ($item['unit'] ?? '')) === ''
            && preg_match('/^nettopreis\b.*?\beur\s*([A-Z]{1,5})\b/iu', $line, $matches) === 1
        ) {
            $item['unit'] = trim((string) ($matches[1] ?? ''));
        }
    }

    private function extractGrobNettoLineTotal(string $line): float
    {
        $normalized = trim((string) (preg_replace('/\s+/u', ' ', $line) ?? $line));

        if ($normalized === '') {
            return 0.0;
        }

        if (
            preg_match(
                '/^nettopreis\b.*?\beur(?:\s*[A-Z]{1,5})?\b\s+1\s+(' . $this->germanAmountPattern() . ')\b/iu',
                $normalized,
                $matches
            ) === 1
        ) {
            return $this->parseGermanNumber((string) ($matches[1] ?? ''));
        }

        if (preg_match_all('/' . $this->germanAmountPattern() . '/u', $normalized, $matches) < 2 || empty($matches[0])) {
            return 0.0;
        }

        return $this->parseGermanNumber((string) end($matches[0]));
    }

    private function prepareGrobPageLinesForParsing(array $page, bool $hasOpenItem): array
    {
        $lines = $this->extractPageLines($page);

        if ($lines === []) {
            return [];
        }

        $attentionMarkerIndex = $this->findGrobAttentionMarkerLineIndex($lines);

        if ($attentionMarkerIndex !== null) {
            $lines = array_slice($lines, 0, $attentionMarkerIndex);
        }

        if ($lines === []) {
            return [];
        }

        $startIndex = 0;

        foreach ($lines as $index => $line) {
            if ($hasOpenItem) {
                if (!$this->isGrobNonItemNoiseLine($line)) {
                    $startIndex = $index;
                    break;
                }

                continue;
            }

            if ($this->createGrobParsedItemFromLine($line) !== null) {
                $startIndex = $index;
                break;
            }
        }

        $lines = array_slice($lines, $startIndex);

        while (!empty($lines) && $this->isGrobNonItemNoiseLine((string) end($lines))) {
            array_pop($lines);
        }

        return array_values($lines);
    }

    private function extractPageLines(array $page): array
    {
        $lines = is_array($page['lines'] ?? null)
            ? $page['lines']
            : $this->splitVisibleTextLines((string) ($page['text'] ?? ''));

        return array_values(array_filter(array_map(function ($line) {
            return trim((string) $line);
        }, $lines)));
    }

    private function findGrobAttentionMarkerLineIndex(array $lines): ?int
    {
        $lineCount = count($lines);

        for ($index = 0; $index < $lineCount; $index++) {
            $line = trim((string) ($lines[$index] ?? ''));

            if ($this->isGrobAttentionMarkerLine($line)) {
                return $index;
            }

            $nextLine = trim((string) ($lines[$index + 1] ?? ''));
            $context = trim($line . ' ' . $nextLine);

            if ($nextLine !== '' && $this->isGrobAttentionMarkerLine($context)) {
                return $index + 1;
            }
        }

        return null;
    }

    private function isGrobAttentionMarkerLine(string $line): bool
    {
        return $this->normalizeKeywordText($line) !== ''
            && str_contains($this->normalizeKeywordText($line), 'achtung')
            && preg_match('/\*{10,}/u', $line) === 1;
    }

    private function isGrobAttachmentPageForParsing(array $lines): bool
    {
        $joined = $this->normalizeKeywordText(implode("\n", array_filter($lines)));

        return $joined !== ''
            && str_contains($joined, 'warenbegleitschein')
            && (str_contains($joined, 'grob-identnr') || str_contains($joined, 'lieferant'));
    }

    private function isGrobNonItemNoiseLine(string $line): bool
    {
        $normalized = $this->normalizeKeywordText($line);

        if ($normalized === '') {
            return true;
        }

        if (preg_match('/^w.+hrung\b/u', $normalized) === 1) {
            return true;
        }

        if (preg_match('/^\d{2,6}\s+[a-z][a-z\s.\-]+$/u', $normalized) === 1) {
            return true;
        }

        return preg_match(
            '/^(?:grob-werke(?:\s+gmbh\s*&\s*co\.\s*kg)?|gmbh\s*&\s*co\.\s*kg|bestellung|bestell-nr\.:|trendy d\.o\.o\.|mehmeda spahe\b|bosnien[- ]herz|bosnien\s+und\s+herzegowina\s*$|seite\s+\d+\s+von\s+\d+|pos\b|beschreibung\b|menge\b|mengeneinheit\b|wahrung\b|preis\b|_{10,}|\*{20,}|liefer\.-nr\.|kunden-nr\.|zahlungsbed\.|sachb\.\/tel\.|ekg:|bitte weisen sie|lieferant\b|grob-identnr\.:|material:|banf:)/iu',
            $normalized
        ) === 1;
    }

    private function isGrobKeywordLine(string $line): bool
    {
        $normalized = $this->normalizeKeywordText($line);

        return preg_match(
            '/^(?:bruttopreis|nettopreis|wert|preiseinheit|preis|pro|lieferdatum|ruesten\/termin abs\.?|vertrag\b|beschichtung\b|gesamtbetrag|nettowert|seite\b|summe\b|mwst\b|achtung\b|attention\b)/iu',
            $normalized
        ) === 1;
    }

    private function appendGrobItemNoteLine(array &$item, string $line): void
    {
        $trimmedLine = trim($line);

        if ($trimmedLine === '' || $this->isGrobNonItemNoiseLine($trimmedLine)) {
            return;
        }

        $item['note_lines'][] = $trimmedLine;
    }

    private function extractGrobItemStartCandidate(string $line): string
    {
        $trimmed = trim($line);

        if ($trimmed === '') {
            return '';
        }

        if (
            preg_match(
                '/(?:^|_{5,}\s*|\s+)(\d{1,4}\s+\d{5,10}\s+' . $this->germanAmountPattern(true) . '(?:\s+[A-Z]{1,5})?(?:\s+.*)?)$/iu',
                $trimmed,
                $matches
            ) === 1
        ) {
            return trim((string) ($matches[1] ?? $trimmed));
        }

        return $trimmed;
    }

    private function extractKeywordSegment(string $line, string $keyword): ?string
    {
        if (preg_match('/\b' . preg_quote($keyword, '/') . '\b.*$/iu', $line, $matches) === 1) {
            return trim((string) ($matches[0] ?? ''));
        }

        return null;
    }

    private function containsGrobKeyword(string $line, array $keywords): bool
    {
        foreach ($keywords as $keyword) {
            if (stripos($line, $keyword) !== false) {
                return true;
            }
        }

        return false;
    }

    private function extractGrobPrefixBeforeKeyword(string $line, string $keyword): string
    {
        $parts = preg_split('/\b' . preg_quote($keyword, '/') . '\b/iu', $line, 2);

        if (!is_array($parts) || count($parts) < 2) {
            return '';
        }

        return trim((string) ($parts[0] ?? ''));
    }

    private function extractGrobMaterialHint(string $line): string
    {
        if (preg_match('/werkstoff\s*:\s*(.+)$/iu', $line, $matches) !== 1) {
            return '';
        }

        $material = trim((string) ($matches[1] ?? ''));
        $material = preg_split('/\b(?:beschichtung|bruttopreis|nettopreis|r[[:alpha:]]+sten\/termin abs\.?|lieferdatum|wert|zeichnung)\b/iu', $material)[0] ?? $material;

        return trim($material);
    }

    private function extractGermanAmounts(string $value, bool $preserveZeroValues = false): array
    {
        if (preg_match_all('/' . $this->germanAmountPattern() . '/u', $value, $matches) < 1) {
            return [];
        }

        $amounts = array_map(function ($amount) {
            return $this->parseGermanNumber((string) $amount);
        }, $matches[0] ?? []);

        if ($preserveZeroValues) {
            return array_values($amounts);
        }

        return array_values(array_filter($amounts, function ($amount) {
            return $amount > 0;
        }));
    }

    private function germanAmountPattern(bool $fractionOptional = false): string
    {
        $fractionPattern = $fractionOptional
            ? '(?:,\h*\d+)?'
            : ',\h*\d+';

        return '-?(?:\d{1,3}(?:\h*[.\h]\h*\d{3})+|\d+)' . $fractionPattern;
    }

    private function compactGermanAmountPattern(): string
    {
        return '-?(?:\d{1,3}(?:\h*[.\h]\h*\d{3})+|\d+),\h*\d{2}';
    }

    private function extractLastGermanAmountAfterLabels(string $value, array $labels): float
    {
        $amount = 0.0;

        foreach ($labels as $label) {
            $pattern = '/' . preg_quote($label, '/') . '[^0-9-]{0,40}(' . $this->germanAmountPattern() . ')/iu';

            if (preg_match_all($pattern, $value, $matches) < 1 || empty($matches[1])) {
                continue;
            }

            $lastMatch = (string) end($matches[1]);
            $parsed = $this->parseGermanNumber($lastMatch);

            if ($parsed > 0) {
                $amount = $parsed;
            }
        }

        return $amount;
    }

    private function extractVisibleDateFromLine(string $value): string
    {
        if (preg_match('/(\d{1,2}\.\s*\d{1,2}\.\s*\d{2,4}\.?)/u', $value, $matches) === 1) {
            return trim((string) ($matches[1] ?? ''));
        }

        return '';
    }

    private function containsTrendyDeDeliveryLabel(string $value): bool
    {
        $normalized = $this->normalizeKeywordText($value);

        return str_contains($normalized, 'liefertermin')
            // Some Trendy Germany digital PDFs lose the second "e" while
            // their positioned text rows are assembled.
            || str_contains($normalized, 'liferetermin')
            || str_contains($normalized, 'lieferdatum');
    }

    private function extractDateForTrendyDeDeliveryLabel(string $value): string
    {
        return $this->extractDateForProfileLabel($value, 'Liefertermin')
            ?: $this->extractDateForProfileLabel($value, 'Liferetermin')
            ?: $this->extractDateForProfileLabel($value, 'Lieferdatum');
    }

    private function extractDateAfterTrendyDeDeliveryLabel(string $value): string
    {
        return $this->extractDateAfterProfileLabel($value, 'Liefertermin')
            ?: $this->extractDateAfterProfileLabel($value, 'Liferetermin')
            ?: $this->extractDateAfterProfileLabel($value, 'Lieferdatum');
    }

    private function extractDateAfterProfileLabel(string $value, string $label): string
    {
        $labelPattern = preg_quote($label, '/');

        if (preg_match('/\b' . $labelPattern . '\b\s*:?\s*(.*)$/iu', $value, $matches) !== 1) {
            return '';
        }

        return $this->extractVisibleDateFromLine(trim((string) ($matches[1] ?? '')));
    }

    private function extractDateForProfileLabel(string $value, string $label): string
    {
        $labelPattern = preg_quote($label, '/');

        if (preg_match('/^(.*?)\b' . $labelPattern . '\b\s*:?\s*(.*)$/iu', $value, $matches) === 1) {
            $beforeLabel = trim((string) ($matches[1] ?? ''));
            $afterLabel = trim((string) ($matches[2] ?? ''));
            $dateAfterLabel = $this->extractVisibleDateFromLine($afterLabel);

            if ($dateAfterLabel !== '') {
                return $dateAfterLabel;
            }

            if (
                $beforeLabel !== ''
                && !str_contains($this->normalizeKeywordText($beforeLabel), 'datum')
                && preg_match_all('/(\d{1,2}\.\s*\d{1,2}\.\s*\d{2,4}\.?)/u', $beforeLabel, $beforeMatches) >= 1
            ) {
                $datesBeforeLabel = array_values(array_filter(array_map('trim', $beforeMatches[1] ?? [])));

                return (string) end($datesBeforeLabel);
            }
        }

        return '';
    }

    private function parseGermanNumber(string $value): float
    {
        $value = trim($value);

        if ($value === '') {
            return 0.0;
        }

        $normalized = preg_replace('/[^\d,.\-]/u', '', $value) ?? $value;
        $hasComma = str_contains($normalized, ',');
        $hasDot = str_contains($normalized, '.');

        if ($hasComma && $hasDot) {
            if (strrpos($normalized, ',') > strrpos($normalized, '.')) {
                $normalized = str_replace('.', '', $normalized);
                $normalized = str_replace(',', '.', $normalized);
            } else {
                $normalized = str_replace(',', '', $normalized);
            }
        } elseif ($hasComma) {
            $normalized = str_replace('.', '', $normalized);
            $normalized = str_replace(',', '.', $normalized);
        } elseif (substr_count($normalized, '.') > 1) {
            $normalized = str_replace('.', '', $normalized);
        }

        return round((float) $normalized, 4);
    }

    private function normalizeScannedUnit(string $unit): string
    {
        $unit = strtoupper(trim($unit));

        if ($unit === '') {
            return '';
        }

        return match ($unit) {
            'ST', 'STK', 'STUECK', 'STUCK', 'STU', 'PCS', 'PIECE' => strtoupper((string) config('ai-order-scan.default_unit', 'KO')),
            default => $unit,
        };
    }

    private function normalizeScannedProductCode(string $value): string
    {
        $parts = $this->extractEmbeddedProductCodeParts($value);

        if (($parts['product_code'] ?? '') !== '') {
            return (string) $parts['product_code'];
        }

        $value = Utf8Sanitizer::clean($value);
        $value = trim((string) (preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value)));
        $value = preg_replace('/\s*([._\-\/])\s*/u', '$1', $value) ?? $value;

        if ($value === '') {
            return '';
        }

        if (preg_match('/^(\d+)(?:[.,]0+)$/u', $value, $matches) === 1) {
            return (string) ($matches[1] ?? '');
        }

        return $value;
    }

    private function normalizeScannedProductName(string $value): string
    {
        $value = Utf8Sanitizer::repairGermanUmlautSpacing(Utf8Sanitizer::clean($value));
        $normalized = trim((string) (preg_replace('/\s+/u', ' ', $value) ?? $value));

        if ($normalized === '') {
            return '';
        }

        $normalized = preg_replace('/(?<=[\p{L}\p{N}\/])\s*-\s*(?=[\p{L}\p{N}\/])/u', '-', $normalized) ?? $normalized;
        $normalized = preg_replace('/(?<=[\p{L}\p{N}])\s*\/\s*(?=[\p{L}\p{N}])/u', '/', $normalized) ?? $normalized;
        $normalized = $this->deduplicateRepeatedProductNameSegments($normalized);

        return trim((string) (preg_replace('/\s+/u', ' ', $normalized) ?? $normalized));
    }

    private function deduplicateRepeatedProductNameSegments(string $value): string
    {
        $tokens = preg_split('/\s+/u', trim($value)) ?: [];
        $tokens = array_values(array_filter($tokens, fn ($token) => trim((string) $token) !== ''));

        if (count($tokens) < 2) {
            return trim($value);
        }

        $changed = true;

        while ($changed) {
            $changed = false;
            $tokenCount = count($tokens);

            for ($length = (int) floor($tokenCount / 2); $length >= 1; $length--) {
                for ($offset = 0; $offset + ($length * 2) <= $tokenCount; $offset++) {
                    $left = array_slice($tokens, $offset, $length);
                    $right = array_slice($tokens, $offset + $length, $length);

                    if (!$this->productNameTokenSegmentsMatch($left, $right)) {
                        continue;
                    }

                    array_splice($tokens, $offset + $length, $length);
                    $changed = true;
                    break 2;
                }
            }
        }

        return trim(implode(' ', $tokens));
    }

    private function productNameTokenSegmentsMatch(array $left, array $right): bool
    {
        if ($left === [] || count($left) !== count($right)) {
            return false;
        }

        if (count($left) === 1 && mb_strlen((string) ($left[0] ?? '')) < 4) {
            return false;
        }

        return $this->normalizeProductNameSegmentKey($left) === $this->normalizeProductNameSegmentKey($right);
    }

    private function normalizeProductNameSegmentKey(array $tokens): string
    {
        $value = strtoupper(Str::ascii(implode(' ', array_map('strval', $tokens))));

        return preg_replace('/[^A-Z0-9]+/', '', $value) ?? '';
    }

    private function extractEmbeddedProductCodeParts(string $value): array
    {
        $value = Utf8Sanitizer::clean($value);
        $value = trim((string) (preg_replace('/\s+/u', ' ', $value) ?? $value));

        if ($value === '') {
            return [
                'product_code' => '',
                'quantity' => 0.0,
                'unit' => '',
            ];
        }

        $productCodePattern = '(?:[A-Za-z]{1,6}\s+\d{1,4}\s+\d{1,6}|[A-Z0-9.\-\/]+)';

        if (preg_match('/^(' . $productCodePattern . ')\s+(' . $this->germanAmountPattern(true) . ')\s+([A-Z]{1,5})$/iu', $value, $matches) === 1) {
            return [
                'product_code' => trim((string) ($matches[1] ?? '')),
                'quantity' => $this->parseGermanNumber((string) ($matches[2] ?? '')),
                'unit' => trim((string) ($matches[3] ?? '')),
            ];
        }

        return [
            'product_code' => '',
            'quantity' => 0.0,
            'unit' => '',
        ];
    }

    private function resolveGrobCustomerName(string $searchableText): string
    {
        $customerName = $this->extractFieldValue($searchableText, [
            '/\b(Trendy\s+d\.o\.o\.)\b/iu',
            '/\b(Trendy\s+doo)\b/iu',
            '/\b(Trendy\s+Germany\s+GmbH)\b/iu',
        ]);

        if ($customerName !== '') {
            return $customerName;
        }

        return trim((string) data_get(config('ai-order-scan.profiles'), 'grob.default_customer_name', ''));
    }

    private function extractGrobRequesterCode(string $searchableText): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $searchableText);
        $lines = preg_split('/\n+/u', $normalized) ?: [];

        foreach ($lines as $line) {
            if (preg_match('/\bEkg\s*:?[ \t]*(.*)$/iu', (string) $line, $matches) !== 1) {
                continue;
            }

            $candidate = $this->extractGrobRequesterCodeCandidate((string) ($matches[1] ?? ''));

            if ($candidate !== '') {
                return $candidate;
            }
        }

        if (preg_match('/\bEkg\s*:?/iu', $normalized, $marker, PREG_OFFSET_CAPTURE) !== 1) {
            return '';
        }

        $offset = (int) (($marker[0][1] ?? 0) + strlen((string) ($marker[0][0] ?? '')));
        $window = substr($normalized, $offset, 900);
        $window = preg_split('/\b(?:Pos\s+Beschreibung|Wert\s+_{5,}|Bestell-Nr\.)\b/iu', $window, 2)[0] ?? $window;

        return $this->extractGrobRequesterCodeCandidate((string) $window);
    }

    private function extractGrobExternalDocumentDate(string $searchableText): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $searchableText);
        $patterns = [
            '/\bBestell[\s-]*Dat\.?\s*:?\s*([0-9]{1,2}\.\s*[0-9]{1,2}\.\s*[0-9]{2,4}\.?)/iu',
            '/\bBestelldatum\s*:?\s*([0-9]{1,2}\.\s*[0-9]{1,2}\.\s*[0-9]{2,4}\.?)/iu',
            '/\bBestell\s*Datum\s*:?\s*([0-9]{1,2}\.\s*[0-9]{1,2}\.\s*[0-9]{2,4}\.?)/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $normalized, $matches) === 1) {
                return $this->extractVisibleDateFromLine((string) ($matches[1] ?? ''));
            }
        }

        return '';
    }

    private function extractGrobRequesterCodeCandidate(string $value): string
    {
        if (preg_match_all('/\b0*[0-9]{1,3}\b/u', $value, $matches) < 1) {
            return '';
        }

        foreach ($matches[0] as $candidate) {
            $candidate = trim((string) $candidate);

            if ($candidate !== '') {
                return $candidate;
            }
        }

        return '';
    }

    private function resolveGrobConfidence(array $items, string $documentNumber, string $supplierName): float
    {
        $confidence = 0.82;

        if ($items !== []) {
            $confidence += 0.08;
        }

        if ($documentNumber !== '') {
            $confidence += 0.04;
        }

        if ($supplierName !== '') {
            $confidence += 0.03;
        }

        return min(0.99, $confidence);
    }

    private function resolveTrendyDeConfidence(array $items, string $documentNumber, string $receiverName): float
    {
        $confidence = 0.88;

        if ($items !== []) {
            $confidence += 0.05;
        }

        if ($documentNumber !== '') {
            $confidence += 0.03;
        }

        if ($receiverName !== '') {
            $confidence += 0.02;
        }

        return min(0.99, $confidence);
    }

    private function extractCurrency(string $searchableText): string
    {
        if (preg_match('/\b(EUR|BAM|KM|USD|CHF|GBP)\b/u', $searchableText, $matches) === 1) {
            return trim((string) ($matches[1] ?? ''));
        }

        return '';
    }

    private function extractFieldValue(string $text, array $patterns): string
    {
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $matches) === 1) {
                return Utf8Sanitizer::clean(trim((string) ($matches[1] ?? '')));
            }
        }

        return '';
    }

    private function extractTrendyDeDocumentNumber(string $searchableText, string $fileName): string
    {
        foreach ([$searchableText, $fileName] as $source) {
            if (preg_match('/Bestellung[\s_:-]*([0-9]{2}-[0-9]{3}-[0-9]+)/i', $source, $matches) === 1) {
                return trim((string) ($matches[1] ?? ''));
            }
        }

        return '';
    }

    private function extractProfileFieldValue(string $searchableText, string $fieldLabel): string
    {
        $pattern = '/' . preg_quote($fieldLabel, '/') . '\s*:?\s*([^\r\n]+)/i';

        if (preg_match($pattern, $searchableText, $matches) === 1) {
            return $this->normalizeProfileWhitespace((string) ($matches[1] ?? ''));
        }

        return '';
    }

    private function extractProfileSectionText(string $searchableText, string $startPattern, array $endPatterns): string
    {
        if (preg_match($startPattern, $searchableText, $startMatch, PREG_OFFSET_CAPTURE) !== 1) {
            return '';
        }

        $startOffset = (int) ($startMatch[0][1] ?? 0);
        $section = substr($searchableText, $startOffset);
        $endOffset = strlen($section);

        foreach ($endPatterns as $pattern) {
            if (preg_match($pattern, $section, $endMatch, PREG_OFFSET_CAPTURE) === 1) {
                $candidateOffset = (int) ($endMatch[0][1] ?? $endOffset);

                if ($candidateOffset > 0 && $candidateOffset < $endOffset) {
                    $endOffset = $candidateOffset;
                }
            }
        }

        $section = substr($section, 0, $endOffset);
        $section = preg_replace($startPattern, '', $section, 1) ?? $section;

        return $this->normalizeProfileWhitespace($section);
    }

    private function normalizeProfileWhitespace(string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $lines = preg_split('/\n+/u', $value) ?: [];
        $lines = array_values(array_filter(array_map(function ($line) {
            $line = preg_replace('/\s+/', ' ', trim((string) $line)) ?? trim((string) $line);

            return trim((string) $line);
        }, $lines)));

        return implode(' | ', $lines);
    }

    private function splitVisibleTextLines(string $value): array
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $lines = preg_split('/\n+/u', $value) ?: [];

        return array_values(array_filter(array_map(function ($line) {
            $line = trim((string) (preg_replace('/\s+/u', ' ', (string) $line) ?? $line));

            return $line;
        }, $lines)));
    }

    private function resolveTrendyDeSupplierName(string $searchableText, string $fallback = ''): string
    {
        // In Trendy DE orders the operative supplier is the value in the
        // header block between the NOVI TRAVNIK address line and "Datum".
        // Preserve the visible subject spelling: both "Trendy Germany-12"
        // and "Trendy Germany GmbH-52" are valid, distinct values.
        $positionedSupplierName = $this->extractTrendyDeHeaderSupplierName($searchableText);
        if ($positionedSupplierName !== '') {
            return $positionedSupplierName;
        }

        $supplierNumber = $this->extractTrendyDeSupplierNumber($searchableText);

        if ($supplierNumber !== '') {
            return self::TRENDY_DE_PARTY_NAME . '-' . $supplierNumber;
        }

        $fallbackName = $this->normalizeTrendyDeSupplierName($fallback);

        return $fallbackName !== '' ? $fallbackName : self::TRENDY_DE_PARTY_NAME;
    }

    private function extractTrendyDeHeaderSupplierName(string $searchableText): string
    {
        $insideHeaderSupplierBlock = false;

        foreach ($this->splitVisibleTextLines($searchableText) as $line) {
            if (!$insideHeaderSupplierBlock) {
                if (preg_match('/\b72290\s+NOVI\s+TRAVNIK\b/iu', $line) === 1) {
                    $insideHeaderSupplierBlock = true;
                }

                continue;
            }

            if (preg_match('/\bDatum\b/iu', $line) === 1) {
                break;
            }

            if (preg_match('/\b(Trendy\s+Germany(?:\s+GmbH)?\s*-\s*\d+)\b/iu', $line, $matches) !== 1) {
                continue;
            }

            $supplierName = $this->normalizeProfileWhitespace((string) ($matches[1] ?? ''));

            return preg_replace('/\s*-\s*/u', '-', $supplierName) ?? $supplierName;
        }

        return '';
    }

    private function extractTrendyDeSupplierNumber(string $searchableText): string
    {
        foreach ($this->splitVisibleTextLines($searchableText) as $line) {
            if (preg_match('/\bTrendy\s+Germany\s+GmbH\s*-\s*(\d+)\b/iu', $line, $matches) === 1) {
                return $this->normalizeTrendyDeSupplierNumber((string) ($matches[1] ?? ''));
            }

            if (preg_match('/\bTrendy\s+Germany\s*-\s*(\d+)\b/iu', $line, $matches) === 1) {
                return $this->normalizeTrendyDeSupplierNumber((string) ($matches[1] ?? ''));
            }

            if (preg_match('/\bTrendy\s+Germany\s+(?!GmbH\b)(\d+)\b/iu', $line, $matches) === 1) {
                return $this->normalizeTrendyDeSupplierNumber((string) ($matches[1] ?? ''));
            }
        }

        return '';
    }

    private function normalizeTrendyDeSupplierName(string $value): string
    {
        $value = $this->normalizeProfileWhitespace($value);

        if ($value === '' || preg_match('/\bTrendy\s+Germany\b/iu', $value) !== 1) {
            return '';
        }

        if (preg_match('/\b(Trendy\s+Germany(?:\s+GmbH)?)\s*-\s*(\d+)\b/iu', $value, $matches) === 1) {
            $prefix = $this->normalizeProfileWhitespace((string) ($matches[1] ?? ''));

            return $prefix . '-' . $this->normalizeTrendyDeSupplierNumber((string) ($matches[2] ?? ''));
        }

        if (preg_match('/\bTrendy\s+Germany(?:\s+GmbH)?\s+(\d+)\b/iu', $value, $matches) === 1) {
            return self::TRENDY_DE_PARTY_NAME . '-' . $this->normalizeTrendyDeSupplierNumber((string) ($matches[1] ?? ''));
        }

        return self::TRENDY_DE_PARTY_NAME;
    }

    private function normalizeTrendyDeSupplierNumber(string $value): string
    {
        $value = preg_replace('/\D+/', '', trim($value)) ?? '';

        if ($value === '') {
            return '';
        }

        return ltrim($value, '0') !== '' ? ltrim($value, '0') : '0';
    }

    private function appendItemNote(string $existingNote, string $extraNote): string
    {
        $notes = [];

        foreach ([trim($existingNote), trim($extraNote)] as $note) {
            if ($note === '') {
                continue;
            }

            $notes[$note] = $note;
        }

        return implode(' | ', array_values($notes));
    }

    private function normalizeKeywordText(string $value): string
    {
        return Str::lower(trim(Str::ascii(Utf8Sanitizer::clean($value))));
    }
}
