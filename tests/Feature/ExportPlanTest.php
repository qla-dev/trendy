<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Production\ExportPlanService;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class ExportPlanTest extends TestCase
{
    protected function setUp(): void { parent::setUp(); config(['app.key' => 'base64:' . base64_encode(str_repeat('q', 32))]); }
    private function user(string $role): User { $u = new User(['role' => $role, 'username' => 'qla.dev']); $u->id = 10; return $u; }
    public function test_guest_and_supplier_cannot_view_export_plan(): void
    {
        $this->getJson('/app/production/plan/export-plan/data')->assertUnauthorized();
        $this->actingAs($this->user('supplier'))->getJson('/app/production/plan/export-plan/data')->assertForbidden();
    }
    public function test_other_admin_and_non_admin_qla_dev_cannot_view_export_plan(): void
    {
        $otherAdmin = new User(['role' => 'admin', 'username' => 'admin', 'email' => 'colakovic.vedad@qla.dev']);
        $this->actingAs($otherAdmin)->getJson('/app/production/plan/export-plan/data')->assertForbidden();
        $this->actingAs($this->user('user'))->getJson('/app/production/plan/export-plan/data')->assertForbidden();
    }

    public function test_invalid_dates_group_and_status_are_rejected_before_querying_pantheon(): void
    {
        $plan = Mockery::mock(ExportPlanService::class); $plan->shouldNotReceive('overview'); $this->app->instance(ExportPlanService::class, $plan);
        $this->actingAs($this->user('admin'))->getJson('/app/production/plan/export-plan/data?group=sql&status=anything&date_from=invalid')
            ->assertUnprocessable()->assertJsonValidationErrors(['group', 'status', 'date_from']);
    }
    public function test_control_cannot_mutate_packing_even_with_valid_payload(): void
    {
        $this->actingAs($this->user('kontrola'))->postJson('/app/production/plan/export-plan/packing', ['action' => 'close', 'request_id' => (string) Str::uuid(),
            'order_key' => '2601100999031', 'position' => 1, 'item_id' => 1, 'snapshot_token' => str_repeat('a', 64)])->assertForbidden();
    }
    public function test_invalid_request_and_unknown_force_action_are_rejected(): void
    {
        $this->actingAs($this->user('admin'))->postJson('/app/production/plan/export-plan/packing', ['action' => 'force_close', 'request_id' => 'bad'])
            ->assertUnprocessable()->assertJsonValidationErrors(['action', 'request_id']);
    }
}
