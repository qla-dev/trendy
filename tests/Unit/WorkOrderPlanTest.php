<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\Production\ProtectionExecutionService;
use App\Services\WorkOrder\PantheonRemainderGateway;
use App\Services\WorkOrder\WorkOrderPlanService;
use App\Services\WorkOrder\WorkOrderScrapService;
use App\Services\WorkOrder\WorkOrderScrapStore;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class WorkOrderPlanTest extends TestCase
{
    private const KEY = '2660000999019';
    private string $directory;
    private WorkOrderScrapStore $store;
    private WorkOrderPlanService $service;
    private array $order;
    private array $items;
    private string $approved = '0';
    private int $updates = 0;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/enalog-plan-' . Str::uuid(); $this->store = new WorkOrderScrapStore($this->directory);
        $this->order = ['acKey' => self::KEY, 'anPlanQty' => '100.000000', 'anPlanScrapQty' => '2.000000', 'anPlanWasteQty' => '0.000000', 'acStatusMF' => 'R', 'adTimeChg' => '2026-11-01 08:00:00.000'];
        $this->items = [['id' => 2, 'code' => 'MAT', 'basis' => 0, 'norm' => '0.2', 'operation' => false]];
        $gateway = Mockery::mock(PantheonRemainderGateway::class);
        $db = Mockery::mock(ConnectionInterface::class); $db->shouldReceive('transaction')->andReturnUsing(fn ($callback) => $callback());
        $gateway->shouldReceive('connection')->andReturn($db); $gateway->shouldReceive('order')->andReturnUsing(fn () => $this->order);
        $gateway->shouldReceive('items')->andReturnUsing(fn () => $this->items); $gateway->shouldReceive('finalDocuments')->andReturn(false);
        $gateway->shouldReceive('sources')->andReturn([]);
        $gateway->shouldReceive('deliveries')->andReturnUsing(fn ($key, $qty) => [['required_quantity' => '100.000000', 'planned_coverage' => $qty, 'planned_gap' => bccomp($qty, '100', 6) < 0 ? bcsub('100', $qty, 6) : '0.000000']]);
        $gateway->shouldReceive('updatePlan')->andReturnUsing(function ($order, $qty, $scrap) {
            $this->updates++; $this->order = array_replace($this->order, ['anPlanQty' => $qty, 'anPlanScrapQty' => $scrap, 'adTimeChg' => '2026-11-18 10:00:00.000']); return $this->order;
        });
        $protection = Mockery::mock(ProtectionExecutionService::class);
        $protection->shouldReceive('packingReadiness')->andReturnUsing(fn () => [self::KEY => ['approved_quantity' => $this->approved, 'sent_quantity' => '0']]);
        $this->service = new WorkOrderPlanService($this->store, $gateway, new WorkOrderScrapService($this->store), $protection);
        $this->admin = new User(['role' => 'admin', 'name' => 'Admin']); $this->admin->id = 1;
    }

    protected function tearDown(): void { File::deleteDirectory($this->directory); parent::tearDown(); }
    private function payload(string $qty): array { return ['request_id' => (string) Str::uuid(), 'quantity' => $qty, 'reason' => 'Promjena plana kupca', 'preview_token' => $this->service->show(self::KEY, $qty)['preview_token']]; }

    public function test_reducing_rn_preserves_order_requirement_allowance_and_norm_and_exposes_gap(): void
    {
        $view = $this->service->show(self::KEY, '80');
        $this->assertSame('82.000000', $view['gross_after']);
        $this->assertSame('16.400000', $view['items'][0]['after_total']);
        $this->assertSame('100.000000', $view['deliveries'][0]['required_quantity']);
        $this->assertSame('20.000000', $view['deliveries'][0]['planned_gap']);
        $this->service->change(self::KEY, $this->payload('80'), $this->admin);
        $this->assertSame('80.000000', $this->order['anPlanQty']);
        $this->assertSame('2.000000', $this->order['anPlanScrapQty']);
        $this->assertSame('0.2', $this->items[0]['norm']);
        $this->assertCount(1, $this->store->read(self::KEY)['plan_changes']);
    }

    public function test_retries_do_not_repeat_change_and_repair_a_rolled_back_sql_commit_absolutely(): void
    {
        $before = $this->order; $data = $this->payload('80');
        $first = $this->service->change(self::KEY, $data, $this->admin);
        $this->assertSame($first, $this->service->change(self::KEY, $data, $this->admin)); $this->assertSame(1, $this->updates);
        $this->order = $before; // Simulate ledger persistence followed by a failed SQL commit.
        $this->assertSame($first, $this->service->change(self::KEY, $data, $this->admin));
        $this->assertSame('80.000000', $this->order['anPlanQty']); $this->assertSame(2, $this->updates);
        $this->assertCount(1, $this->store->read(self::KEY)['plan_changes']);
    }

    public function test_stale_impact_preview_is_rejected_before_any_update(): void
    {
        $data = $this->payload('80'); $this->items[0]['norm'] = '0.3';
        try { $this->service->change(self::KEY, $data, $this->admin); $this->fail('Stale preview accepted'); }
        catch (RuntimeException $exception) { $this->assertNotEmpty($exception->getMessage()); }
        $this->assertSame(0, $this->updates);
    }

    public function test_quantity_cannot_be_reduced_below_quality_approval(): void
    {
        $this->approved = '90';
        $this->expectException(RuntimeException::class); $this->service->change(self::KEY, $this->payload('80'), $this->admin);
    }

    public function test_existing_scrap_history_requires_reconciliation_instead_of_silently_changing_replacement_need(): void
    {
        $this->store->update(self::KEY, function (array &$state) { $state['scraps'][] = ['id' => 'existing']; });
        $this->assertNotEmpty($this->service->show(self::KEY, '80')['blockers']);
        $this->expectException(RuntimeException::class); $this->service->change(self::KEY, $this->payload('80'), $this->admin);
    }

    public function test_old_request_will_not_overwrite_a_later_successful_plan(): void
    {
        $old = $this->payload('80'); $this->service->change(self::KEY, $old, $this->admin);
        $this->service->change(self::KEY, $this->payload('90'), $this->admin);
        try { $this->service->change(self::KEY, $old, $this->admin); $this->fail('Old request reset the plan'); }
        catch (RuntimeException $exception) { $this->assertNotEmpty($exception->getMessage()); }
        $this->assertSame('90.000000', $this->order['anPlanQty']);
    }

    public function test_non_admin_cannot_change_plan(): void
    {
        $user = new User(['role' => 'proizvodnja']); $user->id = 2;
        $this->expectException(AuthorizationException::class); $this->service->change(self::KEY, [], $user);
    }
}
