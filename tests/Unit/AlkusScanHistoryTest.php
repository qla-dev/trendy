<?php

namespace Tests\Unit;

use App\Http\Controllers\Alkus\InvoiceController;
use App\Http\Controllers\Alkus\InvoiceScanController;
use App\Models\AlkusInvoiceScan;
use App\Models\User;
use App\Services\Alkus\CsvExport;
use App\Services\Alkus\PantheonExpenseTransfer;
use App\Services\Alkus\PantheonInvoiceArticles;
use App\Services\Alkus\PantheonInvoices;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use Mockery;
use ReflectionMethod;
use Tests\TestCase;

class AlkusScanHistoryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('SQLite is needed for the local scan store.');
        }
        config(['database.connections.mysql' => ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => false]]);
        (require database_path('migrations/mysql/2026_12_02_000001_create_alkus_invoice_scans_table.php'))->up();
        (require database_path('migrations/mysql/2026_12_02_000002_add_calculation_source_to_alkus_invoice_scans.php'))->up();

        $user = new User();
        $user->id = 1;
        $this->app['request']->setLaravelSession($this->app['session']->driver('array'));
        Auth::guard('alkus')->setUser($user);
    }

    public function test_existing_transfer_appears_in_filtered_history_and_export(): void
    {
        $scan = $this->scan();
        $other = $this->scan();
        $this->mock(PantheonInvoices::class)->shouldReceive('scanDocuments')->twice()
            ->with([$other->request_id, $scan->request_id])->andReturn([
                $scan->request_id => (object) [
                    'acKey' => '2612000000001', 'acKeyView' => '26-1200-0000001', 'acDocType' => '1200',
                    'acDoc1' => 'INV-55', 'acIssuer' => 'Dobavljač', 'acReceiver' => 'Skladište', 'linked' => 0,
                ],
            ]);

        $controller = $this->app->make(InvoiceScanController::class);
        $query = 'type=invoices&status=transferred&reference=INV-55&item=MAT13929&amountMin=120.18';
        $listed = $controller->index(Request::create('/?'.$query))->getData(true);
        $exported = $controller->export(Request::create('/?'.$query.'&format=json'), new CsvExport())->getData(true);

        $this->assertSame([$scan->id], array_column($listed['scans'], 'id'));
        $this->assertSame('transferred', $listed['scans'][0]['workflowStatus']);
        $this->assertSame(1, $listed['totals']['documents']);
        $this->assertSame(['Preneseno u bazu'], array_column($exported['rows'], 2));
        $this->assertSame(['INV-55'], array_column($exported['rows'], 5));
    }

    public function test_successful_checks_save_review_and_article_milestones(): void
    {
        $scan = $this->scan();
        $articles = $this->mock(PantheonInvoiceArticles::class);
        $articles->shouldReceive('check')->times(3)->andReturn(['missing' => [], 'createdCodes' => []]);
        $articles->shouldReceive('canCreate')->times(3)->andReturn(true);
        $controller = $this->app->make(InvoiceScanController::class);

        foreach ([false, true, false] as $index => $advance) {
            $controller->articles(Request::create('/', 'POST', ['lines' => [['name' => 'Artikal']], 'advance' => $advance]), $scan->id, $articles);
            $this->assertSame($index === 0 ? 'reviewed' : 'articles_entered', $scan->fresh()->draft['_workflow']);
        }
    }

    public function test_usage_activity_selection_separates_invoices_conversations_and_helpers(): void
    {
        $invoice = $this->scan();
        $helper = AlkusInvoiceScan::create([
            'user_id' => 1, 'request_id' => (string) Str::uuid(), 'status' => 'completed',
            'source_name' => $invoice->source_name, 'source_mime' => $invoice->source_mime,
            'calculation_source_id' => $invoice->id, 'billed_tokens' => 2, 'token_price_cents' => 1,
            'page_count' => 0, 'estimated_tokens' => 2,
        ]);
        $chat = AlkusInvoiceScan::create([
            'user_id' => 1, 'request_id' => (string) Str::uuid(), 'status' => 'completed',
            'source_name' => 'LaraAI', 'source_mime' => AlkusInvoiceScan::CHAT_USAGE_MIME,
            'billed_tokens' => 1, 'token_price_cents' => 1,
            'page_count' => 0, 'estimated_tokens' => 1,
        ]);
        $this->mock(PantheonInvoices::class)->shouldReceive('scanDocuments')->andReturn([]);
        $controller = $this->app->make(InvoiceScanController::class);

        $onlyInvoices = $controller->index(Request::create('/', 'GET', ['activities' => ['invoices']]))->getData(true);
        $this->assertSame([$invoice->id], array_column($onlyInvoices['scans'], 'id'));

        $all = $controller->index(Request::create('/', 'GET', ['activities' => ['invoices', 'conversations', 'helpers']]))->getData(true);
        $this->assertSame([$chat->id, $helper->id, $invoice->id], array_column($all['scans'], 'id'));
        $this->assertSame(['documents' => 1, 'replies' => 1, 'helpers' => 1, 'tokens' => 13, 'costCents' => 13], $all['totals']);

        $mixed = ['activities' => ['invoices', 'helpers'], 'q' => 'invoice.pdf', 'supplier' => 'Nema dobavljača'];
        $listed = $controller->index(Request::create('/', 'GET', $mixed))->getData(true);
        $this->assertSame([$helper->id], array_column($listed['scans'], 'id'));
        $this->assertSame(['documents' => 0, 'replies' => 0, 'helpers' => 1, 'tokens' => 2, 'costCents' => 2], $listed['totals']);
        $export = $controller->export(Request::create('/', 'GET', $mixed + ['format' => 'json']), new CsvExport())->getData(true);
        $this->assertSame(['Proračun iznosa'], array_column($export['rows'], 2));
    }

    public function test_transfer_stream_returns_progress_and_document_key(): void
    {
        $scan = $this->scan();
        $transfer = $this->mock(PantheonExpenseTransfer::class);
        $transfer->shouldReceive('enabled')->once()->andReturn(true);
        $transfer->shouldReceive('transfer')->once()->andReturnUsing(function ($requestId, $draft, $username, $progress) use ($scan) {
            $this->assertSame($scan->request_id, $requestId);
            $this->assertCount(2, $draft['lines']);
            $this->assertSame('1000', $draft['documentType']);
            $this->assertSame('2610000000001', $draft['expectedKey']);
            $progress(1, 2);
            $progress(2, 2);
            return ['key' => '2610000000001', 'number' => '26-100-000001'];
        });

        $response = $this->app->make(InvoiceScanController::class)->transferExpense($this->transferRequest('/?progress=1'), $scan->id);

        ob_start();
        ob_start();
        try {
            $response->sendContent();
        } finally {
            ob_end_clean();
            $output = ob_get_clean();
        }

        $this->assertSame('application/x-ndjson', $response->headers->get('Content-Type'));
        $this->assertSame([
            ['type' => 'progress', 'written' => 1, 'total' => 2],
            ['type' => 'progress', 'written' => 2, 'total' => 2],
            ['type' => 'result', 'transfer' => ['key' => '2610000000001', 'number' => '26-100-000001']],
        ], array_map(fn ($event) => json_decode($event, true, flags: JSON_THROW_ON_ERROR), explode("\n", trim($output))));
    }

    public function test_duplicate_transfer_persists_warning_and_links_to_existing_invoice(): void
    {
        $scan = $this->scan();
        $existing = ['key' => '2610000000001', 'number' => '26-1000-0000001', 'supplier' => 'Dobavljač',
            'reference' => 'INV-55', 'type' => '1000', 'duplicate' => true];
        $transfer = $this->mock(PantheonExpenseTransfer::class);
        $transfer->shouldReceive('enabled')->once()->andReturn(true);
        $transfer->shouldReceive('transfer')->once()->andReturn($existing);
        $transfer->shouldReceive('reviewStatus')->once()->andReturn(['transfer' => null]);
        $this->mock(PantheonInvoices::class)->shouldReceive('scanDocuments')->once()->andReturn([]);
        $controller = $this->app->make(InvoiceScanController::class);

        $response = $controller->transferExpense($this->transferRequest('/'), $scan->id);
        $this->assertSame(409, $response->getStatusCode());
        $this->assertSame('duplicate_reference', $response->getData(true)['code']);
        $this->assertSame($existing, $controller->show($scan->id)->getData(true)['duplicate']);
        $listed = $controller->index(Request::create('/?type=invoices&status=duplicate'))->getData(true);
        $this->assertSame('duplicate', $listed['scans'][0]['workflowStatus']);
        $this->assertSame($existing['key'], $listed['scans'][0]['invoice']['key']);
    }

    public function test_transfer_writes_the_matched_catalog_identity_for_each_line(): void
    {
        $catalog = DB::connection('mysql');
        $catalog->statement("ATTACH DATABASE ':memory:' AS dbo");
        $catalog->statement('CREATE TABLE dbo.tHE_SetItem (anQId INTEGER, acIdent TEXT, acName TEXT, acUM TEXT, acVATCode TEXT)');
        $catalog->statement('CREATE TABLE dbo.tHE_SetTax (acVATCode TEXT, anVAT INTEGER)');
        $catalog->table('dbo.tHE_SetTax')->insert(['acVATCode' => 'P1', 'anVAT' => 17]);
        foreach (['MAT13733' => 'Makaze 16', 'MAT13734' => 'Makaze 20'] as $code => $name) {
            $catalog->table('dbo.tHE_SetItem')->insert([
                'anQId' => (int) substr($code, 3), 'acIdent' => $code, 'acName' => $name, 'acUM' => 'PAR', 'acVATCode' => 'P1',
            ]);
        }
        $articles = $this->mock(PantheonInvoiceArticles::class);
        $articles->shouldReceive('check')->once()->andReturn(['missing' => [], 'codes' => ['MAT13734', 'MAT13733', 'MAT13734']]);
        $service = $this->app->make(PantheonExpenseTransfer::class);
        $items = (new ReflectionMethod($service, 'transferItems'))->invoke($service, $catalog, [[], [], []]);
        $this->assertSame(['MAT13734', 'MAT13733', 'MAT13734'], array_column($items, 'acIdent'));

        $writer = Mockery::mock(Connection::class);
        $insert = Mockery::mock(Builder::class);
        $writer->shouldReceive('table')->once()->with('dbo.tHE_MoveItem')->andReturn($insert);
        $insert->shouldReceive('insert')->once()->with(Mockery::on(fn ($row) => $row['acIdent'] === 'MAT13734'
            && $row['acName'] === 'Makaze 20' && $row['anIdentQId'] === 13734 && $row['acUM'] === 'PAR'
            && $row['acNote'] === 'Naziv na fakturi'))->andReturn(true);
        (new ReflectionMethod($service, 'insertLine'))->invoke($service, $writer, $items[0], 1, '2612000000001', 1, [
            'description' => 'Naziv na fakturi', 'quantity' => '2', 'price' => '10', 'net' => '20', 'discountRate' => '0',
            'taxCode' => 'P1', 'vatRate' => '17', 'base' => '20', 'discount' => '0', 'gross' => '23.40', 'vat' => '3.40',
        ], 0);
    }

    private function transferRequest(string $url): Request
    {
        $line = ['name' => 'Artikal', 'quantity' => 1, 'unitPrice' => 50, 'vatPct' => 17];
        return Request::create($url, 'POST', ['draft' => [
            'supplier' => 'Dobavljač', 'reference' => 'INV-55', 'date' => '2026-12-03', 'currency' => 'BAM',
            'documentType' => '1000', 'expectedKey' => '2610000000001',
            'net' => 100, 'vat' => 17, 'total' => 117, 'lines' => [$line, $line],
        ]]);
    }

    public function test_supplier_matching_uses_active_directory_names_and_avoids_ambiguous_matches(): void
    {
        $db = DB::connection('mysql');
        $db->statement("ATTACH DATABASE ':memory:' AS dbo");
        $db->statement('CREATE TABLE dbo.tHE_SetSubj (anQId INTEGER, acSubject TEXT, acName2 TEXT, acSupplier TEXT, acActive TEXT)');
        foreach ([
            ['STUBLINA d.o.o.', 'T', 'T'], ['STUBLINA d.d.', 'T', 'F'], ['STUBLINA a.d.', 'F', 'T'],
            ['ČELIK d.o.o.', 'T', 'T'], ['ČELIK d.d.', 'T', 'T'], ['ŽICA d. o. o.', 'T', 'T'],
        ] as $index => [$name, $supplier, $active]) {
            $db->table('dbo.tHE_SetSubj')->insert([
                'anQId' => $index + 1, 'acSubject' => $name, 'acName2' => $index === 0 ? 'Stublina Kreševo' : null,
                'acSupplier' => $supplier, 'acActive' => $active,
            ]);
        }
        $pantheon = $this->partialMock(PantheonInvoices::class);
        $pantheon->shouldReceive('db')->andReturn($db);

        $this->assertSame('STUBLINA d.o.o.', $pantheon->matchSupplier('STUBLINA'));
        $this->assertSame('STUBLINA d.o.o.', $pantheon->matchSupplier('STUBLINA KRESEVO'));
        $this->assertSame('ŽICA d. o. o.', $pantheon->matchSupplier('ZICA DOO'));
        $this->assertSame('ČELIK d.d.', $pantheon->matchSupplier('ČELIK d.d.'));
        $this->assertNull($pantheon->matchSupplier('ČELIK'));
        $this->assertNull($pantheon->matchSupplier('STUB'));
    }

    public function test_invoice_origin_filter_requires_an_existing_scan_on_list_and_export(): void
    {
        $scan = $this->scan();
        $prefix = PantheonExpenseTransfer::SCAN_NOTE_PREFIX;
        $pantheon = $this->mock(PantheonInvoices::class);
        $pantheon->shouldReceive('options')->once()->andReturn([]);
        $columns = array_fill_keys(['adDate', 'acIssuer', 'acDoc1', 'acDocType', 'acCurrency', 'anVATIn', 'anForPay',
            'acVerifyStatus', 'acReceiver', 'adDateDoc1', 'adDateInv', 'adDateVAT', 'adDateDue'], null);
        $pantheon->shouldReceive('originCandidates')->twice()->andReturnUsing(fn () => LazyCollection::make([
            (object) (['acKey' => '1', 'scanMarker' => $prefix.Str::uuid()] + $columns),
            (object) (['acKey' => '2', 'scanMarker' => $prefix.$scan->request_id] + $columns),
            (object) (['acKey' => '3', 'scanMarker' => null] + $columns),
        ]));

        $controller = $this->app->make(InvoiceController::class);
        $listed = $controller->index(Request::create('/?origin=orderflow'), $pantheon)->getData(true);
        $exported = $controller->export(Request::create('/?origin=pantheon&format=json'), $pantheon, new CsvExport())->getData(true);

        $this->assertSame(['2'], array_column($listed['invoices'], 'acKey'));
        $this->assertSame(['Orderflow.ai'], array_column($listed['invoices'], 'origin'));
        $this->assertSame(['1', '3'], array_column($exported['rows'], 0));
    }

    private function scan(): AlkusInvoiceScan
    {
        return AlkusInvoiceScan::create([
            'user_id' => 1, 'request_id' => (string) Str::uuid(), 'status' => 'completed',
            'source_name' => 'invoice.pdf', 'source_mime' => 'application/pdf', 'page_count' => 1,
            'estimated_tokens' => 10, 'billed_tokens' => 10, 'token_price_cents' => 1,
            'draft' => ['supplier' => 'Dobavljač', 'reference' => 'Očitana referenca', 'currency' => 'BAM',
                'net' => 102.72, 'vat' => 17.46, 'total' => 120.18, 'lines' => [['code' => 'MAT13929', 'lineNet' => 102.72]]],
        ]);
    }
}
