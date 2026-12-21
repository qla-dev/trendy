<?php

namespace App\Services\WorkOrder;

/** A read projection: receipt values and scrap estimates never increase RN consumption. */
class WorkOrderCostCalculator
{
    public function calculate(array $order, array $operations, array $documents, array $state): array
    {
        $materialSignature = $this->materialSignature($documents);
        $materialConfirmed = fn (string $reference) => ($state['cost_material_confirmations'][$reference]['document_signature'] ?? null) === $materialSignature;
        $ops = array_column($operations, null, 'item_qid');
        $sources = $this->sources($state, $ops);
        $warnings = [];
        $lines = [];
        $booked = ['6400' => '0.000000', '6600' => '0.000000', '7100' => '0.000000'];
        $present = [];
        foreach ($documents as $document) {
            $type = $document['type'];
            if (!in_array(trim($document['currency']), ['KM', 'BAM'], true)) {
                $warnings[] = 'Dokument ' . $document['number'] . ' nije u KM; potreban je Pantheon obračun kursa.';
                continue;
            }
            $booked[$type] = $this->add($booked[$type], $document['value']);
            $present[$type] = true;
            if (bccomp(bcsub($this->sum(array_column($document['items'], 'value')), $this->number($document['value']), 6), '0.01', 6) > 0
                || bccomp(bcsub($this->sum(array_column($document['items'], 'value')), $this->number($document['value']), 6), '-0.01', 6) < 0) {
                $warnings[] = 'Vrijednost zaglavlja i stavki dokumenta ' . $document['number'] . ' nije usklađena; raspodjela nije potvrđena.';
            }
            foreach ($document['items'] as $item) {
                $lines[(int) $item['item_qid']] = $item + [
                    'type' => $type, 'document_key' => $document['key'], 'document_number' => $document['number'],
                    'allocated_quantity' => '0.000000', 'allocated_value' => '0.000000',
                ];
            }
        }
        foreach ($state['cost_allocations'] ?? [] as $allocation) {
            $id = (int) $allocation['item_qid'];
            $reference = $allocation['source_reference'];
            if (!isset($lines[$id], $sources[$reference])) {
                $warnings[] = 'Raspodjela troška ima nedostupan izvor ili dokument; provjerite korekcije u Pantheonu.';
                continue;
            }
            $line = &$lines[$id];
            $source = &$sources[$reference];
            $quantity = $this->number($allocation['quantity']);
            $used = $this->add($line['allocated_quantity'], $quantity);
            if (bccomp($line['quantity'], '0', 6) <= 0 || bccomp($used, $line['quantity'], 6) > 0
                || !in_array($line['type'], ['6400', '6600'], true)
                || ($line['type'] === '6600' && (!in_array($source['operation_qid'], $line['operation_qids'], true)
                    || $source['minutes'] === null || bccomp($this->add($source['allocated_minutes'], $quantity), $source['minutes'], 6) > 0))) {
                $warnings[] = 'Raspodjela više ne odgovara količini dokumenta ili rada; obračun je nepotpun.';
                unset($line, $source);
                continue;
            }
            $value = $this->share($line['value'], $quantity, $line['quantity']);
            $line['allocated_quantity'] = $used;
            $line['allocated_value'] = $this->add($line['allocated_value'], $value);
            $source[$line['type'] === '6400' ? 'material_value' : 'labor_value'] = $this->add(
                $source[$line['type'] === '6400' ? 'material_value' : 'labor_value'], $value
            );
            if ($line['type'] === '6600') $source['allocated_minutes'] = $this->add($source['allocated_minutes'], $quantity);
            $source['documents'][] = ['key' => $line['document_key'], 'number' => $line['document_number'],
                'type' => $line['type'], 'item_qid' => $id, 'quantity' => $quantity, 'unit' => $line['unit'] ?? '', 'value' => $value];
            unset($line, $source);
        }

        $regular = [];
        $regularMaterial = '0.000000';
        $extraMaterial = '0.000000';
        $unknownOperation = false;
        foreach ($lines as $line) {
            $value = bcsub($this->number($line['value']), $line['allocated_value'], 6);
            if ($line['type'] === '6400') {
                $regularMaterial = $this->add($regularMaterial, $value);
                $extraMaterial = $this->add($extraMaterial, $line['allocated_value']);
            }
            if ($line['type'] !== '6600') continue;
            $ids = array_values(array_unique($line['operation_qids']));
            $op = count($ids) === 1 ? ($ops[$ids[0]] ?? null) : null;
            if (!$op) $unknownOperation = true;
            $regular[] = [
                'operation_qid' => $op['item_qid'] ?? null, 'position' => $op['position'] ?? null,
                'code' => $line['code'], 'name' => $line['name'],
                'minutes' => bcsub($this->number($line['quantity']), $line['allocated_quantity'], 6),
                'rate' => $this->number($line['unit_price']), 'value' => $value,
                'document_number' => $line['document_number'], 'document_key' => $line['document_key'], 'booked' => true,
            ];
        }
        // Before 6600 exists, task 01/02 may publish actual net minutes through recordWork().
        // Once a 6600 line represents that operation, it wins; never add both.
        foreach ($sources as $source) {
            if ($source['kind'] !== 'regular') continue;
            $represented = false;
            foreach ($lines as $line) {
                if ($line['type'] === '6600' && in_array($source['operation_qid'], $line['operation_qids'], true)) $represented = true;
            }
            if (!$represented && $source['estimate'] !== null) {
                $op = $ops[$source['operation_qid']] ?? [];
                $regular[] = ['operation_qid' => $source['operation_qid'], 'position' => $op['position'] ?? null,
                    'code' => $op['code'] ?? '', 'name' => $op['name'] ?? '', 'minutes' => $source['minutes'],
                    'rate' => $source['rate'], 'value' => $source['estimate'], 'document_number' => null, 'document_key' => null, 'booked' => false];
            }
        }
        if (!array_filter($documents, fn ($doc) => $doc['type'] === '6600')) {
            foreach ($operations as $op) {
                if (!$op['billable'] || $op['rate'] === null || ($op['native_minutes'] ?? null) === null
                    || in_array($op['item_qid'], array_column($sources, 'operation_qid'), true)) continue;

                $minutes = $this->number($op['native_minutes']);
                $regular[] = ['operation_qid' => $op['item_qid'], 'position' => $op['position'],
                    'code' => $op['code'], 'name' => $op['name'], 'minutes' => $minutes, 'rate' => $op['rate'],
                    'value' => bcmul($minutes, $op['rate'], 6), 'document_number' => null, 'document_key' => null,
                    'booked' => false, 'source_label' => 'Pantheon evidencija rada'];
            }
        }
        $regularLabor = $this->sum(array_column($regular, 'value'));
        $additional = array_values(array_filter($sources, fn ($source) => $source['kind'] !== 'regular'));
        $unallocatedAdditional = false;
        foreach ($additional as &$source) {
            $source['remaining_minutes'] = $source['minutes'] === null ? null : bcsub($source['minutes'], $source['allocated_minutes'], 6);
            if ($source['minutes'] === null || bccomp($source['remaining_minutes'] ?? '0', '0', 6) > 0) $unallocatedAdditional = true;
        }
        unset($source);
        $scraps = [];
        foreach ($state['scraps'] ?? [] as $scrap) {
            $op = $ops[(int) ($scrap['operation_qid'] ?? 0)] ?? null;
            $issues = [];
            $labor = null;
            $material = null;
            $basis = $this->number($scrap['cost_basis_quantity'] ?? $order['anPlanQty']);
            $scope = isset($scrap['cost_operation_qids']) ? array_map('intval', $scrap['cost_operation_qids']) : null;
            $within = fn ($id, $position) => $scope !== null ? in_array($id, $scope, true) : ($op && $position <= $op['position']);
            $deletedScope = $scope !== null ? array_diff($scope, array_keys($ops)) : [];
            if (!$op) $issues[] = 'Operacija nije odabrana ili više nije dostupna.';
            if (bccomp($basis, '0', 6) <= 0) $issues[] = 'Količina RN-a nije pozitivna.';
            if ($op && bccomp($basis, '0', 6) > 0) {
                if (!empty($scrap['replacement_id'])) {
                    $batch = collect($state['replacements'])->firstWhere('id', $scrap['replacement_id']);
                    $basis = $this->number($batch['quantity'] ?? 0);
                    $eligible = array_filter($additional, fn ($s) => $s['replacement_id'] === $scrap['replacement_id']
                        && ($ops[$s['operation_qid']]['position'] ?? PHP_INT_MAX) <= $op['position']);
                    if (bccomp($basis, '0', 6) > 0 && $eligible && !in_array(null, array_column($eligible, 'estimate'), true)) {
                        $labor = $this->share($this->sum(array_column($eligible, 'estimate')), $scrap['quantity'], $basis);
                    }
                    if ($labor === null) $issues[] = 'Nedostaju minute ili cijena operacija zamjenske serije do odabrane operacije.';
                    $confirmed = (bool) $eligible;
                    foreach ($eligible as $extra) {
                        if (!$materialConfirmed($extra['source_reference'])) $confirmed = false;
                    }
                    if (isset($present['6400']) && $confirmed && bccomp($basis, '0', 6) > 0) {
                        $material = $this->share($this->sum(array_column($eligible, 'material_value')), $scrap['quantity'], $basis);
                    } else $issues[] = 'Materijal zamjenske serije treba povezati s razduženjem i potvrditi njegovu raspodjelu.';
                } else {
                    $eligible = array_filter($regular, fn ($r) => $r['position'] !== null && $within($r['operation_qid'], $r['position']));
                    $missing = array_filter($operations, fn ($o) => $within($o['item_qid'], $o['position']) && $o['billable']
                        && !in_array($o['item_qid'], array_column($eligible, 'operation_qid'), true));
                    if ($missing) $issues[] = 'Nedostaju minute ili veza dokumenta za jednu ili više prethodnih operacija.';
                    if ($deletedScope) $issues[] = 'Izvorna operacija iz nalaza je uklonjena s RN-a.';
                    if ($unknownOperation) $issues[] = 'Dio 6600 nema jednoznačnu vezu na operaciju RN-a.';
                    if ($unallocatedAdditional && isset($present['6600'])) $issues[] = 'Dodatni rad još nije raspoređen na 6600.';
                    if ($eligible && !$missing && !$deletedScope && !$unknownOperation && !($unallocatedAdditional && isset($present['6600']))) {
                        $labor = $this->share($this->sum(array_column($eligible, 'value')), $scrap['quantity'], $basis);
                    }
                    if (!isset($present['6400'])) $issues[] = 'Materijal još nema povezano razduženje 6400.';
                    // A replacement can consume the same 6400. Without explicit attribution
                    // the original material share is unknown, rather than a fabricated zero.
                    $confirmed = true;
                    foreach ($additional as $extra) {
                        if (!$materialConfirmed($extra['source_reference'])) $confirmed = false;
                    }
                    if (!$confirmed) $issues[] = 'Potrebno je potvrditi raspodjelu materijala dodatne izrade.';
                    if (isset($present['6400']) && $confirmed) $material = $this->share($regularMaterial, $scrap['quantity'], $basis);
                }
            }
            if ($warnings) $issues[] = 'Provjerite upozorenja uz dokumente i raspodjele.';
            $scraps[] = ['id' => $scrap['id'], 'quantity' => $scrap['quantity'], 'reason' => $scrap['reason'],
                'operation' => $op, 'basis_quantity' => $basis, 'material_value' => $material, 'labor_value' => $labor,
                'value' => $labor !== null && $material !== null && !$warnings ? $this->add($labor, $material) : null,
                'issues' => array_values(array_unique($issues))];
        }
        $hasLaborDocument = (bool) array_filter($documents, fn ($doc) => $doc['type'] === '6600');
        $unposted = array_column(array_filter($regular, fn ($row) => !$row['booked']), 'value');
        if (!$hasLaborDocument) {
            $unposted = array_merge($unposted, array_filter(array_column($additional, 'estimate'), fn ($value) => $value !== null));
        }
        return [
            'regular_work' => $regular, 'additional_work' => $additional, 'scraps' => $scraps,
            'material_lines' => array_values(array_filter($lines, fn ($l) => $l['type'] === '6400')),
            'labor_lines' => array_values(array_filter($lines, fn ($l) => $l['type'] === '6600')),
            'documents' => $documents, 'warnings' => array_values(array_unique($warnings)),
            'material_signature' => $materialSignature,
            'booked_material' => $booked['6400'], 'booked_labor' => $booked['6600'],
            'booked_consumption' => $this->add($booked['6400'], $booked['6600']),
            'booked_types' => array_map('strval', array_keys($present)),
            'recorded_unposted_labor' => $unposted ? $this->sum($unposted) : null,
            'booked_scrap_receipt' => isset($present['7100']) ? $booked['7100'] : null,
            'regular_material' => $regularMaterial, 'regular_labor' => $regularLabor, 'additional_material' => $extraMaterial,
            'unposted_additional_estimate' => $this->sum(array_map(fn ($s) => $s['remaining_minutes'] === null || $s['rate'] === null
                ? '0' : bcmul($s['remaining_minutes'], $s['rate'], 6), $additional)),
            'unposted_additional_complete' => !in_array(null, array_column($additional, 'estimate'), true),
        ];
    }

