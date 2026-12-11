<?php

namespace Tests\Unit;

use App\Services\SaraAi\BusinessChat;
use App\Services\SaraAi\PantheonReports;
use App\Services\SaraAi\SalesDeliveryValue;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SaraAiPantheonReportsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.connections.sara_reports_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'services.work_order.target_connection' => 'sara_reports_test',
            'workorders.schema' => 'main',
            'workorders.table' => 'work_orders',
        ]);

        $db = DB::connection('sara_reports_test');
        $db->statement('CREATE TABLE work_orders (
            acKey TEXT, acKeyView TEXT, acDocType TEXT, acIdent TEXT, acName TEXT,
            adDate TEXT, acConsignee TEXT, acReceiver TEXT, anPlanQty INTEGER,
            anProducedQty INTEGER, acStatusMF TEXT
        )');
        $db->table('work_orders')->insert([
            'acKey' => '2660000003580', 'acKeyView' => '26-6000-003580',
            'acDocType' => '6000', 'acIdent' => 'PRODUCT-01', 'adDate' => '2026-07-03',
            'acStatusMF' => 'O', 'anPlanQty' => 12, 'anProducedQty' => 0,
        ]);
    }

    public function test_work_order_lookup_accepts_pantheon_and_enalog_number_formats(): void
    {
        $reports = app(PantheonReports::class);
        foreach (['26-6000-0003580', '26-6000-003580', '2660000003580', '26-6000-0003580?', 'PRODUCT-01'] as $search) {
            $sources = [];
            $result = $reports->run([
                'report' => 'work_orders', 'from' => '2026-01-01', 'to' => '2026-12-11', 'search' => $search,
            ], $sources);

            $this->assertCount(1, $result['rows'], $search);
            $this->assertSame('2660000003580', $result['rows'][0]->pantheon_key);
            $this->assertSame('26-6000-003580', $sources['2660000003580']['reference']);
        }
    }

    public function test_exact_work_order_appears_in_chat_as_a_table_with_its_source(): void
    {
        $reply = $this->chatReplyForWorkOrderSearch('26-6000-0003580?');

        $this->assertStringContainsString('| Radni nalog | Proizvod | Status | Planirana količina | Proizvedena količina |', $reply['answer']);
        $this->assertStringContainsString('| 26-6000-003580 | PRODUCT-01 | Otvoren | 12 | 0 |', $reply['answer']);
        $this->assertSame('/app/invoice/preview/2660000003580', $reply['sources'][0]['url']);
    }

    /** @dataProvider searchesWithoutExactWorkOrder */
    public function test_search_without_an_exact_work_order_does_not_get_an_inline_table(string $search): void
    {
        $reply = $this->chatReplyForWorkOrderSearch($search);

        $this->assertSame('Pregled upita.', $reply['answer']);
    }

    public function searchesWithoutExactWorkOrder(): array
    {
        return ['product code' => ['PRODUCT-01'], 'unknown work order' => ['26-6000-0009999']];
    }

    public function test_delivery_value_keeps_ordered_and_pending_amounts_distinct_across_years(): void
    {
        $db = \Mockery::mock(ConnectionInterface::class);
        $db->shouldReceive('select')->once()->with(\Mockery::type('string'), ['20261201', '20270201'])->andReturn([
            (object) ['period' => '2026-12', 'ordered_km' => '125.50', 'pending_km' => '25.50', 'missing_rates' => '1', 'lines' => '2'],
        ]);
        $result = (new SalesDeliveryValue())->build($db, '2026-12-01', Carbon::parse('2027-02-01'));

        $this->assertSame([
            ['period' => '2026-12', 'ordered_km' => 125.50, 'pending_km' => 25.50, 'missing_rates' => 1, 'lines' => 2],
            ['period' => '2027-01', 'ordered_km' => 0.0, 'pending_km' => 0.0, 'missing_rates' => 0, 'lines' => 0],
        ], $result['rows']);
    }

    private function chatReplyForWorkOrderSearch(string $search): array
    {
        config(['ai-order-scan.openrouter.api_key' => 'test-key']);
        Http::fake(['*' => Http::sequence()
            ->push(['choices' => [['message' => ['tool_calls' => [[
                'id' => 'work-order-lookup', 'type' => 'function', 'function' => [
                    'name' => 'trendy_report', 'arguments' => json_encode([
                        'report' => 'work_orders', 'from' => '2026-01-01', 'to' => '2026-12-11', 'search' => $search,
                    ]),
                ],
            ]]]]]])
            ->push(['choices' => [['message' => ['content' => json_encode([
                'answer' => 'Pregled upita.', 'suggestions' => [], 'charts' => [],
            ])]]]])]);

        return app(BusinessChat::class)->answer([['role' => 'user', 'content' => $search]]);
    }
}
