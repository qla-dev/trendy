<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\WorkOrder\WorkOrderClosingService;
use App\Services\WorkOrder\WorkOrderCostService;
use App\Services\WorkOrder\WorkOrderScrapService;
use App\Services\WorkOrder\WorkOrderScrapStore;
use App\Services\Production\ProductionExecutionStore;
use App\Services\Production\ProtectionExecutionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Opt-in, Windows integrated login, hard-locked to the local TESTNA copy. */
class WorkOrderScrapPantheonTest extends TestCase
{
    private $connection;
    private ?string $directory = null;

    protected function tearDown(): void
    {
        if ($this->connection) while ($this->connection->transactionLevel() > 0) $this->connection->rollBack();
        if ($this->directory) File::deleteDirectory($this->directory);
        parent::tearDown();
    }

    public function test_real_pantheon_close_receives_100_good_and_2_scrap_once(): void
    {
        if (getenv('PANTHEON_LOCAL_TESTS') !== '1') $this->markTestSkipped('Set PANTHEON_LOCAL_TESTS=1 for the local TESTNA copy.');
        config([
            'services.work_order.target_connection' => 'scrap_local_test',
            'database.connections.scrap_local_test' => [
                'driver' => 'sqlsrv', 'host' => 'DESKTOP-E0ESEA6\SQLEXPRESS', 'port' => '',
                'database' => 'BA_TRENDY_TESTNA', 'username' => '', 'password' => '',
                'charset' => 'utf8', 'prefix' => '', 'encrypt' => 'no', 'trust_server_certificate' => true,
            ],
            'work_order_closing.work_order_2005_flow_start_date' => '2099-01-01 00:00:00',
        ]);
        $this->connection = DB::connection('scrap_local_test');
        DB::setDefaultConnection('scrap_local_test');
        $identity = $this->connection->selectOne('SELECT @@SERVERNAME AS server_name, DB_NAME() AS database_name');
        $this->assertSame('DESKTOP-E0ESEA6\SQLEXPRESS', $identity->server_name);
        $this->assertSame('BA_TRENDY_TESTNA', $identity->database_name);
        $this->connection->beginTransaction();
        $key = '266000' . random_int(8000000, 8999999);
        $this->cloneRow('tHF_WOEx', ['acKey' => '2660000003059'], [
            'acKey' => $key, 'acKeyView' => '26-6000-' . substr($key, 6), 'acStatus' => 'N', 'acStatusMF' => 'R',
            'anPlanQty' => 100, 'anProducedQty' => 0, 'anScrapQty' => 0, 'acCostDrv' => '',
        ]);
        $item = $this->cloneRow('tHF_WOExItem', ['anQId' => 53467], ['acKey' => $key]);
        $this->directory = sys_get_temp_dir() . '/enalog-pantheon-scrap-' . Str::uuid();
        $this->app->instance(WorkOrderScrapStore::class, new WorkOrderScrapStore($this->directory));
        $this->app->instance(ProductionExecutionStore::class, new ProductionExecutionStore($this->directory . '/production'));
        $scrap = app(WorkOrderScrapService::class);
        $admin = new User(['role' => 'admin', 'username' => 'qla.dev', 'name' => 'Test admin']); $admin->id = 1;
        $act = fn ($action, $data) => $scrap->act($key, $action, $data + ['request_id' => (string) Str::uuid()], $admin);
        // The copied catalogue only has a placeholder with an empty code.
        // Create a real selectable reason within this rolled-back test only.
        $reasonId = $this->connection->table('dbo.tHF_SetScraps')->insertGetId([
            'acKey' => 'T6', 'acName' => 'Oštećen komad (test)', 'abActive' => true,
            'adTimeIns' => now(), 'adTimeChg' => now(), 'anUserIns' => 1, 'anUserChg' => 1,
        ], 'anQId');
        $reportData = ['request_id' => (string) Str::uuid(), 'quantity' => '2', 'reason' => 'Test škart',
            'reason_id' => (int) $reasonId, 'operation_qid' => $item, 'auto_replace' => true, 'operation_qids' => [$item]];
        $reported = $act('report', $reportData);
        $this->assertSame($reported, $act('report', $reportData));
        $act('receive', ['scrap_id' => $reported['event_id'], 'quantity' => '2']);
        $batchId = $reported['replacement_id'];
        $state = $scrap->show($key);
        $this->assertCount(1, $state['scraps']);
        $this->assertCount(1, $state['replacements']);
        $this->assertSame((int) $reasonId, $state['scraps'][0]['reason_id']);
        $this->assertSame('102.000000', $state['gross_production_quantity']);
        $this->assertSame('100.000000', $state['good_target_quantity']);
        $this->assertEqualsWithDelta(2, (float) $this->connection->table('dbo.tHF_WOEx')->where('acKey', $key)->value('anPlanScrapQty'), 0.000001);
        $this->assertSame('2.000000', $state['missing_replacement_quantity']);
        $opId = $state['replacements'][0]['operations'][0]['id'];
        $act('complete', ['replacement_id' => $batchId, 'operation_id' => $opId, 'net_minutes' => '2']);
        $act('inspect', ['replacement_id' => $batchId, 'accepted_quantity' => '2']);
        app(ProtectionExecutionService::class)->publishQuality($key, ['request_id' => (string) Str::uuid(), 'source_reference' => 'test-final-quality',
            'revision' => 1, 'approved_quantity' => '100'], $admin);
        $workOrder = $this->connection->table('dbo.tHF_WOEx')->where('acKey', $key)->first();
        $stockBefore = [];
        foreach (['Veleprodajno skladište', 'Skladište škarta'] as $warehouse) {
            $stockBefore[$warehouse] = (float) $this->connection->table('dbo.tHE_Stock')
                ->where('acWarehouse', $warehouse)->where('acIdent', $workOrder->acIdent)->value('anStock');
        }
        $worker = $this->connection->table('dbo.tHR_Prsn')->where('acActive', 'T')->value('anQId');
        $maker = trim($this->connection->table('dbo.tHE_SetSubj')->where('acActive', 'T')->where('acSubject', '<>', '')->value('acSubject'));
        $material = $this->connection->table('dbo.tHE_Stock as s')->join('dbo.tHE_SetItem as i', 'i.acIdent', '=', 's.acIdent')
            ->where('s.acWarehouse', 'Skladište sirovina')->where('s.anStock', '>', 100)->first(['s.acIdent']);
        $this->assertNotNull($material);
        $closing = app(WorkOrderClosingService::class);
        $operations = [['item_qid' => $item, 'worker_id' => (int) $worker, 'time' => '1']];
        $materials = [['code' => trim($material->acIdent), 'quantity' => '0.001']];
        $result = $closing->close($key, $operations, 1, $maker, $materials);
        $byType = collect($result['documents'])->keyBy('document_type');
        $this->assertSame('100.000000', $byType['6100']['quantity']);
        $this->assertSame('2.000000', $byType['7100']['quantity']);
        $issuedQuantity = $this->connection->table('dbo.tHE_MoveItem')->where('acKey', $byType['6400']['document_key'])->sum('anQty');
        $this->assertEqualsWithDelta(0.102, (float) $issuedQuantity, 0.000001, 'Materials include all 102 production units.');
        $repeat = $closing->close($key, $operations, 1, $maker, $materials);
        $this->assertTrue($repeat['already_closed']);
        $repeatByType = collect($repeat['documents'])->keyBy('document_type');
        $this->assertSame($byType['7100']['document_key'], $repeatByType['7100']['document_key']);
        $this->assertSame('2.000000', $repeatByType['7100']['quantity']);
        $this->assertSame(1, $this->connection->table('dbo.tHF_LinkMoveWOEx as l')->join('dbo.tHE_Move as m', 'm.acKey', '=', 'l.acKey')
            ->where('l.acLnkKey', $key)->where('m.acDocType', '7100')->count());
        foreach (['Veleprodajno skladište' => 100, 'Skladište škarta' => 2] as $warehouse => $quantity) {
            $stock = $this->connection->table('dbo.tHE_Stock')->where('acWarehouse', $warehouse)->where('acIdent', $workOrder->acIdent)->value('anStock');
            $this->assertEqualsWithDelta($stockBefore[$warehouse] + $quantity, (float) $stock, 0.000001);
        }
        $this->assertSame('Z', trim($this->connection->table('dbo.tHF_WOEx')->where('acKey', $key)->value('acStatusMF')));
        $this->assertEqualsWithDelta(2, (float) $this->connection->table('dbo.tHF_WOEx')->where('acKey', $key)->value('anScrapQty'), 0.000001);
        $costs = app(WorkOrderCostService::class);
        $before = $costs->show($key);
        $this->assertCount(1, $before['additional_work']);
        $this->assertSame('2.000000', $before['additional_work'][0]['minutes']);
        $this->assertNull($before['scraps'][0]['value'], 'Unallocated replacement work must not pretend to be regular work.');
        $this->assertEqualsWithDelta((float) $this->connection->table('dbo.tHE_Move')->where('acKey', $byType['7100']['document_key'])->value('anValue'), (float) $before['booked_scrap_receipt'], 0.000001);
        $materialLine = $before['material_lines'][0]['item_qid'];
        $laborLine = $before['labor_lines'][0]['item_qid'];
        $laborAllocation = ['request_id' => (string) Str::uuid(), 'source_reference' => $opId, 'item_qid' => $laborLine, 'quantity' => '2'];
        $allocated = $costs->allocate($key, $laborAllocation, $admin);
        $this->assertSame($allocated, $costs->allocate($key, $laborAllocation, $admin));
        $costs->allocate($key, ['request_id' => (string) Str::uuid(), 'source_reference' => $opId, 'item_qid' => $materialLine, 'quantity' => '0.002'], $admin);
        $costs->confirmMaterial($key, ['request_id' => (string) Str::uuid(), 'source_reference' => $opId, 'reason' => 'Sav materijal zamjenske serije raspoređen.'], $admin);
        $after = $costs->show($key);
        $this->assertSame($before['booked_consumption'], $after['booked_consumption'], 'Attribution never creates more consumption.');
        $this->assertNotNull($after['scraps'][0]['value'], json_encode(['scrap' => $after['scraps'][0], 'warnings' => $after['warnings']]));
        $this->assertSame('0.000000', $after['unposted_additional_estimate']);
        // Multiple RN/header links must not multiply values in the report.
        $link = (array) $this->connection->table('dbo.tHF_LinkMoveWOEx')->where('acLnkKey', $key)->where('acKey', $byType['6600']['document_key'])->first();
        unset($link['anQId']); $link['anNo'] = (int) $link['anNo'] + 10;
        // The same key/type is unique in Pantheon. A second link type can
        // still point to this header; EXISTS must count the header once.
        $link['acType'] = 'M';
        $this->connection->table('dbo.tHF_LinkMoveWOEx')->insert($link);
        $this->assertSame($after['booked_consumption'], $costs->show($key)['booked_consumption']);
        fwrite(STDOUT, "\nTESTNA evidence RN=$key 6100=" . $byType['6100']['document_key'] . ' qty=100; 7100=' . $byType['7100']['document_key'] . " qty=2; retry=existing; SQL rolled back after test.\n");
    }

    private function cloneRow(string $table, array $where, array $overrides): int
    {
        $source = (array) $this->connection->table('dbo.' . $table)->where($where)->first();
        $this->assertNotEmpty($source, 'Missing fixture ' . $table);
        $columns = $this->connection->select('SELECT name FROM sys.columns WHERE object_id=OBJECT_ID(?) AND is_identity=0 AND is_computed=0 AND system_type_id<>189', ['dbo.' . $table]);
        $writable = array_fill_keys(array_column($columns, 'name'), true);
        return (int) $this->connection->table('dbo.' . $table)->insertGetId(array_intersect_key(array_replace($source, $overrides), $writable), 'anQId');
    }
}
