<?php

namespace Tests\Unit;

use App\Services\SaraAi\PantheonReports;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SaraAiPantheonReportsTest extends TestCase
{
    public function test_work_order_lookup_accepts_pantheon_and_enalog_number_formats(): void
    {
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
        ]);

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
}
