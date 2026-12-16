<?php

namespace Tests\Unit;

use App\Services\Production\ProtectionExecutionService;
use App\Services\WorkOrder\PantheonRemainderGateway;
use App\Services\WorkOrder\WorkOrderReadinessService;
use App\Services\WorkOrder\WorkOrderScrapService;
use App\Services\WorkOrder\WorkOrderScrapStore;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class WorkOrderReadinessTest extends TestCase
{
    private const KEY = '2660000999019';
    private string $directory;
    private WorkOrderScrapStore $store;
    private WorkOrderReadinessService $service;
    private array $ready;
    private array $sources = [];
    private array $items;
    private array $order = ['acKey' => self::KEY, 'anPlanQty' => '80', 'anPlanScrapQty' => '0', 'anPlanWasteQty' => '0', 'acStatusMF' => 'R', 'acCostDrv' => ''];

    protected function setUp(): void
    {
        parent::setUp(); $this->directory = sys_get_temp_dir() . '/enalog-readiness-' . Str::uuid(); $this->store = new WorkOrderScrapStore($this->directory);
        $gateway = Mockery::mock(PantheonRemainderGateway::class); $gateway->shouldReceive('order')->andReturnUsing(fn () => $this->order);
        $gateway->shouldReceive('wip')->andReturn('WIP'); $gateway->shouldReceive('sources')->andReturnUsing(fn () => $this->sources);
        $gateway->shouldReceive('items')->andReturnUsing(fn () => $this->items); $gateway->shouldReceive('findReturnDocument')->andReturn(['key' => '1U00']);
        $protection = Mockery::mock(ProtectionExecutionService::class);
        $protection->shouldReceive('packingReadiness')->andReturnUsing(fn () => [self::KEY => $this->ready]);
        $this->ready = ['quality' => ['revision' => 1], 'approved_quantity' => '80', 'packing_ready_quantity' => '80', 'sent_quantity' => '0', 'hold_reason' => null];
        $this->items = [['id' => 1, 'code' => 'OP30', 'name' => 'Obrada', 'operation' => true, 'checkpoint' => false, 'finished' => false, 'norm' => '1', 'statement' => ''],
            ['id' => 2, 'code' => 'MAT', 'name' => 'Materijal', 'operation' => false, 'checkpoint' => false, 'finished' => false, 'norm' => '.2', 'statement' => '']];
        $this->service = new WorkOrderReadinessService($this->store, $gateway, new WorkOrderScrapService($this->store), $protection);
    }
    protected function tearDown(): void { File::deleteDirectory($this->directory); parent::tearDown(); }
    private function operations(): array { return [['item_qid' => 1]]; }
    private function materials(string $quantity = '16'): array { return [['item_qid' => 2, 'code' => 'MAT', 'quantity' => $quantity, 'requires_close_time_preparation' => false]]; }

    public function test_approved_unprotected_goods_still_require_actual_operation_and_material_data(): void
    {
        try { $this->service->assertCanClose($this->order, [], []); $this->fail('Missing actual data accepted'); }
        catch (RuntimeException $exception) { $this->assertStringContainsString('OP30', $exception->getMessage()); $this->assertStringContainsString('MAT', $exception->getMessage()); }
        $this->service->assertCanClose($this->order, $this->operations(), $this->materials()); $this->assertTrue(true);
    }

    public function test_missing_control_and_protection_return_block_without_erasing_entered_work(): void
    {
        $this->store->update(self::KEY, function (array &$state) { $state['plan_changes'][] = ['after_quantity' => '80']; });
        $this->ready['quality'] = null; $this->ready['approved_quantity'] = '0'; $this->ready['packing_ready_quantity'] = '0'; $this->order['acCostDrv'] = 'Lakiranje';
        $this->expectException(RuntimeException::class); $this->service->assertCanClose($this->order, $this->operations(), $this->materials());
    }

    public function test_unconsumed_preparation_must_be_used_or_returned_and_another_orders_stock_cannot_fill_the_gap(): void
    {
        $this->sources = [['document_type' => '2005', 'receiver' => 'WIP', 'receiver_stock' => 'Y', 'issuer_stock' => 'Y', 'code' => 'MAT', 'quantity' => '20']];
        foreach (['16', '21'] as $qty) {
            try { $this->service->assertCanClose($this->order, $this->operations(), $this->materials($qty)); $this->fail('Unbalanced owner preparation accepted'); }
            catch (RuntimeException $exception) { $this->assertNotEmpty($exception->getMessage()); }
        }
        $this->service->assertCanClose($this->order, $this->operations(), $this->materials('20')); $this->assertTrue(true);
    }

    public function test_waiting_correction_is_an_operational_blocker(): void
    {
        $this->store->update(self::KEY, function (array &$state) { $state['remainders']['x'] = ['id' => 'x', 'reference' => 'OST-X', 'status' => 'awaiting_correction', 'origin' => 'issued']; });
        $this->assertStringContainsString('korekciju', implode(' ', $this->service->show(self::KEY)['blockers']));
    }

    public function test_manual_receipts_cannot_overstate_good_quantity_or_invent_unconfirmed_scrap(): void
    {
        try { $this->service->assertCanClose($this->order, $this->operations(), $this->materials(), [['target' => 'vp', 'quantity' => '100']]); $this->fail('Excess receipt accepted'); }
        catch (RuntimeException $exception) { $this->assertStringContainsString('neto', $exception->getMessage()); }
        $this->expectException(RuntimeException::class);
        $this->service->assertCanClose($this->order, $this->operations(), $this->materials(), [['target' => 'vp', 'quantity' => '80'], ['target' => 'scrap', 'quantity' => '2']]);
    }
}
