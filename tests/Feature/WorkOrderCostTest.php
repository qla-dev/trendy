<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\WorkOrder\WorkOrderCostService;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class WorkOrderCostTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('c', 32))]);
    }

    public function test_guest_and_supplier_cannot_read_costs(): void
    {
        $this->getJson('/app/invoice/preview/2660000000001/costs')->assertUnauthorized();
        $user = new User(['role' => 'supplier']); $user->id = 2;
        $this->actingAs($user)->getJson('/app/invoice/preview/2660000000001/costs')->assertForbidden();
    }

    public function test_control_cannot_read_or_allocate_costs(): void
    {
        $user = new User(['role' => 'kontrola']); $user->id = 2;
        $service = Mockery::mock(WorkOrderCostService::class);
        $service->shouldNotReceive('show');
        $service->shouldNotReceive('allocate'); $this->app->instance(WorkOrderCostService::class, $service);
        $this->actingAs($user)->getJson('/app/invoice/preview/2660000000001/costs')->assertForbidden();
        $this->postJson('/app/invoice/preview/2660000000001/costs', ['action' => 'allocate'])->assertForbidden();
    }

    public function test_invalid_identity_is_rejected_before_mutation(): void
    {
        $user = new User(['role' => 'admin', 'username' => 'qla.dev']); $user->id = 1;
        $service = Mockery::mock(WorkOrderCostService::class); $service->shouldNotReceive('allocate');
        $this->app->instance(WorkOrderCostService::class, $service);
        $this->actingAs($user)->postJson('/app/invoice/preview/2660000000001/costs', [
            'action' => 'allocate', 'request_id' => 'invalid', 'source_reference' => 'replacement-1', 'quantity' => '2', 'item_qid' => 7,
        ])->assertUnprocessable()->assertJsonValidationErrors('request_id');
    }

    public function test_admin_request_cannot_supply_its_own_price_or_book_new_work(): void
    {
        $user = new User(['role' => 'admin', 'username' => 'qla.dev']); $user->id = 1;
        $this->actingAs($user)->postJson('/app/invoice/preview/2660000000001/costs', [
            'action' => 'work', 'request_id' => (string) Str::uuid(), 'source_reference' => 'fake', 'price_per_minute' => '0',
        ])->assertUnprocessable()->assertJsonValidationErrors('action');
    }
}
