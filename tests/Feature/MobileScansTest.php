<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MobileScansTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('Requires pdo_sqlite.');
        }
        config(['database.connections.mysql' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::purge('mysql');
        $this->actingAs(new User(['role' => User::ROLE_USER]), 'sanctum');
    }

    public function test_scan_list_works_with_each_generation_of_the_scan_table(): void
    {
        (require database_path('migrations/mysql/2026_05_17_000001_create_order_ai_scans_table.php'))->up();
        $scans = DB::connection('mysql')->table('order_ai_scans');
        $scans->insert(['source_file_name' => 'Test.pdf', 'source_file_path' => 'private/test.pdf']);
        $this->getJson('/api/mobile/ai-scans')->assertOk()->assertJsonPath('data.items.0.tokens', 0);

        (require database_path('migrations/mysql/2026_05_22_000001_add_page_metrics_to_order_ai_scans_table.php'))->up();
        (require database_path('migrations/mysql/2026_05_22_000002_add_inbox_metadata_to_order_ai_scans_table.php'))->up();
        (require database_path('migrations/mysql/2026_06_04_000004_add_document_profile_to_order_ai_scans_table.php'))->up();
        $scans->update(['page_count' => 2, 'billed_tokens' => 937, 'document_profile' => 'Test']);
        $this->getJson('/api/mobile/ai-scans')->assertOk()
            ->assertJsonPath('data.items.0.confidence', null)
            ->assertJsonPath('data.items.0.pages', 2)
            ->assertJsonPath('data.items.0.tokens', 937)
            ->assertJsonPath('data.stats.4.value', '937')
            ->assertDontSee('private/test.pdf');

        (require database_path('migrations/mysql/2026_06_22_000001_add_extraction_telemetry_to_order_ai_scans_table.php'))->up();
        $scans->update(['confidence_score' => 0.875]);
        $this->getJson('/api/mobile/ai-scans')->assertOk()->assertJsonPath('data.items.0.confidence', 0.875);
    }

    public function test_database_errors_never_include_sql_in_mobile_responses(): void
    {
        config(['app.debug' => true]);
        $this->getJson('/api/mobile/ai-scans')->assertStatus(503)
            ->assertDontSee('SQLSTATE')->assertDontSee('order_ai_scans')->assertJsonMissingPath('trace');
    }
}
