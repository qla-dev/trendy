<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\Production\PantheonProductionSource;
use App\Services\Production\ProductionExecutionStore;
use App\Services\Production\ProtectionExecutionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class ProtectionExecutionTest extends TestCase
{
    private const A = '2660000999008';
    private const B = '2660000999009';
    private string $directory;
    private ProductionExecutionStore $store;
    private ProtectionExecutionService $service;
    private $source;
    private array $orders;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/enalog-protection-' . Str::uuid();
        $this->store = new ProductionExecutionStore($this->directory);
        $this->source = Mockery::mock(PantheonProductionSource::class);
        $db = Mockery::mock(ConnectionInterface::class); $db->shouldReceive('transaction')->andReturnUsing(fn ($callback) => $callback());
        $this->source->shouldReceive('connection')->andReturn($db);
        $this->orders = [self::A => $this->order(self::A), self::B => $this->order(self::B)];
        $this->source->shouldReceive('workOrders')->andReturnUsing(fn ($keys) => array_intersect_key($this->orders, array_flip($keys)));
        $this->source->shouldReceive('provider')->with(7)->andReturn(['id' => 7, 'code' => 'IZV', 'name' => 'Izvođač'])->byDefault();
        $this->source->shouldReceive('provider')->with(99)->andReturnNull();
        $this->source->shouldReceive('candidates')->andReturn(['keys' => [self::A, self::B], 'total' => 2, 'page' => 1, 'per_page' => 50]);
        $this->service = new ProtectionExecutionService($this->store, $this->source);
        $this->admin = new User(['role' => 'admin', 'name' => 'Admin']); $this->admin->id = 1;
    }

    protected function tearDown(): void { File::deleteDirectory($this->directory); parent::tearDown(); }

    private function order(string $key): array
    {
        return ['key' => $key, 'number' => 'RN-' . $key, 'product_code' => 'PROD', 'plan_quantity' => '100.000000', 'status' => 'R',
            'protection_code' => 'Lakiranje', 'protection' => ['id' => 5, 'code' => 'Lakiranje', 'name' => 'Lakiranje', 'weeks' => 3],
            'order_positions' => [['order_key' => '2601100000001', 'position' => 1, 'order_item_qid' => 100]]];
    }

    private function quality(string $key, string $quantity = '10', int $revision = 1): array
    {
        return $this->service->publishQuality($key, ['request_id' => (string) Str::uuid(), 'source_reference' => 'finding-' . $key . '-' . $revision,
            'revision' => $revision, 'approved_quantity' => $quantity], $this->admin);
    }

    private function payload(array $quantities): array
    {
        return ['request_id' => (string) Str::uuid(), 'provider_id' => 7, 'dispatched_at' => $this->service->today(),
            'lines' => array_map(fn ($key, $quantity) => ['work_order_key' => $key, 'quantity' => $quantity], array_keys($quantities), array_values($quantities))];
    }

    private function dispatch(array $quantities): string
    {
        return $this->service->dispatch($this->payload($quantities), $this->admin)['handover_id'];
    }

    private function receive(string $id, array $quantities): array
    {
        return $this->service->receive(['request_id' => (string) Str::uuid(), 'handover_id' => $id, 'returned_at' => $this->service->today(),
            'lines' => array_map(fn ($line, $quantity) => ['line_id' => $line, 'quantity' => $quantity], array_keys($quantities), array_values($quantities))], $this->admin);
    }

    public function test_native_plan_is_not_quality_approval(): void
    {
        $ready = $this->service->packingReadiness([self::A])[self::A];
        $this->assertSame('0.000000', $ready['ready_quantity']);
        $this->assertNotNull($ready['hold_reason']);
        $this->expectException(RuntimeException::class); $this->dispatch([self::A => '1']);
    }

    public function test_one_list_sends_two_orders_and_partial_returns_release_only_returned_goods(): void
    {
        $this->quality(self::A, '10'); $this->quality(self::B, '5');
        $id = $this->dispatch([self::A => '6', self::B => '4']);
        $list = $this->store->read()['handovers'][$id];
        $this->assertCount(2, $list['lines']); $this->assertSame(7, $list['provider']['id']);
        $this->assertSame((new \DateTimeImmutable($list['dispatched_at']))->modify('+3 weeks')->format('Y-m-d'), $list['lines'][0]['expected_return_at']);
        $this->receive($id, [$list['lines'][0]['id'] => '2']);
        $ready = $this->service->packingReadiness([self::A, self::B]);
        $this->assertSame('4.000000', $ready[self::A]['ready_quantity']);
        $this->assertSame('2.000000', $ready[self::A]['packing_ready_quantity']);
        $this->assertSame('0.000000', $ready[self::B]['packing_ready_quantity']);
        $view = $this->service->overview()['handovers'][0];
        $this->assertSame('2.000000', $view['returned_quantity']);
        $this->assertSame('8.000000', $view['remaining_quantity']);
        $this->assertFalse($view['complete']);
        $this->receive($id, [$list['lines'][0]['id'] => '4', $list['lines'][1]['id'] => '4']);
        $this->assertTrue($this->service->overview()['handovers'][0]['complete']);
    }

    public function test_over_limit_in_one_line_does_not_send_the_other_line(): void
    {
        $this->quality(self::A, '10'); $this->quality(self::B, '5');
        try { $this->dispatch([self::A => '6', self::B => '6']); $this->fail('Oversend accepted'); }
        catch (RuntimeException $exception) { $this->assertNotEmpty($exception->getMessage()); }
        $this->assertSame([], $this->store->read()['handovers']);
    }

    public function test_dispatch_retry_and_another_service_instance_cannot_duplicate_or_oversend(): void
    {
        $this->quality(self::A, '10'); $data = $this->payload([self::A => '6']);
        $first = $this->service->dispatch($data, $this->admin);
        $other = new ProtectionExecutionService(new ProductionExecutionStore($this->directory), $this->source);
        $this->assertSame($first, $other->dispatch($data, $this->admin));
        $this->assertCount(1, $this->store->read()['handovers']);
        $this->expectException(RuntimeException::class); $other->dispatch($this->payload([self::A => '5']), $this->admin);
    }

    public function test_return_retry_is_idempotent_and_cannot_exceed_remainder(): void
    {
        $this->quality(self::A); $id = $this->dispatch([self::A => '6']);
        $line = $this->store->read()['handovers'][$id]['lines'][0]['id'];
        $data = ['request_id' => (string) Str::uuid(), 'handover_id' => $id, 'returned_at' => $this->service->today(), 'lines' => [['line_id' => $line, 'quantity' => '2']]];
        $first = $this->service->receive($data, $this->admin);
        $this->assertSame($first, $this->service->receive($data, $this->admin));
        $this->assertCount(1, $this->store->read()['handovers'][$id]['returns']);
        $this->expectException(RuntimeException::class); $this->receive($id, [$line => '5']);
    }

    public function test_unknown_or_cross_list_return_line_leaves_the_entire_return_unchanged(): void
    {
        $this->quality(self::A); $id = $this->dispatch([self::A => '6']);
        $line = $this->store->read()['handovers'][$id]['lines'][0]['id'];
        try { $this->receive($id, [$line => '2', (string) Str::uuid() => '1']); $this->fail('Unknown return accepted'); }
        catch (RuntimeException $exception) { $this->assertNotEmpty($exception->getMessage()); }
        $this->assertSame([], $this->store->read()['handovers'][$id]['returns']);
    }

    public function test_unprotected_approved_goods_are_ready_for_packing_without_a_shipment(): void
    {
        $this->orders[self::A]['protection'] = null; $this->orders[self::A]['protection_code'] = '';
        $this->quality(self::A, '8');
        $ready = $this->service->packingReadiness([self::A])[self::A];
        $this->assertSame('8.000000', $ready['packing_ready_quantity']);
        $this->assertSame('0.000000', $ready['ready_quantity']);
    }

    public function test_revoked_quality_or_changed_protection_holds_packing_but_does_not_prevent_physical_return(): void
    {
        $this->quality(self::A); $id = $this->dispatch([self::A => '6']);
        $line = $this->store->read()['handovers'][$id]['lines'][0]['id'];
        $this->receive($id, [$line => '2']); $this->quality(self::A, '4', 2);
        $ready = $this->service->packingReadiness([self::A])[self::A];
        $this->assertSame('0.000000', $ready['packing_ready_quantity']); $this->assertNotNull($ready['hold_reason']);
        $this->receive($id, [$line => '1']);
        $this->quality(self::A, '10', 3); $this->orders[self::A]['protection']['id'] = 9;
        $this->assertSame('0.000000', $this->service->packingReadiness([self::A])[self::A]['packing_ready_quantity']);
        $this->receive($id, [$line => '3']);
        $this->assertTrue($this->service->overview()['handovers'][0]['complete']);
    }

    public function test_quality_revision_is_cumulative_and_request_identity_is_bound_to_work_order(): void
    {
        $data = ['request_id' => (string) Str::uuid(), 'source_reference' => 'finding', 'revision' => 1, 'approved_quantity' => '10'];
        $first = $this->service->publishQuality(self::A, $data, $this->admin);
        $this->assertSame($first, $this->service->publishQuality(self::A, $data, $this->admin));
        $this->quality(self::A, '12', 2);
        $this->assertSame('12.000000', $this->service->packingReadiness([self::A])[self::A]['approved_quantity']);
        $this->expectException(RuntimeException::class); $this->service->publishQuality(self::B, $data, $this->admin);
    }

    public function test_deactivated_provider_does_not_break_successful_dispatch_retry(): void
    {
        $this->quality(self::A); $data = $this->payload([self::A => '6']);
        $first = $this->service->dispatch($data, $this->admin);
        $this->source->shouldReceive('provider')->with(7)->andReturnNull();
        $this->assertSame($first, $this->service->dispatch($data, $this->admin));
        $this->expectException(RuntimeException::class); $this->dispatch([self::A => '1']);
    }

    public function test_production_can_dispatch_but_cannot_publish_quality(): void
    {
        $user = new User(['role' => 'proizvodnja']); $user->id = 2;
        $this->assertTrue($this->service->permissions($user)['dispatch']);
        $this->expectException(AuthorizationException::class); $this->service->publishQuality(self::A, [], $user);
    }

    public function test_supplier_cannot_dispatch(): void
    {
        $user = new User(['role' => 'supplier']); $user->id = 2;
        $this->expectException(AuthorizationException::class); $this->service->dispatch([], $user);
    }

    public function test_quality_cannot_exceed_plan_or_reuse_a_stale_revision(): void
    {
        $this->quality(self::A, '10');
        foreach ([['approved_quantity' => '101', 'revision' => 2], ['approved_quantity' => '12', 'revision' => 1]] as $input) {
            try {
                $this->service->publishQuality(self::A, $input + ['request_id' => (string) Str::uuid(), 'source_reference' => 'next-finding'], $this->admin);
                $this->fail('Invalid quality snapshot accepted');
            } catch (RuntimeException $exception) { $this->assertNotEmpty($exception->getMessage()); }
        }
        $this->assertSame('10.000000', $this->service->packingReadiness([self::A])[self::A]['approved_quantity']);
    }

    public function test_fractional_quantities_keep_exact_balances(): void
    {
        $this->quality(self::A, '1,5'); $id = $this->dispatch([self::A => '.75']);
        $line = $this->store->read()['handovers'][$id]['lines'][0]['id'];
        $this->receive($id, [$line => '.25']);
        $ready = $this->service->packingReadiness([self::A])[self::A];
        $this->assertSame('0.750000', $ready['ready_quantity']);
        $this->assertSame('0.500000', $ready['outstanding_quantity']);
        $this->assertSame('0.250000', $ready['packing_ready_quantity']);
    }

    public function test_future_dispatch_and_return_before_dispatch_are_rejected_without_partial_events(): void
    {
        $this->quality(self::A);
        $payload = $this->payload([self::A => '2']); $payload['dispatched_at'] = (new \DateTimeImmutable($this->service->today()))->modify('+1 day')->format('Y-m-d');
        try { $this->service->dispatch($payload, $this->admin); $this->fail('Future dispatch accepted'); }
        catch (\InvalidArgumentException $exception) { $this->assertNotEmpty($exception->getMessage()); }
        $this->assertSame([], $this->store->read()['handovers']);
        $id = $this->dispatch([self::A => '2']); $line = $this->store->read()['handovers'][$id]['lines'][0]['id'];
        try {
            $this->service->receive(['request_id' => (string) Str::uuid(), 'handover_id' => $id,
                'returned_at' => (new \DateTimeImmutable($this->service->today()))->modify('-1 day')->format('Y-m-d'),
                'lines' => [['line_id' => $line, 'quantity' => '1']]], $this->admin);
            $this->fail('Return before dispatch accepted');
        } catch (\InvalidArgumentException $exception) { $this->assertNotEmpty($exception->getMessage()); }
        $this->assertSame([], $this->store->read()['handovers'][$id]['returns']);
    }

    public function test_physical_return_keeps_working_when_native_order_is_no_longer_available(): void
    {
        $this->quality(self::A); $id = $this->dispatch([self::A => '6']);
        $line = $this->store->read()['handovers'][$id]['lines'][0]['id'];
        unset($this->orders[self::A]);
        $this->receive($id, [$line => '2']);
        $view = $this->service->overview()['handovers'][0];
        $this->assertSame('2.000000', $view['returned_quantity']);
        $this->assertSame('0.000000', $view['lines'][0]['packing_ready_quantity']);
        $this->assertNotNull($view['lines'][0]['hold_reason']);
    }

    public function test_another_actor_cannot_reuse_a_successful_request_identity(): void
    {
        $this->quality(self::A); $data = $this->payload([self::A => '2']); $this->service->dispatch($data, $this->admin);
        $other = new User(['role' => 'admin', 'name' => 'Other']); $other->id = 9;
        $this->expectException(RuntimeException::class); $this->service->dispatch($data, $other);
    }
}
