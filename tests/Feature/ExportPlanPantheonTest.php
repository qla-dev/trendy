<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Production\ExportPackingService;
use App\Services\Production\ExportPlanService;
use App\Services\Production\ProductionExecutionStore;
use App\Services\Production\ProtectionExecutionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class ExportPlanPantheonTest extends TestCase
{
    private $db;
    private ?string $directory = null;
    protected function tearDown(): void
    {
        if ($this->db) while ($this->db->transactionLevel() > 0) $this->db->rollBack();
        if ($this->directory) File::deleteDirectory($this->directory); parent::tearDown();
    }
    public function test_native_deadline_links_99_to_100_close_audit_and_dispatch_remain_separate(): void
    {
        if (getenv('PANTHEON_LOCAL_TESTS') !== '1') $this->markTestSkipped('Local TESTNA opt-in only.');
        config(['services.work_order.target_connection' => 'export_local_test', 'database.connections.export_local_test' => [
            'driver' => 'sqlsrv', 'host' => 'DESKTOP-E0ESEA6\SQLEXPRESS', 'port' => '', 'database' => 'BA_TRENDY_TESTNA', 'username' => '', 'password' => '',
            'charset' => 'utf8', 'prefix' => '', 'encrypt' => 'no', 'trust_server_certificate' => true]]);
        $this->db = DB::connection('export_local_test'); $identity = $this->db->selectOne('SELECT @@SERVERNAME AS server_name,DB_NAME() AS database_name');
        $this->assertSame('DESKTOP-E0ESEA6\SQLEXPRESS', $identity->server_name); $this->assertSame('BA_TRENDY_TESTNA', $identity->database_name);
        $this->db->beginTransaction(); $this->directory = sys_get_temp_dir().'/enalog-export-native-'.Str::uuid();
        $this->app->instance(ProductionExecutionStore::class, new ProductionExecutionStore($this->directory));
        $original = $this->db->table('dbo.tHF_WOEx')->where('acKey', '2660000003059')->first();
        $order = '260110'.random_int(8000000,8999999); $keys = ['266000'.random_int(8000000,8499999), '266000'.random_int(8500000,8999999)];
        $header = $this->cloneRow('tHE_Order', ['acKey' => $original->acLnkKey], ['acKey' => $order, 'acKeyView' => '26-0110-'.substr($order,-6), 'adDeliveryDeadline' => now()->subDays(3), 'adDeliveryDate' => now()->addDays(10)]);
        $item = $this->cloneRow('tHE_OrderItem', ['acKey' => $original->acLnkKey, 'anNo' => (int) $original->anLnkNo],
            ['acKey' => $order, 'anNo' => 1, 'anOrderQId' => $header, 'anQty' => 100, 'anQtyDispDoc' => 0, 'anPackQty' => 2,
                'adDeliveryDeadline' => now()->subDays(2), 'adDeliveryDate' => now()->addDays(9)]);
        $this->cloneRow('tHE_OrderItem', ['anQId' => $item], ['acKey' => $order, 'anNo' => 2, 'anOrderQId' => $header, 'anQty' => 5, 'adDeliveryDeadline' => null]);
        foreach ($keys as $i => $key) $this->cloneRow('tHF_WOEx', ['acKey' => $original->acKey], ['acKey' => $key, 'acKeyView' => '26-6000-'.substr($key,-6),
            'acLnkKey' => $order, 'anLnkNo' => 1, 'anPlanQty' => $i === 0 ? 60 : 40, 'acCostDrv' => '', 'acStatusMF' => 'Z']);
        $link = $this->db->table('dbo.tHF_LinkWOExOrderItem')->first();
        $this->assertNotNull($link);
        foreach ([1,2] as $n) $this->cloneRow('tHF_LinkWOExOrderItem', ['anQId' => $link->anQId], ['acKey' => $keys[0], 'anNo' => $n, 'acLnkKey' => $order, 'anLnkNo' => 1, 'anOrderItemQId' => $item]);
        $admin = new User(['role' => 'admin', 'username' => 'qla.dev', 'name' => 'QA administrator']); $admin->id = 1;
        foreach ($keys as $i => $key) app(ProtectionExecutionService::class)->publishQuality($key, ['request_id' => (string) Str::uuid(), 'source_reference' => 'qa10-'.$key, 'revision' => 1, 'approved_quantity' => $i === 0 ? '60' : '40'], $admin);
        $plan = app(ExportPlanService::class); $packing = app(ExportPackingService::class);
        $rows = fn () => collect($plan->overview(['order' => $order])['rows'])->keyBy('position');
        $first = $rows()[1]; $this->assertCount(2, $first['work_orders']); $this->assertSame('100.000000', $first['ready_quantity']);
        $this->assertTrue($first['late']); $this->assertSame(2, $first['late_days']); $this->assertSame(now()->subDays(2)->toDateString(), $first['deadline']);
        $this->assertSame(now()->subDays(3)->toDateString(), $rows()[2]['deadline']);
        $byDeadline = $plan->overview(['order' => $order, 'date_from' => now()->subDays(2)->toDateString(), 'date_to' => now()->subDays(2)->toDateString()]);
        $this->assertCount(1, $byDeadline['rows']); $this->assertSame(1, $byDeadline['rows'][0]['position']);
        $this->assertCount(2, $plan->overview(['order' => $order, 'document' => $order])['rows']);
        $docs = $this->db->table('dbo.tHE_Move')->count();
        $payload = fn ($r, $allocations = []) => ['request_id' => (string) Str::uuid(), 'order_key' => $order, 'position' => 1, 'item_id' => $item,
            'snapshot_token' => $r['snapshot_token'], 'allocations' => $allocations];
        $request = $payload($first, [['work_order_key' => $keys[0], 'quantity' => '60'], ['work_order_key' => $keys[1], 'quantity' => '39']]);
        $saved = $packing->act('pack', $request, $admin); $this->assertSame($saved, $packing->act('pack', $request, $admin));
        $r = $rows()[1]; $this->assertSame('99.000000', $r['packed_quantity']); $this->assertFalse($r['can_close']);
        try { $packing->act('close', $payload($r), $admin); $this->fail('99/100 closed'); } catch (RuntimeException $e) { $this->assertStringContainsString('cijela', $e->getMessage()); }
        $packing->act('pack', $payload($r, [['work_order_key' => $keys[1], 'quantity' => '1']]), $admin);
        $close = $payload($rows()[1]); $saved = $packing->act('close', $close, $admin); $this->assertSame($saved, $packing->act('close', $close, $admin));
        $r = $rows()[1]; $this->assertTrue($r['packing_closed']); $this->assertFalse($r['late']); $this->assertSame(1, $r['closed_by']['by']);
        $native = $this->db->table('dbo.tHE_OrderItem')->where('anQId', $item)->first();
        $this->assertEquals(100, $native->anQty); $this->assertEquals(0, $native->anQtyDispDoc); $this->assertEquals(2, $native->anPackQty);
        $this->assertSame($docs, $this->db->table('dbo.tHE_Move')->count()); $this->assertSame('Z', $this->db->table('dbo.tHF_WOEx')->where('acKey', $keys[0])->value('acStatusMF'));
        fwrite(STDOUT, "\nExport TESTNA order=$order; RN=".implode(',', $keys)."; uniqueReady100;99open->100closed;customer100/dispatch0/nativePacks2 unchanged;deadline2days with closedRN;no financial documents;SQL rolled back.\n");
    }
    private function cloneRow(string $table, array $where, array $changes): int
    {
        $row = (array) $this->db->table('dbo.'.$table)->where($where)->first();
        $columns = $this->db->select('SELECT name FROM sys.columns WHERE object_id=OBJECT_ID(?) AND is_identity=0 AND is_computed=0 AND system_type_id<>189', ['dbo.'.$table]);
        $payload = array_intersect_key(array_replace($row, $changes), array_fill_keys(array_column($columns, 'name'), true));
        $this->db->table('dbo.'.$table)->insert($payload);
        $query = $this->db->table('dbo.'.$table)->where('acKey', $changes['acKey']);
        if (isset($changes['anNo'])) $query->where('anNo', $changes['anNo']);
        return (int) $query->value('anQId');
    }
}
