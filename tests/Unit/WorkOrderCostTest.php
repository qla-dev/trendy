<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\WorkOrder\WorkOrderCostCalculator;
use App\Services\WorkOrder\WorkOrderCostService;
use App\Services\WorkOrder\WorkOrderScrapStore;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class WorkOrderCostTest extends TestCase
{
    private const KEY = '2660000999999';
    private string $directory;
    private WorkOrderScrapStore $store;
    private WorkOrderCostService $service;
    private WorkOrderCostCalculator $calculator;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/enalog-cost-' . Str::uuid();
        $this->store = new WorkOrderScrapStore($this->directory);
        $this->calculator = new WorkOrderCostCalculator();
        $this->service = Mockery::mock(WorkOrderCostService::class, [$this->store, $this->calculator])->makePartial()->shouldAllowMockingProtectedMethods();
        $connection = Mockery::mock(ConnectionInterface::class);
        $connection->shouldReceive('transaction')->andReturnUsing(fn ($callback) => $callback());
        $this->service->shouldReceive('connection')->andReturn($connection);
        $this->service->shouldReceive('workOrder')->andReturn(['acKey' => self::KEY, 'anPlanQty' => '100', 'acStatusMF' => 'O']);
        $this->service->shouldReceive('operations')->andReturn($this->operations());
        $this->service->shouldReceive('documents')->andReturn($this->documents())->byDefault();
        $this->service->shouldReceive('hasFinalDocuments')->andReturn(false)->byDefault();
        $this->admin = new User(['role' => 'admin', 'name' => 'Admin']); $this->admin->id = 1;
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);
        parent::tearDown();
    }

    private function operations(): array
    {
        return [
            ['item_qid' => 1, 'position' => 10, 'code' => 'OP10', 'name' => 'Rezanje', 'rate' => '2.000000', 'billable' => true],
            ['item_qid' => 2, 'position' => 20, 'code' => 'OP20', 'name' => 'Bušenje', 'rate' => '3.000000', 'billable' => true],
        ];
    }

    private function doc(string $type, int $id, string $quantity, string $price, string $value, array $ops = []): array
    {
        return ['key' => '26' . $type . str_pad((string) $id, 7, '0', STR_PAD_LEFT), 'number' => '26-' . $type . '-' . $id,
            'type' => $type, 'currency' => 'KM', 'value' => $value, 'items' => [[
                'item_qid' => $id, 'position' => 1, 'code' => $type === '6400' ? 'MAT' : ($id === 3 ? 'OP20' : 'OP10'),
                'name' => 'Test', 'quantity' => $quantity, 'unit_price' => $price, 'value' => $value, 'operation_qids' => $ops,
            ]]];
    }

    private function documents(): array
    {
        return [$this->doc('6400', 1, '100', '10', '1000'), $this->doc('6600', 2, '100', '2', '200', [1]),
            $this->doc('6600', 3, '100', '3', '300', [2]), $this->doc('7100', 4, '2', '99', '198')];
    }

    private function state(bool $replacement = false): array
    {
        return ['scraps' => [['id' => 'scrap', 'quantity' => '2', 'reason' => 'Oštećenje', 'operation_qid' => 1, 'replacement_id' => null]],
            'replacements' => $replacement ? [['id' => 'batch', 'quantity' => '2', 'operations' => [
                ['id' => 'replacement-op', 'item_qid' => 1, 'completed' => ['net_minutes' => '10', 'price_per_minute' => '2']],
            ]]] : []];
    }

    private function calculate(array $state, ?array $documents = null): array
    {
        return $this->calculator->calculate(['anPlanQty' => '100'], $this->operations(), $documents ?? $this->documents(), $state);
    }

    public function test_two_of_one_hundred_cost_24_up_to_selected_operation_and_7100_is_not_added(): void
    {
        $result = $this->calculate($this->state());
        $this->assertSame('20.000000', $result['scraps'][0]['material_value']);
        $this->assertSame('4.000000', $result['scraps'][0]['labor_value']);
        $this->assertSame('24.000000', $result['scraps'][0]['value']);
        $this->assertSame('1500.000000', $result['booked_consumption']);
        $this->assertSame('198.000000', $result['booked_scrap_receipt']);
        $this->assertSame([], $result['scraps'][0]['issues']);
    }

    public function test_cutoff_includes_selected_operation_and_excludes_only_later_operations(): void
    {
        $state = $this->state(); $state['scraps'][0]['operation_qid'] = 2;
        $this->assertSame('30.000000', $this->calculate($state)['scraps'][0]['value']);
    }

    public function test_quantity_and_operation_scope_from_the_finding_survive_later_plan_changes(): void
    {
        $state = $this->state();
        $state['scraps'][0]['cost_basis_quantity'] = '100';
        $state['scraps'][0]['cost_operation_qids'] = ['1']; // PDO may return integer SQL columns as strings.
        $operations = $this->operations(); $operations[0]['position'] = 30;
        $result = $this->calculator->calculate(['anPlanQty' => '90'], $operations, $this->documents(), $state);
        $this->assertSame('24.000000', $result['scraps'][0]['value']);
        $this->assertSame('100.000000', $result['scraps'][0]['basis_quantity']);
    }

    public function test_a_changed_material_document_invalidates_old_completeness_confirmation(): void
    {
        $this->seedReplacement();
        $this->service->confirmMaterial(self::KEY, ['request_id' => (string) Str::uuid(), 'source_reference' => 'replacement-op', 'reason' => 'Bez dodatnog materijala'], $this->admin);
        $this->assertTrue($this->service->show(self::KEY)['additional_work'][0]['material_confirmed']);
        $documents = $this->documents(); $documents[0]['items'][0]['quantity'] = '102';
        $this->service->shouldReceive('documents')->andReturn($documents);
        $this->assertFalse($this->service->show(self::KEY)['additional_work'][0]['material_confirmed']);
    }

    public function test_attributing_replacement_uses_existing_cost_once_and_preserves_regular_scrap_share(): void
    {
        $state = $this->state(true);
        $state['cost_allocations'] = [
            ['item_qid' => 1, 'source_reference' => 'replacement-op', 'quantity' => '2'],
            ['item_qid' => 2, 'source_reference' => 'replacement-op', 'quantity' => '10'],
        ];
        $docs = [$this->doc('6400', 1, '102', '10', '1020'), $this->doc('6600', 2, '110', '2', '220', [1])];
        $state['cost_material_confirmations'] = ['replacement-op' => ['reason' => 'Sav materijal', 'document_signature' => $this->calculator->materialSignature($docs)]];
        $result = $this->calculate($state, $docs);
        $this->assertSame('1240.000000', $result['booked_consumption']);
        $this->assertSame('24.000000', $result['scraps'][0]['value']);
        $this->assertSame('20.000000', $result['additional_work'][0]['labor_value']);
        $this->assertSame('20.000000', $result['additional_work'][0]['material_value']);
        $this->assertSame('0.000000', $result['unposted_additional_estimate']);
        $this->assertSame('200.000000', $result['regular_labor']);
    }

    public function test_unattributed_additional_work_is_visible_but_never_added_to_posted_total(): void
    {
        $result = $this->calculate($this->state(true));
        $this->assertSame('1500.000000', $result['booked_consumption']);
        $this->assertSame('20.000000', $result['unposted_additional_estimate']);
        $this->assertNull($result['scraps'][0]['value']);
        $this->assertNull($result['scraps'][0]['material_value']);
        $this->assertNotEmpty($result['scraps'][0]['issues']);
    }

    public function test_unknown_or_deleted_operation_and_missing_data_are_not_zero_cost(): void
    {
        $state = $this->state(); $state['scraps'][0]['operation_qid'] = 999;
        $this->assertNull($this->calculate($state)['scraps'][0]['value']);
        $state['scraps'][0]['operation_qid'] = 1;
        $result = $this->calculate($state, []);
        $this->assertNull($result['scraps'][0]['value']);
        $this->assertNull($result['booked_scrap_receipt']);
    }

    public function test_scrap_from_a_replacement_uses_only_that_series_and_its_selected_operation(): void
    {
        $state = $this->state(true);
        $state['scraps'][0]['replacement_id'] = 'batch';
        $state['scraps'][0]['quantity'] = '1';
        $state['cost_allocations'] = [['item_qid' => 1, 'source_reference' => 'replacement-op', 'quantity' => '2']];
        $state['cost_material_confirmations'] = ['replacement-op' => ['reason' => 'Sav materijal', 'document_signature' => $this->calculator->materialSignature($this->documents())]];
        $result = $this->calculate($state);
        $this->assertSame('10.000000', $result['scraps'][0]['material_value']);
        $this->assertSame('10.000000', $result['scraps'][0]['labor_value']);
        $this->assertSame('20.000000', $result['scraps'][0]['value']);
        $this->assertSame('2.000000', $result['scraps'][0]['basis_quantity']);
    }

    public function test_posted_6600_wins_over_the_same_regular_work_interval(): void
    {
        $state = $this->state();
        $state['cost_work'] = [['source_reference' => 'interval-1', 'kind' => 'regular', 'operation_qid' => 1,
            'net_minutes' => '100', 'price_per_minute' => '2', 'processed_quantity' => '100']];
        $result = $this->calculate($state);
        $this->assertCount(2, $result['regular_work']);
        $this->assertSame('500.000000', $result['regular_labor']);
        $unposted = $this->calculate($state, [$this->documents()[0]]);
        $this->assertCount(1, $unposted['regular_work']);
        $this->assertFalse($unposted['regular_work'][0]['booked']);
        $this->assertSame('24.000000', $unposted['scraps'][0]['value']);
    }

    public function test_foreign_currency_and_stale_allocations_make_estimate_incomplete(): void
    {
        $docs = $this->documents(); $docs[0]['currency'] = 'EUR';
        $result = $this->calculate($this->state(), $docs);
        $this->assertSame('500.000000', $result['booked_consumption']);
        $this->assertNotEmpty($result['warnings']);
        $this->assertNull($result['scraps'][0]['value']);
        $state = $this->state(true); $state['cost_allocations'] = [['item_qid' => 999, 'source_reference' => 'replacement-op', 'quantity' => '1']];
        $this->assertNotEmpty($this->calculate($state)['warnings']);
    }

    private function seedReplacement(): void
    {
        $this->store->update(self::KEY, function (array &$state) { $state = array_replace($state, $this->state(true)); });
    }

    public function test_allocation_retries_are_idempotent_and_changing_payload_is_rejected(): void
    {
        $this->seedReplacement();
        $data = ['request_id' => (string) Str::uuid(), 'source_reference' => 'replacement-op', 'item_qid' => 2, 'quantity' => '10'];
        $first = $this->service->allocate(self::KEY, $data, $this->admin);
        $this->assertSame($first, $this->service->allocate(self::KEY, $data, $this->admin));
        $this->assertCount(1, $this->store->read(self::KEY)['cost_allocations']);
        $this->expectException(RuntimeException::class);
        $data['quantity'] = '9'; $this->service->allocate(self::KEY, $data, $this->admin);
    }

    public function test_allocation_cannot_exceed_source_minutes_or_another_operation(): void
    {
        $this->seedReplacement();
        foreach ([[2, '11'], [3, '1'], [1, '101'], [999, '1']] as [$id, $quantity]) {
            try {
                $this->service->allocate(self::KEY, ['request_id' => (string) Str::uuid(), 'source_reference' => 'replacement-op', 'item_qid' => $id, 'quantity' => $quantity], $this->admin);
                $this->fail('Invalid allocation was accepted');
            } catch (RuntimeException $e) { $this->assertNotEmpty($e->getMessage()); }
        }
        $this->assertArrayNotHasKey('cost_allocations', $this->store->read(self::KEY));
    }

    public function test_material_allocation_invalidates_earlier_completeness_confirmation(): void
    {
        $this->seedReplacement();
        $data = ['request_id' => (string) Str::uuid(), 'source_reference' => 'replacement-op', 'reason' => 'Nema dodatnog materijala'];
        $this->service->confirmMaterial(self::KEY, $data, $this->admin);
        $this->assertTrue($this->service->show(self::KEY)['additional_work'][0]['material_confirmed']);
        $this->service->allocate(self::KEY, ['request_id' => (string) Str::uuid(), 'source_reference' => 'replacement-op', 'item_qid' => 1, 'quantity' => '2'], $this->admin);
        $this->assertFalse($this->service->show(self::KEY)['additional_work'][0]['material_confirmed']);
    }

    public function test_work_integration_preserves_actual_total_minutes_price_and_finding(): void
    {
        $data = ['request_id' => (string) Str::uuid(), 'source_reference' => 'repair-interval-1', 'kind' => 'repair', 'operation_qid' => 1,
            'net_minutes' => '12', 'processed_quantity' => '2', 'finding_id' => 'finding-1'];
        $first = $this->service->recordWork(self::KEY, $data, $this->admin);
        $this->assertSame($first, $this->service->recordWork(self::KEY, $data, $this->admin));
        $entry = $this->store->read(self::KEY)['cost_work'][0];
        $this->assertSame('12.000000', $entry['net_minutes']);
        $this->assertSame('2.000000', $entry['price_per_minute']);
        $this->assertSame('finding-1', $entry['finding_id']);
        $this->assertSame('24.000000', $this->service->show(self::KEY)['additional_work'][0]['estimate']);
    }

    public function test_non_admin_cannot_change_cost_attribution(): void
    {
        $user = new User(['role' => 'kontrola']); $user->id = 2;
        $this->expectException(AuthorizationException::class);
        $this->service->allocate(self::KEY, [], $user);
    }

    public function test_old_completed_replacement_can_gain_time_once_without_replacing_its_completion(): void
    {
        $this->store->update(self::KEY, function (array &$state) {
            $state = array_replace($state, $this->state(true));
            $state['replacements'][0]['operations'][0]['completed'] = ['by' => 9, 'at' => '2026-11-17T12:00:00Z'];
        });
        $data = ['request_id' => (string) Str::uuid(), 'source_reference' => 'replacement-op', 'net_minutes' => '12'];
        $this->service->recordReplacementTime(self::KEY, $data, $this->admin);
        $completed = $this->store->read(self::KEY)['replacements'][0]['operations'][0]['completed'];
        $this->assertSame(9, $completed['by']);
        $this->assertSame('12.000000', $completed['net_minutes']);
        $data['request_id'] = (string) Str::uuid();
        $this->expectException(RuntimeException::class);
        $this->service->recordReplacementTime(self::KEY, $data, $this->admin);
    }
}
