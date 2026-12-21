<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MobileLoginTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('Requires pdo_sqlite.');
        }
        config([
            'database.default' => 'mysql',
            'database.connections.mysql' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        DB::purge('mysql');
        DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, username TEXT,
            password TEXT NOT NULL, role TEXT, email_verified_at TEXT, created_at TEXT, updated_at TEXT)');
        (require database_path('migrations/mysql/2026_12_21_000001_add_social_login_to_users_table.php'))->up();
        (require database_path('migrations/2019_12_14_000001_create_personal_access_tokens_table.php'))->up();
    }

    public function test_email_login_and_authenticated_profile(): void
    {
        User::create(['name' => 'Test', 'email' => 'test@example.com', 'password' => Hash::make('example')]);
        $response = $this->postJson('/api/auth/login', ['email' => 'test@example.com', 'password' => 'example']);
        $response->assertOk()->assertJsonStructure(['data' => ['token']]);
        $this->withToken($response->json('data.token'))->getJson('/api/auth/me')
            ->assertOk()->assertJsonPath('data.email', 'test@example.com');
    }

    public function test_external_identity_cannot_create_a_business_account(): void
    {
        config(['services.google.client_ids' => ['enalog-test']]);
        Http::fake(['*' => Http::response([
            'aud' => 'enalog-test', 'sub' => 'external', 'exp' => time() + 120,
            'email' => 'external@example.com', 'email_verified' => true,
        ])]);
        $this->postJson('/api/auth/google', ['id_token' => 'fixture'])->assertForbidden();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_only_the_public_enalog_clients_can_sign_in_an_existing_google_user(): void
    {
        $clients = json_decode(file_get_contents(base_path('mobile/app.json')), true)['expo']['extra']['googleAuth'];
        $this->assertEqualsCanonicalizing([$clients['iosClientId'], $clients['webClientId']], config('services.google.client_ids'));
        $user = User::create(['name' => 'Test', 'email' => 'test@example.com', 'password' => Hash::make('example')]);
        $payload = ['sub' => 'test-google', 'exp' => time() + 120, 'email' => $user->email, 'email_verified' => true];
        Http::fake(['*' => Http::sequence()
            ->push(['aud' => 'another-client'] + $payload)
            ->push(['aud' => $clients['iosClientId']] + $payload)
            ->push(['aud' => $clients['webClientId']] + $payload)]);

        $this->postJson('/api/auth/google', ['id_token' => 'wrong-audience'])->assertUnauthorized();
        $this->assertDatabaseCount('personal_access_tokens', 0);
        foreach (['ios', 'web'] as $platform) {
            $this->postJson('/api/auth/google', ['id_token' => $platform])
                ->assertOk()->assertJsonPath('data.user.id', $user->id)->assertJsonStructure(['data' => ['token']]);
        }
        $this->assertSame('test-google', $user->fresh()->google_id);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_one_field_accepts_email_or_username_and_accounts_without_email(): void
    {
        User::create(['name' => 'Test', 'username' => 'korisnik.1', 'email' => 'test@example.com', 'password' => Hash::make('example')]);
        User::create(['name' => 'Drugi', 'username' => 'korisnik.2', 'password' => Hash::make('example')]);
        foreach (['test@example.com', ' korisnik.1 '] as $identifier) {
            $this->postJson('/api/auth/login', ['login' => $identifier, 'password' => 'example'])
                ->assertOk()->assertJsonPath('data.user.id', 1);
        }
        $this->postJson('/api/auth/login', ['login' => 'korisnik.2', 'password' => 'example'])
            ->assertOk()->assertJsonPath('data.user.email', null);
        $this->postJson('/api/auth/login', ['username' => 'korisnik.2', 'password' => 'wrong'])
            ->assertStatus(422)->assertJsonValidationErrors('login');
        $this->assertDatabaseCount('personal_access_tokens', 3);
    }

    public function test_mobile_data_requires_an_internal_user(): void
    {
        $this->getJson('/api/mobile/orders')->assertUnauthorized();
        $supplier = new User(['role' => User::ROLE_SUPPLIER]);
        $this->actingAs($supplier, 'sanctum')->getJson('/api/mobile/orders')->assertForbidden();
    }
}
