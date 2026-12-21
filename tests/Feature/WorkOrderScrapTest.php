<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\WorkOrder\WorkOrderScrapService;
use Mockery;
use Tests\TestCase;

class WorkOrderScrapTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('t', 32))]);
    }

    public function test_guest_and_supplier_cannot_read_operational_scrap(): void
    {
        $this->getJson('/app/invoice/preview/2660000000001/scrap')->assertUnauthorized();
        $user = new User(['role' => 'supplier']); $user->id = 2;
        $this->actingAs($user)->getJson('/app/invoice/preview/2660000000001/scrap')->assertForbidden();
    }

    public function test_non_admin_cannot_approve_replacement_even_with_a_valid_payload(): void
    {
        $user = new User(['role' => 'proizvodnja']); $user->id = 2;
        $this->actingAs($user)->postJson('/app/invoice/preview/2660000000001/scrap', [
            'action' => 'replace', 'request_id' => (string) \Illuminate\Support\Str::uuid(),
            'quantity' => '2', 'reason' => 'X', 'operation_qids' => [100],
        ])->assertForbidden();
    }

    public function test_invalid_request_identity_is_rejected_before_any_service_mutation(): void
    {
        $user = new User(['role' => 'admin', 'username' => 'qla.dev']); $user->id = 1;
        $service = Mockery::mock(WorkOrderScrapService::class); $service->shouldNotReceive('act');
        $this->app->instance(WorkOrderScrapService::class, $service);
        $this->actingAs($user)->postJson('/app/invoice/preview/2660000000001/scrap', [
            'action' => 'report', 'request_id' => 'invalid', 'quantity' => '1', 'reason' => 'X',
        ])->assertUnprocessable()->assertJsonValidationErrors('request_id');
    }

    public function test_control_cannot_auto_approve_by_forging_report_checkbox(): void
    {
        $user = new User(['role' => 'kontrola']); $user->id = 2;
        $this->actingAs($user)->postJson('/app/invoice/preview/2660000000001/scrap', [
            'action' => 'report', 'request_id' => (string) \Illuminate\Support\Str::uuid(),
            'quantity' => '2', 'reason' => 'X', 'auto_replace' => true,
        ])->assertForbidden();
    }
}
