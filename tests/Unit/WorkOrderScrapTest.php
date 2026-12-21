<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\WorkOrder\WorkOrderScrapService;
use App\Services\WorkOrder\WorkOrderScrapStore;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class WorkOrderScrapTest extends TestCase
{
    private string $directory;
    private WorkOrderScrapStore $store;
    private WorkOrderScrapService $service;
    private User $admin;
    private const KEY = '2660000999999';

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/enalog-scrap-' . Str::uuid();
        $this->store = new WorkOrderScrapStore($this->directory);
        $this->service = Mockery::mock(WorkOrderScrapService::class, [$this->store])->makePartial()->shouldAllowMockingProtectedMethods();
        $connection = Mockery::mock(ConnectionInterface::class);
        $connection->shouldReceive('transaction')->andReturnUsing(fn ($callback) => $callback());
        $this->service->shouldReceive('connection')->andReturn($connection);
        $this->service->shouldReceive('workOrder')->andReturn(['acKey' => self::KEY, 'anPlanQty' => '100', 'acStatusMF' => 'R']);
        $this->service->shouldReceive('closed')->andReturn(false)->byDefault();
        $this->service->shouldReceive('persistPlannedScrap')->andReturnNull()->byDefault();
        $this->service->shouldReceive('operations')->andReturn([
            ['item_qid' => 100, 'position' => 1, 'code' => 'OP30', 'name' => 'Obrada'],
            ['item_qid' => 101, 'position' => 2, 'code' => 'OP30', 'name' => 'Druga obrada'],
        ]);
        $this->service->shouldReceive('scrapReasons')->andReturn([
            ['id' => 1, 'code' => 'RI', 'name' => ''],
            ['id' => 7, 'code' => 'OST', 'name' => 'Oštećen komad'],
        ])->byDefault();
        $this->admin = new User(['role' => 'admin', 'name' => 'Admin']);
        $this->admin->id = 1;
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);
        parent::tearDown();
    }

    private function act(string $action, array $data, ?User $user = null): array
    {
        return $this->service->act(self::KEY, $action, $data + ['request_id' => (string) Str::uuid()], $user ?? $this->admin);
    }

    private function report(string $quantity = '2'): string
    {
        return $this->act('report', ['quantity' => $quantity, 'reason' => 'Oštećeno', 'operation_qid' => 101])['event_id'];
    }

    private function replace(string $quantity = '2'): string
    {
        return $this->act('replace', ['quantity' => $quantity, 'reason' => 'Nadoknada škarta', 'operation_qids' => [101]])['event_id'];
    }

    private function complete(string $batchId): void
    {
        $batch = collect($this->store->read(self::KEY)['replacements'])->firstWhere('id', $batchId);
        $this->act('complete', ['replacement_id' => $batchId, 'operation_id' => $batch['operations'][0]['id']]);
    }

    public function test_confirmed_two_scraps_and_two_approved_replacements_produce_100_good_and_2_scrap(): void
    {
        $scrap = $this->report();
        $this->act('receive', ['scrap_id' => $scrap, 'quantity' => '1']);
        $this->act('receive', ['scrap_id' => $scrap, 'quantity' => '1']);
        $batch = $this->replace();
        $this->complete($batch);
        $this->act('inspect', ['replacement_id' => $batch, 'accepted_quantity' => '2']);
        $this->assertSame([
            ['target' => 'vp', 'quantity' => '100'], ['target' => 'scrap', 'quantity' => '2.000000'],
        ], $this->service->closingReceipts(self::KEY, '100', [['target' => 'scrap', 'quantity' => '999']]));
        $state = $this->store->read(self::KEY);
        $this->assertSame(101, $state['replacements'][0]['operations'][0]['item_qid']);
        $this->assertNotSame($state['replacements'][0]['id'], $state['replacements'][0]['operations'][0]['id']);
        $this->assertSame('0.000000', $this->service->view($state)['missing_replacement_quantity']);
    }

    public function test_retry_does_not_duplicate_a_report_and_reusing_uuid_with_changed_payload_fails(): void
    {
        $data = ['request_id' => (string) Str::uuid(), 'quantity' => '2', 'reason' => 'X'];
        $first = $this->act('report', $data);
        $this->assertSame($first, $this->act('report', $data));
        $this->assertSame($first, $this->act('report', array_reverse($data, true)));
        $this->assertCount(1, $this->store->read(self::KEY)['scraps']);
        $data['quantity'] = '3';
        $this->expectException(RuntimeException::class);
        $this->act('report', $data);
    }

    public function test_same_quality_finding_cannot_be_reported_twice_with_different_request_ids(): void
    {
        $data = ['quantity' => '2', 'reason' => 'X', 'source_reference' => 'quality-finding-10'];
        $this->act('report', $data);
        $this->expectException(RuntimeException::class);
        $this->act('report', $data);
    }

    public function test_partial_replacement_scrap_does_not_double_the_missing_good_quantity(): void
    {
        $this->report();
        $batch = $this->replace();
        $this->complete($batch);
        $this->act('inspect', ['replacement_id' => $batch, 'accepted_quantity' => '1', 'reason' => 'Jedan neispravan']);
        $view = $this->service->view($this->store->read(self::KEY));
        $this->assertSame('3.000000', $view['scrap_quantity']);
        $this->assertSame('1.000000', $view['missing_replacement_quantity']);
        $this->assertSame('1.000000', $view['unassigned_replacement_quantity']);
        $second = $this->replace('1');
        $this->complete($second);
        $this->act('inspect', ['replacement_id' => $second, 'accepted_quantity' => '1']);
        $view = $this->service->view($this->store->read(self::KEY));
        $this->assertSame('0.000000', $view['missing_replacement_quantity']);
        $this->assertCount(2, $view['scraps']);
        $this->assertCount(2, $view['replacements']);
    }

    /** @dataProvider blockedClosingStates */
    public function test_closing_blocks_unreceived_scrap_or_unresolved_replacements(string $scenario): void
    {
        $scrap = $this->report();
        if ($scenario !== 'unreceived') $this->act('receive', ['scrap_id' => $scrap, 'quantity' => '2']);
        if ($scenario === 'pending') $this->replace();
        $this->expectException(RuntimeException::class);
        $this->service->closingReceipts(self::KEY, '100', null);
    }

    public function blockedClosingStates(): array { return [['unreceived'], ['missing'], ['pending']]; }

    public function test_second_replacement_cannot_reserve_the_same_missing_quantity(): void
    {
        $this->report(); $this->replace();
        $this->expectException(RuntimeException::class); $this->replace();
    }

    public function test_receipt_cannot_exceed_reported_scrap(): void
    {
        $id = $this->report();
        $this->expectException(RuntimeException::class);
        $this->act('receive', ['scrap_id' => $id, 'quantity' => '3']);
    }

    public function test_replacement_rejects_an_operation_from_another_work_order(): void
    {
        $this->report();
        $this->expectException(RuntimeException::class);
        $this->act('replace', ['quantity' => '2', 'reason' => 'X', 'operation_qids' => [999]]);
    }

    public function test_control_cannot_approve_replacement_and_regular_user_cannot_report_scrap(): void
    {
        foreach ([['kontrola', 'replace'], ['user', 'report'], ['proizvodnja', 'replace'], ['manager', 'replace'], ['supplier', 'receive']] as [$role, $action]) {
            $user = new User(['role' => $role]); $user->id = 2;
            try { $this->act($action, [], $user); $this->fail('Role accepted: ' . $role); }
            catch (AuthorizationException $expected) { $this->assertTrue(true); }
        }
    }

    public function test_inspection_requires_all_selected_repeated_operations_completed(): void
    {
        $this->report(); $batch = $this->replace();
        $this->expectException(RuntimeException::class);
        $this->act('inspect', ['replacement_id' => $batch, 'accepted_quantity' => '2']);
    }

    public function test_posted_work_order_rejects_new_actions_but_returns_existing_retry(): void
    {
        $data = ['request_id' => (string) Str::uuid(), 'quantity' => '2', 'reason' => 'X'];
        $first = $this->act('report', $data);
        $this->service->shouldReceive('closed')->andReturn(true);
        $this->assertSame($first, $this->act('report', $data));
        $this->expectException(RuntimeException::class); $this->report();
    }

    public function test_legacy_closing_inputs_are_unchanged_without_new_operational_scrap(): void
    {
        $legacy = [['target' => 'vp', 'quantity' => '98'], ['target' => 'scrap', 'quantity' => '2']];
        $this->assertSame($legacy, $this->service->closingReceipts(self::KEY, '100', $legacy));
        $this->assertNull($this->service->closingReceipts(self::KEY, '100', null));
    }

    public function test_store_preserves_last_valid_ledger_when_callback_fails_and_survives_reopening(): void
    {
        $this->report(); $before = $this->store->read(self::KEY);
        try {
            $this->store->update(self::KEY, function (&$state) { $state['scraps'] = []; throw new RuntimeException('Failure'); });
        } catch (RuntimeException $expected) {}
        $reopened = new WorkOrderScrapStore($this->directory);
        $this->assertSame($before, $reopened->read(self::KEY));
        config(['database.connections.work_order_target.database' => 'another_database']);
        $this->assertEmpty($reopened->read(self::KEY)['scraps']);
    }

    public function test_report_atomically_approves_exact_new_quantity_and_retry_creates_neither_duplicate(): void
    {
        $this->report('3');
        $data = ['request_id' => (string) Str::uuid(), 'quantity' => '2', 'reason_id' => 7, 'auto_replace' => true];
        $result = $this->act('report', $data);
        $this->assertSame($result, $this->act('report', $data));
        $state = $this->store->read(self::KEY);
        $this->assertCount(2, $state['scraps']);
        $this->assertCount(1, $state['replacements']);
        $scrap = $state['scraps'][1]; $batch = $state['replacements'][0];
        $this->assertSame('2.000000', $batch['quantity']);
        $this->assertSame($scrap['id'], $batch['source_scrap_id']);
        $this->assertSame($batch['id'], $result['replacement_id']);
        $this->assertSame('Oštećen komad', $scrap['reason']);
        $this->assertSame(7, $scrap['reason_id']);
        $this->assertSame('OST', $scrap['reason_code']);
        $this->assertSame('Oštećen komad', $scrap['reason_name']);
        $this->assertCount(2, $batch['operations']); // Defaults to all RN operations.
        $this->assertNull($batch['inspection']);
        $this->assertSame('5.000000', $this->service->view($state)['missing_replacement_quantity']);
    }

    public function test_report_without_checkbox_does_not_approve_replacement(): void
    {
        $this->act('report', ['quantity' => '2,5', 'reason_id' => 7, 'auto_replace' => false]);
        $state = $this->store->read(self::KEY);
        $this->assertSame('2.500000', $state['scraps'][0]['quantity']);
        $this->assertEmpty($state['replacements']);
    }

    public function test_invalid_auto_replacement_operation_leaves_no_partial_finding(): void
    {
        $this->report(); $before = $this->store->read(self::KEY);
        try {
            $this->act('report', ['quantity' => '2', 'reason_id' => 7, 'auto_replace' => true, 'operation_qids' => [999]]);
            $this->fail('Invalid operation accepted');
        } catch (RuntimeException $expected) {
            $this->assertSame($before, $this->store->read(self::KEY));
        }
    }

    public function test_auto_replacement_uses_only_selected_operation_positions(): void
    {
        $this->act('report', ['quantity' => '2', 'reason_id' => 7, 'auto_replace' => true, 'operation_qids' => [101]]);
        $operations = $this->store->read(self::KEY)['replacements'][0]['operations'];
        $this->assertCount(1, $operations);
        $this->assertSame(101, $operations[0]['item_qid']);
    }

    public function test_control_cannot_forge_auto_approval_inside_report(): void
    {
        $user = new User(['role' => 'kontrola']); $user->id = 2;
        $this->expectException(AuthorizationException::class);
        $this->act('report', ['quantity' => '2', 'reason' => 'X', 'auto_replace' => true], $user);
    }

    public function test_reason_code_without_name_requires_manual_description(): void
    {
        try {
            $this->act('report', ['quantity' => '2', 'reason_id' => 1]);
            $this->fail('Unnamed reason accepted without description');
        } catch (\InvalidArgumentException $expected) {
            $this->assertEmpty($this->store->read(self::KEY)['scraps']);
        }
        $this->act('report', ['quantity' => '2', 'reason_id' => 1, 'reason' => 'Odstupanje dimenzije']);
        $scrap = $this->store->read(self::KEY)['scraps'][0];
        $this->assertSame('RI', $scrap['reason_code']);
        $this->assertSame('Odstupanje dimenzije', $scrap['reason']);
    }

    public function test_inactive_reason_is_rejected_but_original_successful_request_can_be_retried(): void
    {
        $data = ['request_id' => (string) Str::uuid(), 'quantity' => '2', 'reason_id' => 7];
        $first = $this->act('report', $data);
        $this->service->shouldReceive('scrapReasons')->andReturn([]);
        $this->assertSame($first, $this->act('report', $data));
        $this->expectException(RuntimeException::class);
        $this->act('report', ['quantity' => '2', 'reason_id' => 7]);
    }

    public function test_approved_replacement_adds_gross_quantity_without_changing_good_target(): void
    {
        $this->report(); $this->replace();
        $state = $this->store->read(self::KEY);
        $plan = $this->service->productionQuantities(['acKey' => self::KEY, 'anPlanQty' => '100', 'anPlanScrapQty' => '0'], $state);
        $this->assertSame('100.000000', $plan['good_target_quantity']);
        $this->assertSame('2.000000', $plan['planned_scrap_quantity']);
        $this->assertSame('102.000000', $plan['gross_production_quantity']);
        $this->assertTrue($plan['plan_sync_required']);
    }

    public function test_existing_native_allowance_is_retained_and_not_added_twice(): void
    {
        $this->report(); $this->replace();
        $plan = $this->service->productionQuantities(['acKey' => self::KEY, 'anPlanQty' => '100',
            'anPlanScrapQty' => '5', 'anPlanWasteQty' => '1'], $this->store->read(self::KEY));
        $this->assertSame('2.000000', $plan['approved_replacement_quantity']);
        $this->assertSame('5.000000', $plan['planned_scrap_quantity']);
        $this->assertSame('106.000000', $plan['gross_production_quantity']);
        $this->assertFalse($plan['plan_sync_required']);
    }

    public function test_retry_repairs_absolute_plan_and_never_increments_it_again(): void
    {
        $this->service->shouldReceive('persistPlannedScrap')->with(self::KEY, '2.000000', 1)->twice();
        $data = ['request_id' => (string) Str::uuid(), 'quantity' => '2', 'reason' => 'X', 'auto_replace' => true];
        $first = $this->act('report', $data);
        // The mocked database still exposes 0, like a failed SQL commit, but
        // both attempts persist the same absolute 2 rather than another +2.
        $this->assertSame($first, $this->act('report', $data));
        $this->assertCount(1, $this->store->read(self::KEY)['replacements']);
    }

    public function test_completion_records_total_net_minutes_and_catalogue_price_once(): void
    {
        $this->service->shouldReceive('operationCostRate')->with(self::KEY, 101)->once()->andReturn('1.510000');
        $this->report(); $batch = $this->replace();
        $state = $this->store->read(self::KEY);
        $id = $state['replacements'][0]['operations'][0]['id'];
        $data = ['request_id' => (string) Str::uuid(), 'replacement_id' => $batch, 'operation_id' => $id, 'net_minutes' => '12'];
        $first = $this->act('complete', $data);
        $this->assertSame($first, $this->act('complete', $data));
        $completed = $this->store->read(self::KEY)['replacements'][0]['operations'][0]['completed'];
        $this->assertSame('12.000000', $completed['net_minutes']);
        $this->assertSame('1.510000', $completed['price_per_minute']);
    }
}
