<?php

namespace Tests\Unit;

use App\Services\Quality\QualityEvents;
use App\Services\Quality\QualityException;
use App\Services\Quality\QualityService;
use App\Services\Quality\QualityStore;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class QualityServiceTest extends TestCase
{
    private string $directory;
    private QualityService $service;
    private array $kontrola = ['user_id' => 21, 'user_name' => 'Kontrolor'];
    private array $events = [];
    private array $closed = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/quality-test-' . Str::random(8);
        $test = $this;
        $events = new class ($test) implements QualityEvents {
            public function __construct(private $test) {}
            public function findingRecorded(array $workOrder, array $finding, array $summary, array $actor): void
            {
                $this->test->recordEvent($finding, $summary);
            }
        };
        $this->service = new QualityService(new QualityStore($this->directory), $events);
        Carbon::setTestNow(Carbon::parse('2026-12-08 09:00:00', 'Europe/Sarajevo'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }
        @rmdir($this->directory);
        parent::tearDown();
    }

    public function recordEvent(array $finding, array $summary): void
    {
        $this->events[] = ['revision' => $finding['revision'], 'approved' => $summary['approved'], 'scrap' => $finding['scrap']];
    }

    private function workOrder(bool $checkpointFinished = false, bool $closed = false): array
    {
        return [
            'work_order_key' => '2660000999001', 'work_order_id' => '2660000999001', 'work_order_number' => '26-6000-999001',
            'plan_quantity' => '100.000000', 'closed' => $closed,
            'checkpoint' => ['item_qid' => 960, 'code' => 'OP60', 'position' => '6', 'finished' => $checkpointFinished],
            'operations' => [
                ['item_qid' => 910, 'position' => '1', 'code' => 'OP10', 'name' => 'Priprema', 'checkpoint' => false],
                ['item_qid' => 920, 'position' => '2', 'code' => 'OP20', 'name' => 'Zavarivanje', 'checkpoint' => false],
                ['item_qid' => 960, 'position' => '6', 'code' => 'OP60', 'name' => 'Kontrola', 'checkpoint' => true],
            ],
        ];
    }

    private function inspect(array $input, ?array $workOrder = null): array
    {
        return $this->service->inspect($this->kontrola, $workOrder ?? $this->workOrder(), $input + ['request_id' => (string) Str::uuid()], function (array $checkpoint) {
            $this->closed[] = $checkpoint['item_qid'];
        });
    }

    private function expectReason(string $reason, callable $callback): void
    {
        try {
            $callback();
        } catch (QualityException $exception) {
            $this->assertSame($reason, $exception->reason(), $exception->getMessage());

            return;
        }
        $this->fail("Očekivana greška: $reason");
    }

    public function test_acceptance_example_95_ok_3_repair_2_scrap_without_double_counting(): void
    {
        $result = $this->inspect(['inspected' => '100', 'accepted' => '95', 'repair' => '3', 'scrap' => '2', 'reason' => 'Ogrebotina', 'repair_item_qid' => 920]);

        $summary = $result['summary'];
        $this->assertSame('100.000000', $summary['inspected']);
        $this->assertSame('0.000000', $summary['remaining']);
        $this->assertSame('95.000000', $summary['approved']);
        $this->assertSame('3.000000', $summary['in_repair']);
        $this->assertSame('2.000000', $summary['scrap']);
        // Otvorena dorada drži kontrolu otvorenom.
        $this->assertFalse($result['closed_checkpoint']);
        $this->assertSame([], $this->closed);

        $view = $this->service->workOrderView('2660000999001', '100');
        $this->assertCount(1, $view['repairs']);
        $this->assertSame('OP20', $view['repairs'][0]['operation_code']);
        $this->assertSame('open', $view['repairs'][0]['status']);
        $this->assertSame($result['finding']['id'], $view['repairs'][0]['finding_id']);
        $this->assertSame([['revision' => 1, 'approved' => '95.000000', 'scrap' => '2.000000']], $this->events);

        // Sve je pregledano: novi prvi pregled bi dvaput brojao iste komade.
        $this->expectReason('nothing_to_inspect', fn () => $this->inspect(['inspected' => '1', 'accepted' => '1']));
    }

    public function test_repair_and_scrap_have_separate_reasons_kept_only_for_positive_quantities(): void
    {
        $result = $this->inspect([
            'inspected' => '10', 'accepted' => '5', 'repair' => '2', 'scrap' => '3',
            'repair_reason' => 'Ogrebotina', 'scrap_reason' => 'Pogrešna dimenzija', 'repair_item_qid' => 920,
        ]);
        $finding = $result['finding'];
        $this->assertSame('Ogrebotina', $finding['repair_reason']);
        $this->assertSame('Pogrešna dimenzija', $finding['scrap_reason']);
        $this->assertSame('Dorada: Ogrebotina; Škart: Pogrešna dimenzija', $finding['reason']);
        // Dorada nosi samo svoj razlog.
        $this->assertSame('Ogrebotina', $this->service->workOrderView('2660000999001', '100')['repairs'][0]['reason']);

        // Razlog uz količinu 0 se ne čuva.
        $only = $this->inspect(['inspected' => '5', 'accepted' => '4', 'scrap' => '1', 'repair_reason' => 'Višak', 'scrap_reason' => 'Pukotina']);
        $this->assertNull($only['finding']['repair_reason']);
        $this->assertSame('Pukotina', $only['finding']['scrap_reason']);
        $this->assertSame('Pukotina', $only['finding']['reason']);
    }

    public function test_outcomes_must_sum_to_inspected_and_defects_need_a_reason_and_operation(): void
    {
        $this->expectReason('sum_mismatch', fn () => $this->inspect(['inspected' => '10', 'accepted' => '8', 'scrap' => '1', 'reason' => 'Rupa']));
        $this->expectReason('scrap_reason_missing', fn () => $this->inspect(['inspected' => '10', 'accepted' => '9', 'scrap' => '1']));
        // Razlog dorade ne pokriva škart, i obrnuto.
        $this->expectReason('scrap_reason_missing', fn () => $this->inspect(['inspected' => '10', 'accepted' => '7', 'repair' => '2', 'scrap' => '1', 'repair_reason' => 'Ogrebotina', 'repair_item_qid' => 920]));
        $this->expectReason('repair_reason_missing', fn () => $this->inspect(['inspected' => '10', 'accepted' => '7', 'repair' => '2', 'scrap' => '1', 'scrap_reason' => 'Pukotina', 'repair_item_qid' => 920]));
        $this->expectReason('repair_operation_missing', fn () => $this->inspect(['inspected' => '10', 'accepted' => '9', 'repair' => '1', 'reason' => 'Var']));
        // Kontrolna tačka nije operacija za doradu.
        $this->expectReason('repair_operation_missing', fn () => $this->inspect(['inspected' => '10', 'accepted' => '9', 'repair' => '1', 'reason' => 'Var', 'repair_item_qid' => 960]));
        $this->expectReason('over_remaining', fn () => $this->inspect(['inspected' => '101', 'accepted' => '101']));
        $this->expectReason('work_order_closed', fn () => $this->inspect(['inspected' => '1', 'accepted' => '1'], $this->workOrder(closed: true)));
        $this->assertSame([], $this->service->workOrderView('2660000999001', '100')['findings']);
    }

    public function test_partial_inspections_close_the_checkpoint_only_when_everything_is_inspected(): void
    {
        $first = $this->inspect(['inspected' => '60', 'accepted' => '60']);
        $this->assertFalse($first['closed_checkpoint']);
        $this->assertSame('40.000000', $first['summary']['remaining']);
        $second = $this->inspect(['inspected' => '40,0', 'accepted' => '39', 'scrap' => '1', 'reason' => 'Pukotina']);
        $this->assertTrue($second['closed_checkpoint']);
        $this->assertSame([960], $this->closed);
        $this->assertSame('99.000000', $second['summary']['approved']);
        $this->assertSame(2, $second['summary']['revision']);
    }

    public function test_repeated_request_returns_first_result_and_changed_payload_conflicts(): void
    {
        $requestId = (string) Str::uuid();
        $input = ['request_id' => $requestId, 'inspected' => '10', 'accepted' => '10'];
        $first = $this->inspect($input);
        $again = $this->inspect($input);
        $this->assertTrue($again['replayed']);
        $this->assertSame($first['finding']['id'], $again['finding']['id']);
        $this->assertCount(1, $this->service->workOrderView('2660000999001', '100')['findings']);
        $this->expectReason('request_conflict', fn () => $this->inspect(['request_id' => $requestId, 'inspected' => '10', 'accepted' => '9', 'scrap' => '1', 'reason' => 'Rupa']));
    }

    public function test_repair_returns_to_control_and_only_new_satisfactory_releases_quantity(): void
    {
        $result = $this->inspect(['inspected' => '100', 'accepted' => '95', 'repair' => '3', 'scrap' => '2', 'reason' => 'Ogrebotina', 'repair_item_qid' => 920]);
        $repairId = $result['finding']['opened_repair_id'];
        $this->assertSame(['Dorada 3 kom na OP20 (poz. 2) nije završena.'], $this->service->closingBlockers('2660000999001'));
        $this->assertCount(1, $this->service->openRepairs('2660000999001'));

        // Prije kraja dorade nema ponovne kontrole.
        $this->expectReason('repair_not_ready', fn () => $this->inspect(['repair_id' => $repairId, 'inspected' => '3', 'accepted' => '3']));

        $done = $this->service->completeRepairWork('2660000999001', $repairId, ['user_name' => 'Operater']);
        $this->assertSame('awaiting_inspection', $done['status']);
        $this->assertSame([], $this->service->openRepairs('2660000999001'));
        $this->assertSame(['Dorada 3 kom na OP20 (poz. 2) čeka ponovnu kontrolu.'], $this->service->closingBlockers('2660000999001'));
        $this->expectReason('repair_done', fn () => $this->service->repairForWork('2660000999001', $repairId));

        // Ponovna kontrola pregleda svu dorađenu količinu.
        $this->expectReason('repair_quantity', fn () => $this->inspect(['repair_id' => $repairId, 'inspected' => '2', 'accepted' => '2']));
        $re = $this->inspect(['repair_id' => $repairId, 'inspected' => '3', 'accepted' => '2', 'repair' => '1', 'reason' => 'Još ogrebotina']);
        $this->assertSame('reinspection', $re['finding']['kind']);
        $this->assertSame('97.000000', $re['summary']['approved']);
        $this->assertSame('100.000000', $re['summary']['inspected']);
        $this->assertSame('1.000000', $re['summary']['in_repair']);
        $this->assertFalse($re['closed_checkpoint']);
        // Nova dorada nasljeđuje operaciju prethodne.
        $second = $re['finding']['opened_repair_id'];
        $this->assertSame(920, $this->service->repairForWork('2660000999001', $second)['item_qid']);
        $this->expectReason('repair_resolved', fn () => $this->inspect(['repair_id' => $repairId, 'inspected' => '3', 'accepted' => '3']));

        $this->service->completeRepairWork('2660000999001', $second, ['user_name' => 'Operater']);
        $last = $this->inspect(['repair_id' => $second, 'inspected' => '1', 'accepted' => '1']);
        $this->assertSame('98.000000', $last['summary']['approved']);
        $this->assertSame('0.000000', $last['summary']['in_repair']);
        $this->assertTrue($last['closed_checkpoint']);
        $this->assertSame([], $this->service->closingBlockers('2660000999001'));
        $this->assertSame(['95.000000', '97.000000', '98.000000'], array_column($this->events, 'approved'));
        $this->assertSame([1, 2, 3], array_column($this->events, 'revision'));
    }

    public function test_closing_quantities_take_approved_to_6100_and_scrap_to_7100_and_block_until_done(): void
    {
        $this->assertNull($this->service->closingQuantities('2660000999001', '100'));

        $result = $this->inspect(['inspected' => '60', 'accepted' => '57', 'repair' => '2', 'scrap' => '1', 'reason' => 'Ogrebotina', 'repair_item_qid' => 920]);
        $partial = $this->service->closingQuantities('2660000999001', '100');
        $this->assertCount(2, $partial['blocking']);
        $this->assertStringContainsString('nije pregledala 40 kom', $partial['blocking'][0]);
        $this->assertStringContainsString('Dorada 2 kom na OP20', $partial['blocking'][1]);

        $this->inspect(['inspected' => '40', 'accepted' => '39', 'scrap' => '1', 'reason' => 'Pukotina']);
        $repairId = $result['finding']['opened_repair_id'];
        $this->service->completeRepairWork('2660000999001', $repairId, ['user_name' => 'Operater']);
        $this->assertCount(1, $this->service->closingQuantities('2660000999001', '100')['blocking']);
        $this->inspect(['repair_id' => $repairId, 'inspected' => '2', 'accepted' => '1', 'scrap' => '1', 'reason' => 'Ne može se popraviti']);

        $done = $this->service->closingQuantities('2660000999001', '100');
        $this->assertSame([], $done['blocking']);
        $this->assertSame([
            ['target' => 'vp', 'quantity' => '97.000000'],
            ['target' => 'scrap', 'quantity' => '3.000000'],
        ], $done['receipts']);
    }

    public function test_display_formats_quantities_for_messages(): void
    {
        $this->assertSame('95', QualityService::display('95.000000'));
        $this->assertSame('2,5', QualityService::display('2.500000'));
        $this->assertSame('0', QualityService::display('0.000000'));
    }
}
