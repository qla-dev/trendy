<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Production\ProtectionExecutionService;
use Mockery;
use Tests\TestCase;

class ProtectionExecutionTest extends TestCase
{
    protected function setUp(): void { parent::setUp(); config(['app.key' => 'base64:' . base64_encode(str_repeat('p', 32))]); }

    public function test_guest_and_supplier_cannot_read_operational_lists_or_providers(): void
    {
        $this->getJson('/app/protections/execution/data')->assertUnauthorized();
        $user = new User(['role' => 'supplier']); $user->id = 2;
        $this->actingAs($user)->getJson('/app/protections/execution/data')->assertForbidden();
        $this->getJson('/app/protections/execution/providers')->assertForbidden();
        $this->postJson('/app/protections/execution/dispatch', [])->assertForbidden();
    }

    public function test_control_cannot_read_or_confirm_a_physical_dispatch(): void
    {
        $user = new User(['role' => 'kontrola']); $user->id = 2;
        $service = Mockery::mock(ProtectionExecutionService::class);
        $service->shouldNotReceive('overview');
        $service->shouldNotReceive('dispatch');
        $this->app->instance(ProtectionExecutionService::class, $service);
        $this->actingAs($user)->getJson('/app/protections/execution/data')->assertForbidden();
        $this->postJson('/app/protections/execution/dispatch', [])->assertForbidden();
    }

    public function test_invalid_request_is_rejected_before_service_mutation(): void
    {
        $user = new User(['role' => 'admin', 'username' => 'qla.dev']); $user->id = 1;
        $service = Mockery::mock(ProtectionExecutionService::class); $service->shouldReceive('permissions')->andReturn(['dispatch' => true]); $service->shouldNotReceive('dispatch');
        $this->app->instance(ProtectionExecutionService::class, $service);
        $this->actingAs($user)->postJson('/app/protections/execution/dispatch', ['request_id' => 'bad', 'provider_id' => 7,
            'dispatched_at' => '2026-11-18', 'lines' => [['work_order_key' => '2660000999008', 'quantity' => '1']]])
            ->assertUnprocessable()->assertJsonValidationErrors('request_id');
    }

    public function test_there_is_no_http_shortcut_for_manually_approving_control(): void
    {
        $user = new User(['role' => 'admin', 'username' => 'qla.dev']); $user->id = 1;
        $this->actingAs($user)->postJson('/app/protections/execution/quality', ['approved_quantity' => '100'])->assertNotFound();
    }
}
