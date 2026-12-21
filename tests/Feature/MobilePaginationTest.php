<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MobilePaginationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('Requires pdo_sqlite.');
        }
        foreach (['mysql', 'sqlsrv'] as $name) {
            config(["database.connections.$name" => ['driver' => 'sqlite', 'database' => ':memory:']]);
            DB::purge($name);
        }
        config([
            'workorders.schema' => 'main', 'workorders.table' => 'work_orders',
            'workorders.orders_table' => 'orders', 'workorders.order_items_table' => 'items',
            'work_order_closing.customer_order_doc_type' => '0110',
        ]);
        $this->actingAs(new User(['role' => User::ROLE_USER]), 'sanctum');
    }

    public function test_scans_continue_across_three_pages_and_search_older_results(): void
    {
        (require database_path('migrations/mysql/2026_05_17_000001_create_order_ai_scans_table.php'))->up();
        $db = DB::connection('mysql');
        foreach (range(1, 104) as $i) {
            $db->table('order_ai_scans')->insert([
                'source_file_name' => "Test_{$i}.pdf", 'source_file_path' => 'private/test.pdf',
                'status' => $i <= 52 ? 'failed' : 'completed',
            ]);
        }
        $url = '/api/mobile/ai-scans';
        $first = $this->getJson($url)->assertOk()->assertJsonCount(50, 'data.items')
            ->assertJsonCount(2, 'data.statuses')->json('data');
        $second = $this->getJson($url.'?cursor='.$first['next_cursor'])->assertOk()
            ->assertJsonCount(50, 'data.items')->json('data');
        $last = $this->getJson($url.'?cursor='.$second['next_cursor'])->assertOk()
            ->assertJsonCount(4, 'data.items')->assertJsonPath('data.next_cursor', null)->json('data');
        $this->assertSame(range(104, 1), array_column(array_merge($first['items'], $second['items'], $last['items']), 'id'));
        $this->getJson($url.'?q=Test_2.pdf+greska&status=failed,error')->assertOk()
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', 2);
        $this->getJson($url.'?cursor=invalid')->assertStatus(422);
    }

    public function test_pantheon_filters_and_date_ties_survive_new_rows_and_retry(): void
    {
        $db = DB::connection('sqlsrv');
        $db->statement('CREATE TABLE items (acKey TEXT)');
        foreach (['orders', 'work_orders'] as $table) {
            $db->statement("CREATE TABLE $table (acKey TEXT PRIMARY KEY, acKeyView TEXT, adDate TEXT, acDocType TEXT, acConsignee TEXT, acReceiver TEXT, acStatus TEXT, acStatusMF TEXT, acLnkKey TEXT, acCurrency TEXT, anValue NUMERIC, anForPay NUMERIC)");
            $orders = $table === 'orders';
            $url = $orders ? '/api/mobile/orders?supplier=A%26B' : '/api/mobile/work-orders?status=E,P';
            $insert = function ($i) use ($db, $table, $orders) {
                $db->table($table)->insert([
                    'acKey' => sprintf('%04d', $i), 'acKeyView' => 'Doc-'.$i,
                    'adDate' => $i === 1 ? null : '2026-12-20 00:00:00', 'acDocType' => $orders ? '0110' : '6000',
                    'acConsignee' => $i % 2 ? ' A&B ' : 'Second', 'acStatusMF' => $i % 2 ? 'E' : 'D',
                    'acStatus' => 'Z', 'anValue' => 987.45,
                ]);
            };
            foreach (range(1, 105) as $i) {
                $insert($i);
            }
            $first = $this->getJson($url)->assertOk()->assertJsonCount(50, 'data.items')
                ->assertJsonCount(2, $orders ? 'data.suppliers' : 'data.statuses')->json('data');
            $insert(107);
            $next = $url.'&cursor='.$first['next_cursor'];
            $last = $this->getJson($next)->assertOk()->assertJsonCount(3, 'data.items')
                ->assertJsonPath('data.next_cursor', null)->json('data');
            $this->assertSame(['0005', '0003', '0001'], array_column($last['items'], 'id'));
            $this->getJson($url.'&q=Doc-3+20.12.2026'.($orders ? '+zavrsena+987,45' : '+radu'))
                ->assertOk()->assertJsonPath('data.items.0.id', '0039');
            $db->statement("DROP TABLE $table");
            $this->getJson($next)->assertStatus(503)->assertDontSee('SQLSTATE');
        }
    }
}
