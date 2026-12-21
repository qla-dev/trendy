<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\WorkOrder\WorkOrderPlanService;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class WorkOrderPlanTest extends TestCase
{
    protected function setUp(): void { parent::setUp(); config(['app.key' => 'base64:' . base64_encode(str_repeat('q', 32))]); }

    public function test_guest_and_supplier_cannot_read_plan_or_operational_readiness(): void
    {
        $this->getJson('/app/invoice/preview/2660000999019/plan')->assertUnauthorized();
        $user = new User(['role' => 'supplier']); $user->id = 2;
        $this->actingAs($user)->getJson('/app/invoice/preview/2660000999019/plan')->assertForbidden();
        $this->getJson('/app/invoice/preview/2660000999019/readiness')->assertForbidden();
        $this->postJson('/app/invoice/preview/2660000999019/remainders', [])->assertForbidden();
    }

    public function test_only_admin_can_change_header_plan(): void
    {
        $user = new User(['role' => 'proizvodnja']); $user->id = 2;
        $this->actingAs($user)->postJson('/app/invoice/preview/2660000999019/plan', [
            'request_id' => (string) Str::uuid(), 'quantity' => '80', 'reason' => 'Test', 'preview_token' => str_repeat('a', 64),
        ])->assertForbidden();
    }

    public function test_invalid_plan_identity_is_rejected_before_mutation(): void
    {
        $user = new User(['role' => 'admin', 'username' => 'qla.dev']); $user->id = 1;
        $service = Mockery::mock(WorkOrderPlanService::class); $service->shouldNotReceive('change'); $this->app->instance(WorkOrderPlanService::class, $service);
        $this->actingAs($user)->postJson('/app/invoice/preview/2660000999019/plan', [
            'request_id' => 'bad', 'quantity' => '80', 'reason' => 'Test', 'preview_token' => str_repeat('a', 64),
        ])->assertUnprocessable()->assertJsonValidationErrors('request_id');
    }

    public function test_production_cannot_confirm_warehouse_receipt_or_post_1u00(): void
    {
        $user = new User(['role' => 'proizvodnja']); $user->id = 2;
        foreach (['confirm', 'post'] as $action) $this->actingAs($user)->postJson('/app/invoice/preview/2660000999019/remainders', [
            'action' => $action, 'request_id' => (string) Str::uuid(), 'remainder_id' => (string) Str::uuid(), 'date' => '2026-11-18',
        ])->assertForbidden();
    }

    public function test_there_is_no_force_posting_or_unapproved_correction_action(): void
    {
        $user = new User(['role' => 'admin', 'username' => 'qla.dev']); $user->id = 1;
        $this->actingAs($user)->postJson('/app/invoice/preview/2660000999019/remainders', [
            'action' => 'force_correction', 'request_id' => (string) Str::uuid(),
        ])->assertUnprocessable()->assertJsonValidationErrors('action');
    }
}
