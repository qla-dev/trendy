<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Production\ProductionExecutionStore;
use App\Services\Production\ProtectionExecutionService;
use App\Services\WorkOrder\PantheonMaterialPreparationService;
use App\Services\WorkOrder\PantheonRemainderGateway;
use App\Services\WorkOrder\WorkOrderClosingService;
use App\Services\WorkOrder\WorkOrderPlanService;
use App\Services\WorkOrder\WorkOrderRemainderService;
use App\Services\WorkOrder\WorkOrderScrapStore;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class WorkOrderRemainderPantheonTest extends TestCase
{
    private $db;
    private ?string $directory = null;
    protected function tearDown(): void
    {
        if ($this->db) while ($this->db->transactionLevel() > 0) $this->db->rollBack();
        if ($this->directory) File::deleteDirectory($this->directory);
        parent::tearDown();
    }

    public function test_real_plan_reduction_balanced_wip_return_and_issued_return_waiting_for_correction(): void
    {
        if (getenv('PANTHEON_LOCAL_TESTS') !== '1') $this->markTestSkipped('Local TESTNA opt-in only.');
        config(['services.work_order.target_connection' => 'remainder_local_test', 'database.connections.remainder_local_test' => [
            'driver' => 'sqlsrv', 'host' => 'DESKTOP-E0ESEA6\SQLEXPRESS', 'port' => '', 'database' => 'BA_TRENDY_TESTNA',
            'username' => '', 'password' => '', 'charset' => 'utf8', 'prefix' => '', 'encrypt' => 'no', 'trust_server_certificate' => true,
        ]]);
        $this->db = DB::connection('remainder_local_test'); DB::setDefaultConnection('remainder_local_test');
        $identity = $this->db->selectOne('SELECT @@SERVERNAME AS server_name, DB_NAME() AS database_name');
        $this->assertSame('DESKTOP-E0ESEA6\SQLEXPRESS', $identity->server_name); $this->assertSame('BA_TRENDY_TESTNA', $identity->database_name);
        $this->db->beginTransaction();
        $this->directory = sys_get_temp_dir() . '/enalog-remainder-native-' . Str::uuid();
        $this->app->instance(WorkOrderScrapStore::class, new WorkOrderScrapStore($this->directory));
        $this->app->instance(ProductionExecutionStore::class, new ProductionExecutionStore($this->directory . '/production'));
        $original = $this->db->table('dbo.tHF_WOEx')->where('acKey', '2660000003059')->first();
        $key = '266000' . random_int(8000000, 8999999); $orderKey = '260110' . random_int(8000000, 8999999);
        $orderQid = $this->cloneRow('tHE_Order', ['acKey' => $original->acLnkKey], ['acKey' => $orderKey, 'acKeyView' => '26-0110-' . substr($orderKey, 6)]);
        $this->cloneRow('tHE_OrderItem', ['acKey' => $original->acLnkKey, 'anNo' => (int) $original->anLnkNo],
            ['acKey' => $orderKey, 'anNo' => 1, 'anQty' => 100, 'anQtyDispDoc' => 0, 'anOrderQId' => $orderQid]);
        $this->cloneRow('tHF_WOEx', ['acKey' => $original->acKey], ['acKey' => $key, 'acKeyView' => '26-6000-' . substr($key, 6),
            'acLnkKey' => $orderKey, 'anLnkNo' => 1, 'anPlanQty' => 100, 'anProducedQty' => 0, 'anScrapQty' => 0, 'anPlanScrapQty' => 0,
            'anPlanWasteQty' => 0, 'acCostDrv' => '', 'acStatusMF' => 'R', 'adTimeIns' => now()]);
        $operation = $this->cloneRow('tHF_WOExItem', ['anQId' => 53467], ['acKey' => $key]);
        $material = $this->db->table('dbo.tHE_Stock as s')->join('dbo.tHE_SetItem as i', 'i.acIdent', '=', 's.acIdent')
            ->where('s.acWarehouse', 'Skladište sirovina')->where('s.anStock', '>', 100)->where('s.anLastPrice', '>', 0)
            ->whereRaw('s.anValue > 40*s.anLastPrice AND s.anLastPrice <> FLOOR(s.anLastPrice)')->first(['s.acIdent', 's.anLastPrice', 'i.anQId', 'i.acName', 'i.acUM']);
        $this->assertNotNull($material);
        // Fractional price exercises native document rounding as well as stock value.
        $code = trim($material->acIdent); $price = PantheonRemainderGateway::number($material->anLastPrice);
        $total = bcmul('20', $price, 6); $wip = config('work_order_closing.work_in_progress_warehouse');
        $item = $this->cloneRow('tHF_WOExItem', ['anQId' => 53468], ['acKey' => $key, 'acIdent' => $material->acIdent, 'acDescr' => $material->acName,
            'acUM' => $material->acUM, 'anPlanQty' => 0.2, 'anQty' => 20, 'anQty1' => 0.2, 'acIssueFinished' => 'N', 'acStatement' => 'PLANNED_BARCODE']);
        $admin = new User(['role' => 'admin', 'username' => 'qla.dev', 'name' => 'Simbad Hrnjičić']); $admin->id = 1;
        $wo = (array) $this->db->table('dbo.tHF_WOEx')->where('acKey', $key)->first();
        $prepared = app(PantheonMaterialPreparationService::class)->prepare($this->db, $wo, [['item_qid' => $item, 'ident_qid' => (int) $material->anQId,
            'code' => $code, 'name' => trim($material->acName), 'unit' => trim($material->acUM), 'quantity' => '20', 'price' => $price, 'total' => $total]], Carbon::now(), 1, $admin->name);
        // Controlled native-valued stock fixture. The old preparation helper changes
        // quantities only; this fixture models Pantheon's confirmed carrying value.
        $this->db->table('dbo.tHE_Stock')->where('acWarehouse', $wip)->where('acIdent', $code)->update(['anStock' => 20, 'anValue' => $total, 'anLastPrice' => $price]);
        $actualPreparedValue = (float) $this->db->table('dbo.tHE_Stock')->where('acWarehouse', $wip)->where('acIdent', $code)->value('anValue');
        $plans = app(WorkOrderPlanService::class); $returns = app(WorkOrderRemainderService::class);
        $preview = $plans->show($key, '80');
        $this->assertSame('20.000000', $preview['deliveries'][0]['planned_gap']);
        $change = ['request_id' => (string) Str::uuid(), 'quantity' => '80', 'reason' => 'Test smanjenja', 'preview_token' => $preview['preview_token']];
        $result = $plans->change($key, $change, $admin); $this->assertSame($result, $plans->change($key, $change, $admin));
        $this->assertEqualsWithDelta(100, (float) $this->db->table('dbo.tHE_OrderItem')->where('acKey', $orderKey)->where('anNo', 1)->value('anQty'), 0.000001);
        $source = collect($returns->show($key)['sources'])->firstWhere('document_type', '2005');
        $reported = $returns->act($key, 'report', ['request_id' => (string) Str::uuid(), 'source_item_id' => $source['id'], 'quantity' => '4',
            'dimensions' => '500 x 100 x 20 mm', 'reason' => 'Test upotrebljivog ostatka'], $admin);
        $returns->act($key, 'confirm', ['request_id' => (string) Str::uuid(), 'remainder_id' => $reported['remainder_id'], 'date' => now()->toDateString()], $admin);
        app(ProtectionExecutionService::class)->publishQuality($key, ['request_id' => (string) Str::uuid(), 'source_reference' => 'qa-final-80', 'revision' => 1, 'approved_quantity' => '80'], $admin);
        $worker = (int) $this->db->table('dbo.tHR_Prsn')->where('acActive', 'T')->value('anQId');
        $operations = [['item_qid' => $operation, 'worker_id' => $worker, 'time' => '1']];
        $materials = [['item_qid' => $item, 'code' => $code, 'quantity' => '0.2']];
        try { app(WorkOrderClosingService::class)->close($key, $operations, 1, 'vedo', $materials, null, $admin->name); $this->fail('Pending physical return allowed closing'); }
        catch (\RuntimeException $exception) { $this->assertStringContainsString('1U00', $exception->getMessage()); }
        $post = ['request_id' => (string) Str::uuid(), 'remainder_id' => $reported['remainder_id']];
        $destination = $this->db->table('dbo.tHE_Stock')->where('acWarehouse', 'Skladište viškova')->where('acIdent', $code)->first();
        $destQuantity = (float) ($destination->anStock ?? 0); $destValue = (float) ($destination->anValue ?? 0);
        $posted = $returns->act($key, 'post', $post, $admin); $this->assertSame($posted, $returns->act($key, 'post', $post, $admin));
        $stock = $this->db->table('dbo.tHE_Stock')->where('acWarehouse', $wip)->where('acIdent', $code)->first();
        $destAfter = $this->db->table('dbo.tHE_Stock')->where('acWarehouse', 'Skladište viškova')->where('acIdent', $code)->first();
        $this->assertEqualsWithDelta(16, (float) $stock->anStock, 0.000001);
        $this->assertEqualsWithDelta($destQuantity + 4, (float) $destAfter->anStock, 0.000001);
        $this->assertEqualsWithDelta($actualPreparedValue + $destValue, (float) $stock->anValue + (float) $destAfter->anValue, 0.000002);
        $header = $this->db->table('dbo.tHE_Move')->where('acKey', $posted['document']['key'])->first();
        $this->assertSame(PantheonRemainderGateway::number($header->anValue), $posted['document']['value']);
        $this->assertSame('Y', $header->acIssuerStock); $this->assertSame('Y', $header->acReceiverStock);
        $line = $this->db->table('dbo.tHE_MoveItem')->where('acKey', $header->acKey)->first();
        $this->assertSame($prepared['document_key'], trim($line->acLnkKey)); $this->assertStringContainsString('500 x 100 x 20 mm', $line->acNote);
        $closed = app(WorkOrderClosingService::class)->close($key, $operations, 1, 'vedo', $materials, null, $admin->name);
        $byType = collect($closed['documents'])->keyBy('document_type');
        $this->assertSame('80.000000', $byType['6100']['quantity']);
        $this->assertEqualsWithDelta(16, (float) $this->db->table('dbo.tHE_MoveItem')->where('acKey', $byType['6400']['document_key'])->sum('anQty'), 0.000001);
        $this->assertEqualsWithDelta(0, (float) $this->db->table('dbo.tHE_Stock')->where('acWarehouse', $wip)->where('acIdent', $code)->value('anValue'), 0.000001);
        $issued = collect($returns->show($key)['sources'])->firstWhere('document_type', '6400');
        $issuedReturn = $returns->act($key, 'report', ['request_id' => (string) Str::uuid(), 'source_item_id' => $issued['id'], 'quantity' => '1', 'dimensions' => '100 x 100 x 20 mm', 'reason' => 'Test već razduženog ostatka'], $admin);
        $returns->act($key, 'confirm', ['request_id' => (string) Str::uuid(), 'remainder_id' => $issuedReturn['remainder_id'], 'date' => now()->toDateString()], $admin);
        $this->assertSame('awaiting_correction', collect($returns->show($key)['remainders'])->firstWhere('id', $issuedReturn['remainder_id'])['status']);
        try { $returns->act($key, 'post', ['request_id' => (string) Str::uuid(), 'remainder_id' => $issuedReturn['remainder_id']], $admin); $this->fail('Issued return posted without approved correction'); }
        catch (\RuntimeException $exception) { $this->assertStringContainsString('korekciju', $exception->getMessage()); }
        $this->assertEqualsWithDelta($destQuantity + 4, (float) $this->db->table('dbo.tHE_Stock')->where('acWarehouse', 'Skladište viškova')->where('acIdent', $code)->value('anStock'), 0.000001);
        $this->assertEqualsWithDelta(100, (float) $this->db->table('dbo.tHE_OrderItem')->where('acKey', $orderKey)->where('anNo', 1)->value('anQty'), 0.000001);
        fwrite(STDOUT, "\nRemainder TESTNA RN=$key order=$orderKey:100->80,gap20;2005=" . $prepared['document_key'] . ';1U00=' . $header->acKey . ';return4,qty/value conserved;6400qty16;6100qty80;issued return waits for correction;SQL rolled back.\n');
    }

    private function cloneRow(string $table, array $where, array $overrides): int
    {
        $source = (array) $this->db->table('dbo.' . $table)->where($where)->first(); $this->assertNotEmpty($source, $table);
        $columns = $this->db->select('SELECT name FROM sys.columns WHERE object_id=OBJECT_ID(?) AND is_identity=0 AND is_computed=0 AND system_type_id<>189', ['dbo.' . $table]);
        return (int) $this->db->table('dbo.' . $table)->insertGetId(array_intersect_key(array_replace($source, $overrides), array_fill_keys(array_column($columns, 'name'), true)), 'anQId');
    }
}