    public function materialSignature(array $documents): string
    {
        $items = [];
        foreach ($documents as $document) {
            if ($document['type'] !== '6400') continue;
            foreach ($document['items'] as $item) {
                $items[(int) $item['item_qid']] = [$document['key'], $document['currency'],
                    $item['code'], $item['unit'] ?? '', $this->number($document['value']), $this->number($item['quantity']), $this->number($item['value'])];
            }
        }
        ksort($items);
        return hash('sha256', json_encode($items, JSON_THROW_ON_ERROR));
    }

    private function sources(array $state, array $ops): array
    {
        $sources = [];
        foreach ($state['replacements'] ?? [] as $batch) {
            foreach ($batch['operations'] as $op) {
                $sources[$op['id']] = $this->source($op['id'], 'replacement', (int) $op['item_qid'],
                    $op['completed']['net_minutes'] ?? null, $op['completed']['price_per_minute'] ?? null, $batch['quantity'], $batch['id'], $ops);
                $sources[$op['id']]['completed'] = $op['completed'] !== null;
                $sources[$op['id']]['recorded'] = $op['completed']['cost_recorded'] ?? $op['completed'];
            }
        }
        foreach ($state['cost_work'] ?? [] as $entry) {
            $sources[$entry['source_reference']] = $this->source($entry['source_reference'], $entry['kind'], (int) $entry['operation_qid'],
                $entry['net_minutes'], $entry['price_per_minute'], $entry['processed_quantity'], null, $ops)
                + ['finding_id' => $entry['finding_id'] ?? null, 'recorded' => $entry['audit'] ?? null];
        }
        return $sources;
    }

