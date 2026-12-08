<?php

namespace App\Services\Quality;

/**
 * Tačka spajanja s Vedinim taskovima 06 (škart) i 08 (zaštite).
 *
 * Servisi WorkOrderScrapService i ProtectionExecutionService su na grani
 * faza3-vedo i još nisu na main-u. Kad budu, ovaj interfejs dobija
 * implementaciju koja:
 * - za svaki nalaz zove ProtectionExecutionService::publishQuality s
 *   kumulativnom odobrenom količinom ($summary['approved']), revizijom
 *   ($finding['revision']) i source_reference = $finding['id'];
 * - za škart iz nalaza zove WorkOrderScrapService::act('report', ...) sa
 *   source_reference = $finding['id'] i operation_qid kontrolne tačke.
 *
 * Poziva se unutar locka evidencije kontrole. Izuzetak poništava i nalaz,
 * pa se isti zahtjev može ponoviti.
 */
interface QualityEvents
{
    public function findingRecorded(array $workOrder, array $finding, array $summary, array $actor): void;
}
