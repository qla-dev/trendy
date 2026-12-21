<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Production\PantheonProductionSource;
use App\Services\Production\ProductionExecutionStore;
use App\Services\Production\ProtectionExecutionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProtectionExecutionPantheonTest extends TestCase
{
    private $connection;
    private ?string $directory = null;

    protected function tearDown(): void
    {
        if ($this->connection) while ($this->connection->transactionLevel() > 0) $this->connection->rollBack();
        if ($this->directory) File::deleteDirectory($this->directory);
        parent::tearDown();
    }

    public function test_native_identities_and_two_order_handover_without_financial_or_stock_writes(): void
    {
        if (getenv('PANTHEON_LOCAL_TESTS') !== '1') $this->markTestSkipped('Local TESTNA opt-in only.');
        config(['services.work_order.target_connection' => 'protection_local_test', 'database.connections.protection_local_test' => [
            'driver' => 'sqlsrv', 'host' => 'DESKTOP-E0ESEA6\SQLEXPRESS', 'port' => '', 'database' => 'BA_TRENDY_TESTNA',
            'username' => '', 'password' => '', 'charset' => 'utf8', 'prefix' => '', 'encrypt' => 'no', 'trust_server_certificate' => true,
        ]]);
        $this->connection = DB::connection('protection_local_test');
        $identity = $this->connection->selectOne('SELECT @@SERVERNAME AS server_name,DB_NAME() AS database_name');
        $this->assertSame('DESKTOP-E0ESEA6\SQLEXPRESS', $identity->server_name);
        $this->assertSame('BA_TRENDY_TESTNA', $identity->database_name);
        $this->connection->beginTransaction();
        $a = '266000' . random_int(8000000, 8499999); $b = '266000' . random_int(8500000, 8999999);
        foreach ([$a => 10, $b => 5] as $key => $quantity) $this->cloneOrder((string) $key, $quantity);
        $this->directory = sys_get_temp_dir() . '/enalog-protection-native-' . Str::uuid();
        $store = new ProductionExecutionStore($this->directory); $source = new PantheonProductionSource();
        $service = new ProtectionExecutionService($store, $source);
        $orders = $source->workOrders([$a, $b]);
        $this->assertSame('Plazmanitriranje', trim($orders[$a]['protection_code']));
        $this->assertSame(4, $orders[$a]['protection']['weeks']);
        $this->assertSame('2601100002421', $orders[$a]['order_positions'][0]['order_key']);
        $this->assertSame(3, $orders[$a]['order_positions'][0]['position']);
        $provider = $source->providers('')[0]; $this->assertSame($provider, $source->provider($provider['id']));
        $admin = new User(['role' => 'admin', 'username' => 'qla.dev', 'name' => 'Test admin']); $admin->id = 1;
        foreach ([$a => '10', $b => '5'] as $key => $quantity) $service->publishQuality((string) $key,
            ['request_id' => (string) Str::uuid(), 'revision' => 1, 'source_reference' => 'test-' . $key, 'approved_quantity' => $quantity], $admin);
        $documentsBefore = $this->connection->table('dbo.tHE_Move')->count();
        $payload = ['request_id' => (string) Str::uuid(), 'provider_id' => $provider['id'], 'dispatched_at' => $service->today(),
            'lines' => [['work_order_key' => $a, 'quantity' => '6'], ['work_order_key' => $b, 'quantity' => '4']]];
        $dispatched = $service->dispatch($payload, $admin);
        $this->assertSame($dispatched, $service->dispatch($payload, $admin));
        $list = $store->read()['handovers'][$dispatched['handover_id']];
        $this->assertCount(2, $list['lines']);
        $return = ['request_id' => (string) Str::uuid(), 'handover_id' => $list['id'], 'returned_at' => $service->today(),
            'lines' => [['line_id' => $list['lines'][0]['id'], 'quantity' => '2']]];
        $received = $service->receive($return, $admin);
        $this->assertSame($received, $service->receive($return, $admin));
        $ready = $service->packingReadiness([$a, $b]);
        $this->assertSame('2.000000', $ready[$a]['packing_ready_quantity']);
        $this->assertSame('4.000000', $ready[$a]['outstanding_quantity']);
        $this->assertSame('0.000000', $ready[$b]['packing_ready_quantity']);
        $view = $service->overview($a);
        $this->assertCount(1, $view['ready']); $this->assertCount(1, $view['handovers']);
        $this->assertSame('8.000000', $view['handovers'][0]['remaining_quantity']);
        $this->assertSame($documentsBefore, $this->connection->table('dbo.tHE_Move')->count());
        $this->assertEqualsWithDelta(10, (float) $this->connection->table('dbo.tHF_WOEx')->where('acKey', $a)->value('anPlanQty'), 0.000001);
        fwrite(STDOUT, "\nProtection TESTNA evidence RN=$a,$b; one list=" . $list['number'] . "; sent=6+4; returned=2; remaining=8; packing=2+0; financial documents unchanged; SQL rolled back.\n");
    }

    private function cloneOrder(string $key, int $quantity): void
    {
        $source = (array) $this->connection->table('dbo.tHF_WOEx')->where('acKey', '2660000005131')->first();
        $this->assertNotEmpty($source);
        $columns = $this->connection->select('SELECT name FROM sys.columns WHERE object_id=OBJECT_ID(?) AND is_identity=0 AND is_computed=0 AND system_type_id<>189', ['dbo.tHF_WOEx']);
        $writable = array_fill_keys(array_column($columns, 'name'), true);
        $row = array_replace($source, ['acKey' => $key, 'acKeyView' => '26-6000-' . substr($key, 6), 'anPlanQty' => $quantity,
            'anProducedQty' => 0, 'anScrapQty' => 0, 'anPlanScrapQty' => 0, 'acStatusMF' => 'R']);
        $this->connection->table('dbo.tHF_WOEx')->insert(array_intersect_key($row, $writable));
    }
}