    private function source(string $reference, string $kind, int $qid, ?string $minutes, ?string $rate, string $quantity, ?string $replacement, array $ops): array
    {
        return ['source_reference' => $reference, 'kind' => $kind, 'operation_qid' => $qid,
            'operation' => $ops[$qid] ?? null, 'minutes' => $minutes === null ? null : $this->number($minutes),
            'rate' => $rate === null ? null : $this->number($rate), 'processed_quantity' => $quantity,
            'estimate' => $minutes !== null && $rate !== null ? bcmul($this->number($minutes), $this->number($rate), 6) : null,
            'replacement_id' => $replacement, 'allocated_minutes' => '0.000000', 'material_value' => '0.000000',
            'labor_value' => '0.000000', 'documents' => []];
    }

    private function number(mixed $number): string
    {
        return bcadd(WorkOrderClosingCalculator::decimal($number), '0', 6);
    }

    private function add(string $a, mixed $b): string { return bcadd($a, $this->number($b), 6); }
    private function sum(array $values): string { return array_reduce($values, fn ($total, $v) => $this->add($total, $v), '0.000000'); }
    private function share(mixed $value, mixed $quantity, mixed $basis): string
    {
        return bcdiv(bcmul($this->number($value), $this->number($quantity), 12), $this->number($basis), 6);
    }
}
