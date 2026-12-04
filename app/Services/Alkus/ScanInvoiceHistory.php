<?php

namespace App\Services\Alkus;

use App\Models\AlkusInvoiceScan;
use Dotenv\Exception\ExceptionInterface as DotenvException;
use Illuminate\Support\Str;
use RuntimeException;

class ScanInvoiceHistory
{
    public const LABELS = [
        'processing' => 'U obradi', 'failed' => 'Neuspjelo', 'completed' => 'Očitano',
        'reviewed' => 'Provjereno', 'articles_entered' => 'Artikli uneseni', 'transferred' => 'Preneseno u bazu', 'duplicate' => 'Već postoji',
    ];

    public function __construct(private PantheonInvoices $pantheon)
    {
    }

    public function rows(iterable $scans): array
    {
        $ids = [];
        foreach ($scans as $scan) {
            if ($scan->status === 'completed' && $scan->draft && $scan->calculation_source_id === null && $scan->request_id) {
                $ids[] = $scan->request_id;
            }
        }
        try {
            $documents = $this->pantheon->scanDocuments($ids);
        } catch (DotenvException | RuntimeException $error) {
            report($error);
            $documents = [];
        }

        $rows = [];
        foreach ($scans as $scan) {
            $row = $scan->summary();
            if ($row['status'] === 'completed' && $scan->draft && $row['calculationSourceId'] === null && !$row['isChatReply']) {
                $row += $this->invoice($scan, $documents[strtolower($scan->request_id)] ?? null);
            }
            $rows[] = $row;
        }
        return $rows;
    }

    private function invoice(AlkusInvoiceScan $scan, ?object $document): array
    {
        $draft = $scan->draft;
        $duplicate = $draft['_duplicate'] ?? null;
        $date = fn ($value) => $value ? substr((string) $value, 0, 10) : null;
        return [
            'workflowStatus' => $document ? 'transferred' : ($duplicate ? 'duplicate' : ($draft['_workflow'] ?? 'completed')),
            'invoiceAmounts' => InvoiceAmountCalculation::historyTotals($draft) + ['vat' => $draft['vat'] ?? null],
            'invoice' => [
                'supplier' => $document ? trim($document->acIssuer) : ($duplicate['supplier'] ?? $draft['supplier'] ?? null),
                'reference' => $document ? trim((string) $document->acDoc1) : ($duplicate['reference'] ?? $draft['reference'] ?? null),
                'key' => $document ? trim($document->acKey) : ($duplicate['key'] ?? null),
                'number' => $document ? trim($document->acKeyView) : ($duplicate['number'] ?? null),
                'type' => $document ? trim($document->acDocType) : ($duplicate['type'] ?? null),
                'warehouse' => $document ? trim((string) $document->acReceiver) : null,
                'linked' => $document ? (bool) $document->linked : false,
                'document' => $date($document->adDate ?? $draft['date'] ?? null),
                'invoice' => $date($document->adDateDoc1 ?? $draft['date'] ?? null),
                'posting' => $date($document->adDateInv ?? null),
                'vat' => $date($document->adDateVAT ?? null),
                'due' => $date($document->adDateDue ?? $draft['dueDate'] ?? null),
            ],
        ];
    }

    public function matches(array $row, AlkusInvoiceScan $scan, array $filters): bool
    {
        $invoice = $row['invoice'] ?? [];
        $amounts = $row['invoiceAmounts'] ?? [];
        $contains = fn ($value, $term) => str_contains(Str::lower((string) $value), Str::lower($term));
        foreach (['supplier', 'reference', 'warehouse'] as $field) {
            if (isset($filters[$field]) && !$contains($invoice[$field] ?? null, $filters[$field])) {
                return false;
            }
        }
        if (isset($filters['key']) && !$contains($invoice['key'] ?? '', str_replace('-', '', $filters['key']))
            && !$contains($invoice['number'] ?? '', $filters['key'])) {
            return false;
        }
        if (isset($filters['q']) && !collect([$row['sourceName'], ...array_values(array_intersect_key($invoice, array_flip(['supplier', 'reference', 'key', 'number'])))])
            ->contains(fn ($value) => $contains($value, $filters['q']))) {
            return false;
        }
        if (isset($filters['status']) && $filters['status'] !== ($row['workflowStatus'] ?? $row['status'])) {
            return false;
        }
        if (isset($filters['documentType']) && $filters['documentType'] !== ($invoice['type'] ?? null)) {
            return false;
        }
        if (isset($filters['currency']) && strcasecmp($filters['currency'], $amounts['currency'] ?? '') !== 0) {
            return false;
        }
        foreach (['linked' => $invoice['linked'] ?? false, 'referenceState' => !empty($invoice['reference'])] as $field => $value) {
            if (isset($filters[$field]) && (!$invoice || ($filters[$field] === 'has') !== $value)) {
                return false;
            }
        }
        $date = $invoice[$filters['dateBy'] ?? 'document'] ?? null;
        foreach (['from' => [$date, true], 'to' => [$date, false],
            'amountMin' => [$amounts['total'] ?? null, true], 'amountMax' => [$amounts['total'] ?? null, false],
            'vatMin' => [$amounts['vat'] ?? null, true], 'vatMax' => [$amounts['vat'] ?? null, false]] as $field => [$value, $min]) {
            if (isset($filters[$field]) && ($value === null || ($min ? $value < $filters[$field] : $value > $filters[$field]))) {
                return false;
            }
        }

        if (!isset($filters['item']) && !isset($filters['vatRate']) && !isset($filters['discount'])) {
            return true;
        }
        foreach ($scan->draft['lines'] ?? [] as $line) {
            if ((!isset($filters['item']) || $contains($line['code'] ?? '', $filters['item'])
                    || $contains($line['name'] ?? '', $filters['item']))
                && (!isset($filters['vatRate']) || (isset($line['vatPct']) && $line['vatPct'] == $filters['vatRate']))
                && (!isset($filters['discount']) || (isset($line['discountPct']) && ($line['discountPct'] > 0) === ($filters['discount'] === 'has')))) {
                return true;
            }
        }
        return false;
    }
}
