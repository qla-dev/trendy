<?php

namespace Tests\Feature;

use App\Http\Controllers\Cnc\CncApiController;
use App\Models\Cnc\CncUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CncQuoteCalculationDetailsTest extends TestCase
{
    public function test_calculation_details_survive_quote_creation_and_editing(): void
    {
        config(['database.connections.mysql' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('mysql');
        $database = DB::connection('mysql');
        $database->statement('CREATE TABLE cnc_quotes (id INTEGER PRIMARY KEY, broj_ponude TEXT, created_at TEXT, updated_at TEXT)');
        $database->statement('CREATE TABLE cnc_quote_positions (id INTEGER PRIMARY KEY, quote_id INTEGER, code TEXT, staffel_kolicine TEXT, created_at TEXT, updated_at TEXT)');
        $database->statement('CREATE TABLE cnc_quote_contact_history (id INTEGER PRIMARY KEY, quote_id INTEGER)');
        $database->statement('CREATE TABLE cnc_activity_logs (id INTEGER PRIMARY KEY, actor_id INTEGER, actor_name TEXT, actor_email TEXT, action TEXT, entity_type TEXT, entity_id TEXT, entity_label TEXT, description TEXT, created_at TEXT, updated_at TEXT)');

        $controller = new CncApiController();
        $details = [
            'calculationMode' => 'operations',
            'machineOperations' => [['machine' => 'Haas_UMC500'], ['machine' => 'Haas_ST30Y']],
            'discountPercent' => 100,
            'transportIncluded' => false,
            'drawing' => ['storagePath' => 'drawing.pdf', 'fileName' => 'drawing.pdf'],
        ];
        $position = [
            'code' => 'TEST-001',
            'comment' => 'Test position',
            'staffel_kolicine' => [5, 10],
            'calculation_details' => $details,
        ];

        $created = $controller->storeQuote($this->quoteRequest('POST', [
            'broj_ponude' => 'TEST-001',
            'positions' => [$position],
        ]))->getData(true);
        $reopened = $controller->showQuote($created['id'])->getData(true)['positions'][0];

        $this->assertSame($details, $reopened['calculation_details']);
        $this->assertSame([5, 10], $reopened['staffel_kolicine']);
        $this->assertSame('Test position', $reopened['comment']);

        $position['calculation_details']['discountPercent'] = 0;
        $controller->updateQuote($this->quoteRequest('PUT', ['positions' => [$position]]), $created['id']);
        $reopened = $controller->showQuote($created['id'])->getData(true)['positions'][0];

        $this->assertSame($position['calculation_details'], $reopened['calculation_details']);
    }

    private function quoteRequest(string $method, array $data): Request
    {
        $request = Request::create('/', $method, $data);
        $request->attributes->set('cnc_user', (new CncUser())->forceFill([
            'id' => 1,
            'ime_prezime' => 'Test',
            'email' => 'qa@example.test',
        ]));

        return $request;
    }
}
