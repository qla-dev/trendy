<?php

namespace Tests\Feature;

use App\Http\Middleware\AppleReviewDatabase;
use App\Models\User;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AppleReviewTest extends TestCase
{
    private string $catalog = AppleReviewDatabase::DATABASE;

    protected function setUp(): void
    {
        parent::setUp();
        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('Requires pdo_sqlite');
        }
        config([
            'database.default' => 'mysql',
            'database.connections.mysql' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'database.connections.sqlsrv' => ['driver' => 'sqlsrv', 'database' => 'BA_TRENDY', 'host' => 'test.invalid'],
        ]);
        DB::purge('mysql');
        DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, username TEXT, password TEXT, role TEXT, created_at TEXT, updated_at TEXT)');
        (require database_path('migrations/2019_12_14_000001_create_personal_access_tokens_table.php'))->up();
        DB::extend('sqlsrv', function ($cfg) {
            $this->assertSame(AppleReviewDatabase::DATABASE, $cfg['database']);
            $pdo = new \PDO('sqlite::memory:');
            $pdo->sqliteCreateFunction('DB_NAME', fn () => $this->catalog);
            return new SQLiteConnection($pdo, ':memory:');
        });
        User::create(['username' => User::APPLE_REVIEW_USERNAME, 'role' => 'user',
            'name' => 'Apple', 'password' => Hash::make('test-fixture')]);
    }

    private function credentials(): array
    {
        return ['login' => User::APPLE_REVIEW_USERNAME, 'password' => 'test-fixture'];
    }

    public function test_mismatched_database_never_issues_a_token(): void
    {
        $this->catalog = 'BA_TRENDY';
        $this->postJson('/api/auth/login', $this->credentials())->assertStatus(503);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertSame('BA_TRENDY', config('database.connections.sqlsrv.database'));
    }

    public function test_mobile_review_account_has_no_web_or_write_access_and_no_live_scans(): void
    {
        $this->assertFalse(User::first()->canAccessApplication('enalog'));
        $login = $this->postJson('/api/auth/login', $this->credentials())->assertOk()->assertJsonPath('meta.test', true);
        $this->withToken($login->json('data.token'));
        $this->getJson('/api/mobile/ai-scans')->assertOk()->assertJsonPath('meta.test', true)
            ->assertJsonPath('data.items.0.title', 'Primjer_735.pdf');
        $this->postJson('/api/orders', [])->assertForbidden();
        $this->patchJson('/api/auth/profile', ['name' => 'Other'])->assertForbidden();
        $this->getJson('/api/work-orders')->assertForbidden();
        $this->assertSame('BA_TRENDY', config('database.connections.sqlsrv.database'));
        $this->catalog = 'BA_TRENDY';
        $this->getJson('/api/mobile/orders')->assertStatus(503);
        $this->getJson('/api/mobile/work-orders')->assertStatus(503);
        $this->postJson('/api/sara/chat?progress=1', [])->assertStatus(503);
        $this->postJson('/api/auth/logout')->assertOk();
    }

    public function test_report_and_order_aliases_are_restored_after_an_exception(): void
    {
        $original = config('database.connections');
        $targets = config('services.work_order.target_connection');
        try {
            app(AppleReviewDatabase::class)->withClone(function () {
                foreach (['sqlsrv', 'work_order_target', 'ai_order_target'] as $name) {
                    $this->assertSame('BA_TRENDY_TESTNA', config("database.connections.$name.database"));
                }
                $this->assertSame('sqlsrv', config('services.work_order.target_connection'));
                throw new \LogicException('test');
            });
            $this->fail('Expected an exception');
        } catch (\LogicException $e) {
            $this->assertSame('test', $e->getMessage());
        }
        $this->assertSame($original, config('database.connections'));
        $this->assertSame($targets, config('services.work_order.target_connection'));
    }
}
