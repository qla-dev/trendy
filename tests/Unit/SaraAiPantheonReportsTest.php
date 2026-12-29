<?php

namespace Tests\Unit;

use App\Services\SaraAi\BusinessChat;
use App\Services\SaraAi\PantheonReports;
use App\Services\SaraAi\SalesDeliveryValue;
use App\Services\SaraAi\SalesPeriod;
use Carbon\CarbonImmutable;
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

    public function test_filtered_delivery_values_bind_the_exact_customer_in_the_query(): void
    {
        $db = \Mockery::mock(ConnectionInterface::class);
        DB::shouldReceive('connection')->with('sara_reports_test')->andReturn($db);
        $db->shouldReceive('select')->once()->withArgs(function ($sql, $bindings) {
            $this->assertStringContainsString("COALESCE(NULLIF(LTRIM(RTRIM(h.acConsignee)), ''), LTRIM(RTRIM(h.acReceiver))) = ?", $sql);
            $this->assertSame(['20260701', '20260801', "O'Neil %"], $bindings);

            return true;
        })->andReturn([]);
        $sources = [];
        $result = app(PantheonReports::class)->run([
            'report' => 'sales_delivery_value', 'from' => '2026-07-01', 'to' => '2026-07-31', 'search' => " O'Neil % ",
        ], $sources);

        $this->assertSame("O'Neil %", $result['customer']);
        $this->assertSame(0, $result['rows'][0]['lines']);
    }

    public function test_top_buyers_total_is_limited_to_the_ranked_orders_and_suggestions_keep_the_dates(): void
    {
        $db = \Mockery::mock(ConnectionInterface::class);
        DB::shouldReceive('connection')->with('sara_reports_test')->andReturn($db);
        $db->shouldReceive('select')->once()->withArgs(function ($sql, $bindings) {
            $this->assertStringContainsString('h.adDate >= ? AND h.adDate < ?', $sql);
            $this->assertStringContainsString('ORDER BY broj DESC, kupac', $sql);
            $this->assertSame(['20260701', '20261001'], $bindings);

            return true;
        })->andReturn([
            (object) ['kupac' => 'A', 'broj' => '6', 'ordered_km' => '101.25', 'missing_rates' => '0'],
            (object) ['kupac' => 'B', 'broj' => '4', 'ordered_km' => '20.50', 'missing_rates' => '1'],
            (object) ['kupac' => 'C', 'broj' => '2', 'ordered_km' => '500', 'missing_rates' => '2'],
        ]);
        $input = ['report' => 'sales_customers', 'from' => '2026-07-01', 'to' => '2026-09-30', 'top' => 2];
        $reply = $this->chatWithReport('Koja dva kupca imaju najviše narudžbi u prošlom kvartalu?', $input);
        $messages = Http::recorded()[1][0]['messages'];
        $result = json_decode(end($messages)['content'], true);
        $this->assertSame(['A', 'B'], array_column($result['rows'], 'kupac'));
        $this->assertTrue($result['truncated']);
        $this->assertSame(121.75, $result['returned_total_km']);
        $this->assertSame(1, $result['missing_rates']);
        $this->assertStringContainsString('top 2 po broju narudžbi', $reply['suggestions'][0]['prompt']);
        $this->assertStringContainsString('2026-07-01 do 2026-09-30', $reply['suggestions'][0]['prompt']);
    }

    public function test_calendar_quarters_and_last_completed_quarters_are_distinct(): void
    {
        $today = CarbonImmutable::parse('2026-12-14', 'Europe/Sarajevo');
        $q3 = ['from' => '2026-07-01', 'to' => '2026-09-30'];
        $q4 = ['from' => '2026-10-01', 'to' => '2026-12-31'];
        $this->assertSame($q3, SalesPeriod::fromQuestion('U posljednjem završenom kvartalu?', $today));
        $this->assertSame($q3, SalesPeriod::fromQuestion('za 3. kvartal 2026.', $today));
        foreach (['posljednjeg kvartala 2026', 'zadnji kvartal 2026.', 'četvrti kvartal 2026', 'Q4 2026'] as $phrase) {
            $this->assertSame($q4, SalesPeriod::fromQuestion($phrase, $today));
        }
        $january = $today->addMonth();
        $this->assertSame($q4, SalesPeriod::fromQuestion('Zadnji zavrseni kvartal', $january));
        $this->assertStringNotContainsString('u toku', SalesPeriod::label($q4, $january));
        $this->assertNull(SalesPeriod::fromQuestion('Uporedi Q3 i Q4 2026.', $today));
        $this->assertNull(SalesPeriod::fromQuestion('Poređenje posljednja dva završena kvartala', $today));
        $this->assertNull(SalesPeriod::fromQuestion('Koliko vrijede njihove narudžbe?', $today));
    }

    public function test_rankings_use_the_new_quarter_even_if_the_model_repeats_old_dates(): void
    {
        $this->travelTo(Carbon::parse('2026-12-14 13:00:00', 'Europe/Sarajevo'));
        config(['ai-order-scan.openrouter.api_key' => 'test-key']);
        $db = \Mockery::mock(ConnectionInterface::class);
        DB::shouldReceive('connection')->with('sara_reports_test')->andReturn($db);
        $db->shouldReceive('select')->twice()->with(\Mockery::type('string'), ['20260701', '20261001'])
            ->andReturn([(object) ['kupac' => 'Kupac A', 'broj' => 9, 'ordered_km' => 100, 'missing_rates' => 0]]);
        $db->shouldReceive('select')->once()->with(\Mockery::type('string'), ['20261001', '20270101'])
            ->andReturn([(object) ['kupac' => 'Kupac B', 'broj' => 7, 'ordered_km' => 1200.25, 'missing_rates' => 0]]);
        $sequence = Http::sequence();
        foreach (['2026-10-01', '2026-07-01', '2026-10-01'] as $wrongStart) {
            $sequence->push(['choices' => [['message' => ['tool_calls' => [[
                'id' => 'sales', 'type' => 'function', 'function' => [
                    'name' => 'trendy_report', 'arguments' => json_encode([
                        'report' => 'sales_customers', 'from' => $wrongStart, 'to' => '2026-12-31', 'top' => 5,
                    ]),
                ],
            ]]]]]]);
        }
        Http::fake(['*' => $sequence]);
        $chat = app(BusinessChat::class);
        $history = [['role' => 'user', 'content' => 'Koji kupci imaju najviše narudžbi u posljednjem završenom kvartalu? Prikaži prvih pet s brojem narudžbi.']];
        $first = $chat->answer($history);
        $this->assertStringContainsString('3. kvartal 2026. (juli–septembar)', $first['answer']);
        $this->assertStringContainsString('| Kupac A | 9 |', $first['answer']);
        $this->assertStringNotContainsString('KM', $first['answer']);
        $history[] = ['role' => 'assistant', 'content' => $first['answer']];

        $second = $chat->answer([...$history, ['role' => 'user',
            'content' => 'Kolika je ukupna vrijednost narudžbi top 5 kupaca iz posljednjeg kvartala 2026 bez PDV-a?']]);
        $this->assertStringContainsString('4. kvartal 2026. (oktobar–decembar)', $second['answer']);
        $this->assertStringContainsString('Kvartal je u toku. Stanje na 14.12.2026.', $second['answer']);
        $this->assertStringContainsString('| Kupac B | 7 | 1.200,25 |', $second['answer']);
        $this->assertStringContainsString('1.200,25 KM bez PDV-a', $second['answer']);
        $this->assertNotContains('Vrijednost narudžbi po kupcu', array_column($second['suggestions'], 'label'));
        foreach ($second['suggestions'] as $suggestion) {
            $this->assertStringContainsString('2026-10-01 do 2026-12-31', $suggestion['prompt']);
        }

        $followUp = $chat->answer([...$history, ['role' => 'user', 'content' => $first['suggestions'][0]['prompt']]]);
        $this->assertStringContainsString('3. kvartal 2026. (juli–septembar)', $followUp['answer']);
        $this->assertStringContainsString('100,00 KM bez PDV-a', $followUp['answer']);
        Http::assertSentCount(3);
    }

    public function test_overdue_counts_each_outstanding_past_due_line_once_across_all_years(): void
    {
        $this->travelTo(Carbon::parse('2026-12-13 23:15:00', 'UTC'));
        config(['workorders.orders_table' => 'orders', 'workorders.order_items_table' => 'items']);
        $db = DB::connection('sara_reports_test');
        $db->getPdo()->sqliteCreateFunction('YEAR', fn ($date) => (int) substr($date, 0, 4));
        $db->statement('CREATE TABLE orders (acKey TEXT, acDocType TEXT, acStatus TEXT, acConsignee TEXT,
            acReceiver TEXT, adDeliveryDeadline TEXT, adDeliveryDate TEXT)');
        $db->statement('CREATE TABLE items (acKey TEXT, anQty REAL, anQtyDispDoc REAL, adDeliveryDeadline TEXT, adDeliveryDate TEXT)');
        $db->statement("INSERT INTO orders VALUES
            ('open', '0110', '2', ' A ', 'B', '2026-12-10', NULL),
            ('other', '0110', '1', ' ', 'B', NULL, '2023-11-15'),
            ('historic', '0110', '2', ' ', 'B', NULL, '2023-11-15'),
            ('express', '0110', 'E', 'A', 'B', NULL, NULL),
            ('closed', '0110', 'Z', 'A', 'B', '2026-12-01', NULL),
            ('supplier', '020S', '2', 'A', 'B', '2026-12-01', NULL)");
        $db->statement("INSERT INTO items VALUES
            ('open', 10, 3, '2026-12-13 15:00:00', NULL),
            ('open', 10, NULL, NULL, NULL),
            ('open', 10, 10, NULL, NULL),
            ('open', 10, 11, NULL, NULL),
            ('open', 0, -1, NULL, NULL),
            ('open', 1, 0, '2026-12-14', '2026-12-01'),
            ('open', 1, 0, NULL, '2027-01-01'),
            ('other', 1, 0, NULL, NULL),
            ('historic', 1, 0, NULL, NULL),
            ('express', 1, 0, NULL, NULL),
            ('express', 1, 0, NULL, '2026-11-01'),
            ('closed', 1, 0, NULL, NULL),
            ('supplier', 1, 0, NULL, NULL)");

        $db->unprepared("ALTER TABLE items ADD COLUMN anNo INTEGER DEFAULT 16;
            ALTER TABLE items ADD COLUMN acIdent TEXT DEFAULT 'X-123';
            ALTER TABLE items ADD COLUMN acName TEXT DEFAULT 'Dio';
            ALTER TABLE items ADD COLUMN acUM TEXT DEFAULT 'KO';");
        $sources = [];
        $reports = app(PantheonReports::class);
        $input = ['report' => 'sales_overdue'];
        $all = $reports->run($input, $sources);
        $this->assertSame(['open', 'open', 'express', 'historic'], array_column($all['positions'], 'order_key'));
        $this->assertSame(7.0, (float) $all['positions'][0]->remaining);
        $this->assertSame(16, $all['positions'][0]->position_no);
        $this->assertSame('X-123', $all['positions'][0]->product);
        $this->assertSame([], $reports->run($input + ['page' => 2], $sources)['positions']);
        $this->assertSame('2026-12-14', $all['as_of']);
        $this->assertSame(4, $all['overdue_lines']);
        $this->assertSame(3, $all['current_year_lines']);
        $this->assertSame([3, 1], array_column($all['rows'], 'overdue_lines'));
        $this->assertSame(1, $reports->run($input + ['search' => 'B'], $sources)['overdue_lines']);
        $this->assertSame(0, $reports->run($input + ['search' => '%'], $sources)['overdue_lines']);
        $this->assertSame(2, $reports->run($input + ['search' => 'A', 'from' => '2026-12-10', 'to' => '2026-12-13'], $sources)['overdue_lines']);
        $this->assertSame(0, $reports->run($input + ['from' => '2026-12-14', 'to' => '2027-01-31'], $sources)['overdue_lines']);
        $reply = $this->chatWithReport('Koje pozicije kasnimo', $input + ['details' => true], [
            ['role' => 'user', 'content' => 'Sta od pozicija kasnimo rok isporuke kod kupca ?'],
            ['role' => 'assistant', 'content' => 'Kasnimo sa četiri pozicije.'],
        ]);
        $this->assertStringContainsString('Pregled upita.', $reply['answer']);
        $this->assertStringContainsString('| A | open | 16 | X-123 | Dio | 13.12.2026 | 7 KO |', $reply['answer']);
        $this->assertStringNotContainsString('| other |', $reply['answer']);
    }

    public function test_reports_reject_unsupported_filters_instead_of_showing_unfiltered_data(): void
    {
        $sources = [];
        $period = ['from' => '2026-07-01', 'to' => '2026-09-30'];
        foreach ([
            ['report' => 'sales_delivery_value', 'customer' => 'A'] + $period,
            ['report' => 'sales_delivery_value', 'top' => 5] + $period,
            ['report' => 'sales_customers', 'top' => 20] + $period,
            ['report' => 'production_trend', 'search' => 'A'] + $period,
            ['report' => 'sales_overdue', 'from' => '2026-01-01'],
            ['report' => 'sales_overdue', 'to' => '2026-12-01'],
            ['report' => 'sales_customers'],
        ] as $input) {
            $this->assertArrayHasKey('error', app(PantheonReports::class)->run($input, $sources));
        }
    }

    public function test_a_failed_report_cannot_be_presented_as_a_successful_answer(): void
    {
        $reply = $this->chatWithReport('Koliko pozicija kasni?', ['report' => 'sales_overdue', 'top' => 5]);

        $this->assertStringContainsString('ne mogu provjeriti', $reply['answer']);
        $this->assertStringNotContainsString('Pregled upita.', $reply['answer']);
        $this->assertSame([], $reply['suggestions']);
        $this->assertSame([], $reply['charts']);
    }

    private function chatReplyForWorkOrderSearch(string $search): array
    {
        return $this->chatWithReport($search, [
            'report' => 'work_orders', 'from' => '2026-01-01', 'to' => '2026-12-11', 'search' => $search,
        ]);
    }

    private function chatWithReport(string $question, array $input, array $history = []): array
    {
        config(['ai-order-scan.openrouter.api_key' => 'test-key']);
        Http::fake(['*' => Http::sequence()
            ->push(['choices' => [['message' => ['tool_calls' => [[
                'id' => 'report', 'type' => 'function', 'function' => [
                    'name' => 'trendy_report', 'arguments' => json_encode($input),
                ],
            ]]]]]])
            ->push(['choices' => [['message' => ['content' => json_encode([
                'answer' => 'Pregled upita.', 'suggestions' => [], 'charts' => [],
            ])]]]])]);

        return app(BusinessChat::class)->answer([...$history, ['role' => 'user', 'content' => $question]]);
    }
}
