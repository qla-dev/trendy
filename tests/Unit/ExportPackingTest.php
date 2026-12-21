<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\Production\ExportPackingService;
use App\Services\Production\ExportPlanService;
use App\Services\Production\PantheonExportSource;
use App\Services\Production\ProductionExecutionStore;
use App\Services\Production\ProtectionExecutionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class ExportPackingTest extends TestCase
{
    private string $directory;
    private ProductionExecutionStore $store;
    private ExportPlanService $plan;
    private ExportPackingService $packing;
    private array $position;
    private array $ready;
    private array $keys = ['2660000999031', '2660000999032'];
    private User $admin;
    private array $units;

    protected function setUp(): void
    {
        parent::setUp(); Carbon::setTestNow(Carbon::parse('2026-11-18 15:00:00', 'Europe/Sarajevo'));
        $this->directory = sys_get_temp_dir() . '/enalog-export-pack-' . Str::uuid(); $this->store = new ProductionExecutionStore($this->directory);
        $this->position = ['id' => 10, 'reference' => '2601100999031/1', 'order_key' => '2601100999031', 'order_number' => '26-0110-999031', 'position' => 1,
            'required_quantity' => '100.000000', 'dispatched_quantity' => '0.000000', 'native_package_quantity' => '2.000000', 'code' => 'PROD', 'unit' => 'KO',
            'customer' => 'Kupac', 'customer_document' => 'PO-31', 'deadline' => '2026-11-16', 'planned_delivery_date' => '2026-11-20'];
        $this->ready = []; $this->units = array_fill_keys($this->keys, 'KO');
        foreach ($this->keys as $i => $key) $this->ready[$key] = ['packing_ready_quantity' => $i === 0 ? '60.000000' : '40.000000', 'hold_reason' => null,
            'work_order' => ['number' => $key, 'status' => 'Z', 'product_code' => 'PROD', 'order_positions' => [['order_key' => $this->position['order_key'], 'position' => 1]]]];
        $source = Mockery::mock(PantheonExportSource::class);
        $source->shouldReceive('position')->andReturnUsing(fn () => $this->position); $source->shouldReceive('bindings')->andReturnUsing(fn () => [$this->position['reference'] => $this->keys]);
        $source->shouldReceive('lockWorkOrders')->andReturnNull(); $source->shouldReceive('units')->andReturnUsing(fn () => $this->units);
        $db = Mockery::mock(ConnectionInterface::class); $db->shouldReceive('transaction')->andReturnUsing(fn ($callback) => $callback()); $source->shouldReceive('connection')->andReturn($db);
        $protection = Mockery::mock(ProtectionExecutionService::class); $protection->shouldReceive('packingReadiness')->andReturnUsing(function ($keys, $lockedState) {
            $this->assertIsArray($lockedState); return $this->ready;
        });
        $this->plan = new ExportPlanService($source, $this->store, $protection); $this->packing = new ExportPackingService($source, $this->store, $protection, $this->plan);
        $this->admin = new User(['role' => 'admin', 'name' => 'Admin']); $this->admin->id = 1;
    }
    protected function tearDown(): void { Carbon::setTestNow(); File::deleteDirectory($this->directory); parent::tearDown(); }
    private function projection(): array { return $this->plan->project($this->position, $this->keys, $this->ready, $this->units, $this->store->read()); }
    private function data(array $allocations = []): array
    {
        return ['request_id' => (string) Str::uuid(), 'order_key' => $this->position['order_key'], 'position' => 1, 'item_id' => $this->position['id'],
            'snapshot_token' => $this->projection()['snapshot_token'], 'allocations' => array_map(fn ($key, $qty) => ['work_order_key' => $key, 'quantity' => $qty], array_keys($allocations), array_values($allocations))];
    }
    private function pack(array $allocations): array { return $this->packing->act('pack', $this->data($allocations), $this->admin); }

    public function test_99_remains_open_only_100_allows_audited_close_without_dispatch_change(): void
    {
        $data = $this->data([$this->keys[0] => '60', $this->keys[1] => '39']);
        $saved = $this->packing->act('pack', $data, $this->admin); $this->assertSame($saved, $this->packing->act('pack', $data, $this->admin));
        $this->assertSame('99.000000', $this->projection()['packed_quantity']); $this->assertFalse($this->projection()['can_close']);
        try { $this->packing->act('close', $this->data(), $this->admin); $this->fail('99/100 accepted'); } catch (RuntimeException $e) { $this->assertStringContainsString('cijela', $e->getMessage()); }
        $this->pack([$this->keys[1] => '1']); $this->assertTrue($this->projection()['can_close']);
        $request = $this->data(); $closed = $this->packing->act('close', $request, $this->admin);
        $this->assertSame($closed, $this->packing->act('close', $request, $this->admin));
        $this->assertTrue($this->projection()['packing_closed']); $this->assertSame('closed', $this->projection()['status']);
        $this->assertSame(1, $closed['closure']['by']); $this->assertNotEmpty($closed['closure']['at']);
        $this->assertSame('0.000000', $this->projection()['dispatched_quantity']); $this->assertSame('2.000000', $this->projection()['native_package_quantity']);
        $this->assertCount(2, $this->projection()['events']); $this->assertCount(1, $this->projection()['closures']);
    }

    public function test_closed_rn_is_still_late_until_position_packing_is_closed(): void
    {
        $this->assertTrue($this->projection()['late']); $this->assertSame(2, $this->projection()['late_days']);
        $this->assertSame('100.000000', $this->projection()['ready_quantity']);
        $this->position['deadline'] = null; $this->assertFalse($this->projection()['late']);
    }

    public function test_multi_position_rn_is_not_counted_twice_and_cannot_be_allocated(): void
    {
        $this->ready[$this->keys[0]]['work_order']['order_positions'][] = ['order_key' => '2601100999031', 'position' => 2];
        $this->assertSame('40.000000', $this->projection()['ready_quantity']);
        $this->expectException(RuntimeException::class); $this->pack([$this->keys[0] => '1']);
    }

    public function test_snapshot_is_stable_when_native_links_arrive_in_another_order(): void
    {
        $before = $this->projection()['snapshot_token'];
        $this->keys = array_reverse($this->keys); $this->keys[] = $this->keys[0];
        $this->assertSame($before, $this->projection()['snapshot_token']);
    }

    public function test_all_allocations_reserve_the_same_cumulative_quantity_across_positions(): void
    {
        $this->store->update(function (array &$s) { $s['packing']['other/2'] = ['events' => [['allocations' => [['work_order_key' => $this->keys[0], 'quantity' => '59']]]], 'closures' => []]; });
        $this->assertSame('1.000000', $this->projection()['work_orders'][0]['available_quantity']);
        $this->expectException(RuntimeException::class); $this->pack([$this->keys[0] => '2']);
    }

    public function test_reduced_approval_invalidates_previously_closed_packing_without_erasing_audit(): void
    {
        $this->pack([$this->keys[0] => '60', $this->keys[1] => '40']); $this->packing->act('close', $this->data(), $this->admin);
        $this->ready[$this->keys[0]]['packing_ready_quantity'] = '59';
        $this->assertFalse($this->projection()['packing_closed']); $this->assertSame('review', $this->projection()['status']); $this->assertCount(1, $this->projection()['closures']);
    }

    public function test_order_quantity_increase_reopens_remaining_gap_and_keeps_customer_target(): void
    {
        $this->pack([$this->keys[0] => '60', $this->keys[1] => '40']); $this->packing->act('close', $this->data(), $this->admin);
        $this->position['required_quantity'] = '120.000000';
        $this->assertFalse($this->projection()['packing_closed']); $this->assertSame('20.000000', $this->projection()['remaining_quantity']);
        $this->assertCount(1, $this->projection()['events']);
    }

    public function test_stale_snapshot_and_failed_confirmation_preserve_earlier_progress(): void
    {
        $this->pack([$this->keys[0] => '10']); $request = $this->data([$this->keys[0] => '1']); $this->position['required_quantity'] = '101';
        try { $this->packing->act('pack', $request, $this->admin); $this->fail('Stale accepted'); } catch (RuntimeException $e) { $this->assertStringContainsString('promijenjeni', $e->getMessage()); }
        $this->assertSame('10.000000', $this->projection()['packed_quantity']); $this->assertCount(1, $this->projection()['events']);
    }

    public function test_supplier_cannot_pack_or_close(): void
    {
        $supplier = new User(['role' => 'supplier']); $supplier->id = 2;
        $this->expectException(AuthorizationException::class); $this->packing->act('pack', $this->data([$this->keys[0] => '1']), $supplier);
    }

    public function test_unit_mismatch_or_changed_position_identity_does_not_reuse_packed_quantity(): void
    {
        $this->units[$this->keys[0]] = 'KG'; $this->assertSame('40.000000', $this->projection()['ready_quantity']);
        $this->pack([$this->keys[1] => '1']); $this->position['id'] = 11;
        $this->assertSame('review', $this->projection()['status']); $this->assertFalse($this->projection()['can_close']);
    }
}
