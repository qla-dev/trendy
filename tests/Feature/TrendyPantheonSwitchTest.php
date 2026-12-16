<?php

namespace Tests\Feature;

use App\Http\Middleware\UseTrendyTestDatabase;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TrendyPantheonSwitchTest extends TestCase
{
    private string $environmentDirectory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->environmentDirectory = sys_get_temp_dir() . '/trendy-switch-' . bin2hex(random_bytes(8));
        mkdir($this->environmentDirectory, 0700);
        $this->app->useEnvironmentPath($this->environmentDirectory);

        $production = ['driver' => 'sqlsrv', 'database' => 'BA_TRENDY'];
        config([
            'database.connections.sqlsrv' => $production,
            'database.connections.work_order_target' => $production,
            'database.connections.ai_order_target' => $production,
            'database.connections.mysql.database' => 'enalog',
            'services.work_order.target_connection' => 'work_order_target',
            'services.ai_order.target_connection' => 'ai_order_target',
        ]);

        Route::middleware('web')->get('/switch-test/databases', fn () => [
            config('database.connections.sqlsrv.database'),
            config('database.connections.work_order_target.database'),
            config('database.connections.ai_order_target.database'),
            config('database.connections.mysql.database'),
        ]);
    }

    protected function tearDown(): void
    {
        $file = $this->environmentDirectory . '/.env.testna';
        if (is_file($file)) {
            unlink($file);
        }
        rmdir($this->environmentDirectory);
        parent::tearDown();
    }

    public function test_qla_can_switch_only_the_pantheon_connections_and_return_to_production(): void
    {
        file_put_contents($this->environmentDirectory . '/.env.testna',
            "DB_DATABASE=BA_TRENDY_TESTNA\nWORK_ORDER_TARGET_DB_DATABASE=BA_TRENDY_TESTNA\nAI_ORDER_TARGET_DB_DATABASE=BA_TRENDY_TESTNA\n");
        $this->actingAs(new User(['username' => 'qla.dev']));

        $this->post('http://localhost/moj-profil/pantheon', ['pantheon_database' => 'test'])
            ->assertRedirect(route('profile.show'))
            ->assertSessionHas(UseTrendyTestDatabase::SESSION_KEY, true);
        $this->get('http://localhost/switch-test/databases')->assertExactJson([
            'BA_TRENDY_TESTNA', 'BA_TRENDY_TESTNA', 'BA_TRENDY_TESTNA', 'enalog',
        ]);
        $this->assertSame('BA_TRENDY', config('database.connections.sqlsrv.database'));

        $this->post('http://localhost/moj-profil/pantheon', ['pantheon_database' => 'production'])
            ->assertSessionMissing(UseTrendyTestDatabase::SESSION_KEY);
        $this->get('http://localhost/switch-test/databases')->assertExactJson([
            'BA_TRENDY', 'BA_TRENDY', 'BA_TRENDY', 'enalog',
        ]);
    }

    public function test_another_admin_cannot_change_or_inherit_the_selection(): void
    {
        $this->actingAs(new User(['username' => 'admin', 'role' => User::ROLE_ADMIN]))
            ->withSession([UseTrendyTestDatabase::SESSION_KEY => true]);
        $this->postJson('http://localhost/moj-profil/pantheon', ['pantheon_database' => 'test'])->assertForbidden();
        $this->get('http://localhost/switch-test/databases')->assertOk()->assertJsonPath('0', 'BA_TRENDY');
    }

    public function test_missing_test_configuration_cannot_fall_back_to_production(): void
    {
        $this->actingAs(new User(['username' => 'qla.dev']));
        $this->post('http://localhost/moj-profil/pantheon', ['pantheon_database' => 'test'])
            ->assertSessionHasErrors('pantheon_database')
            ->assertSessionMissing(UseTrendyTestDatabase::SESSION_KEY);

        $this->withSession([UseTrendyTestDatabase::SESSION_KEY => true])
            ->getJson('http://localhost/switch-test/databases')->assertStatus(503);
        $this->post('http://localhost/moj-profil/pantheon', ['pantheon_database' => 'production'])
            ->assertSessionMissing(UseTrendyTestDatabase::SESSION_KEY);
    }
}
