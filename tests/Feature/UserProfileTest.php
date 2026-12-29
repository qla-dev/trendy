<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PantheonUserLinks;
use App\Services\Production\PantheonProductionSource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class UserProfileTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('Requires pdo_sqlite.');
        }
        config(['app.url' => 'http://localhost', 'database.connections.mysql' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        URL::forceRootUrl('http://localhost');
        DB::purge('mysql');
        Storage::fake('local');
        DB::connection('mysql')->statement('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, username TEXT, email TEXT, role TEXT, password TEXT, remember_token TEXT, google_id TEXT, apple_id TEXT, nfc_card_uid TEXT, created_at TEXT, updated_at TEXT)');
    }

    public function test_own_profile_uses_bosnian_and_displays_real_account_data(): void
    {
        $user = $this->user('worker');
        $user->update(['google_id' => 'test-google-id']);

        $this->actingAs($user)->withSession(['locale' => 'bs'])
            ->get(route('profile.show'))->assertOk()->assertSee('Ime i prezime')->assertSee('worker@example.test')
            ->assertSee('Lista projekata korisnika')->assertDontSee('1.23k')->assertDontSee('href="/ponude/"', false)
            ->assertDontSee('Nadogradi plan')->assertDontSee('Naplata i planovi')->assertDontSee('lang/en');

        $this->withSession(['locale' => 'en'])->get(route('profile.show', ['tab' => 'connections']))->assertOk()
            ->assertSee('Povezani računi')->assertSee('Google')->assertSee('Povezano')->assertDontSee('test-google-id')
            ->assertSee('Odjavi se')->assertDontSee('Log out')->assertSessionHas('locale', 'en');
        $this->get(route('profile.show', ['tab' => 'security']))->assertOk()->assertSee('Trenutna lozinka');
    }

    public function test_own_profile_saves_name_without_allowing_role_or_identity_changes(): void
    {
        $user = $this->user('worker');
        $other = $this->user('other');

        $this->actingAs($user)->put(route('profile.update'), [
            'name' => 'New Name', 'username' => 'admin', 'role' => 'admin', 'email' => 'other@example.test',
        ])->assertRedirect(route('profile.show'));

        $this->assertSame('New Name', $user->fresh()->name);
        $this->assertSame('worker', $user->fresh()->username);
        $this->assertSame('user', $user->fresh()->role);
        $this->assertSame('worker@example.test', $user->fresh()->email);
        $this->get(route('app-user-view-account', $other->id))->assertForbidden();
    }

    public function test_web_google_link_requires_the_profile_challenge_and_cannot_take_another_users_identity(): void
    {
        config(['services.google.web_client_id' => 'enalog-web']);
        $user = $this->user('qla.dev', 'admin');
        $other = $this->user('other');
        $nonce = 'profile-nonce';
        $token = fn (string $value) => 'header.'.base64_encode(json_encode(['nonce' => $value])).'.signature';
        $url = route('profile.social.link', 'google');
        $this->actingAs($user)->withSession([
            'profile.social_challenge' => ['user' => $user->id, 'nonce' => $nonce, 'expires' => time() + 300],
        ]);
        Http::fake(['https://oauth2.googleapis.com/tokeninfo*' => Http::response([
            'aud' => 'enalog-web', 'sub' => 'google-subject', 'email' => 'different@example.test',
            'email_verified' => true, 'exp' => time() + 300,
        ])]);

        $this->actingAs($other)->postJson($url, ['identity_token' => $token($nonce)])->assertForbidden();
        $this->actingAs($user);
        $this->postJson($url, ['identity_token' => $token('wrong')])->assertUnauthorized();
        $this->assertNull($user->fresh()->google_id);
        $other->update(['google_id' => 'google-subject']);
        $this->postJson($url, ['identity_token' => $token($nonce)])->assertConflict();
        $other->update(['google_id' => null]);
        $this->postJson($url, ['identity_token' => $token($nonce)])->assertOk();
        $this->assertSame('google-subject', $user->fresh()->google_id);
        $this->assertSame('qla.dev@example.test', $user->fresh()->email);
        $this->assertNull($other->fresh()->google_id);
    }

    public function test_only_superadmin_can_manually_link_pantheon_without_overwriting_an_existing_automatic_match(): void
    {
        $admin = $this->user('qla.dev', 'admin');
        $existing = $this->user('admin', 'admin');
        $existing->update(['name' => 'Lejla Krnjić']);
        $worker = $this->user('worker');
        $database = DB::connection('mysql');
        $accounts = collect([(object) ['anUserId' => 57, 'acUserId' => 'TREN_LEK', 'acTitle' => 'Lejla Krnjić']]);
        $this->mock(PantheonProductionSource::class)->shouldReceive('connection')->andReturn($database);
        $links = $this->partialMock(PantheonUserLinks::class);
        $links->shouldReceive('activeUsers')->with($database)->andReturn($accounts);
        $links->shouldReceive('manual')->andReturn(null);
        $links->shouldReceive('save')->once()->with($database, \Mockery::on(fn ($user) => $user->is($worker)), 57);

        $workerUrl = route('profile.pantheon.account', $worker);
        $existingUrl = route('profile.pantheon.account', $existing);
        $this->actingAs($worker)->putJson($workerUrl, ['pantheon_user_id' => 57])->assertForbidden();
        $this->actingAs($admin)->getJson($existingUrl)->assertOk()
            ->assertJsonPath('linked.id', 57)->assertJsonPath('automatic', true)->assertJsonPath('editable', false);
        $this->putJson($existingUrl, ['pantheon_user_id' => 57])->assertConflict();
        $this->putJson($workerUrl, ['pantheon_user_id' => 999])->assertUnprocessable();
        $this->putJson($workerUrl, ['pantheon_user_id' => 57])->assertNoContent();
    }

    public function test_cnc_access_can_be_granted_and_disabled_only_by_a_manager_without_replacing_the_profile(): void
    {
        DB::connection('mysql')->statement('CREATE TABLE cnc_users (id INTEGER PRIMARY KEY, enalog_user_id INTEGER UNIQUE, ime_prezime TEXT, email TEXT, password TEXT, role TEXT, aktivan INTEGER, permissions TEXT, created_at TEXT, updated_at TEXT)');
        $manager = $this->user('qla.dev', 'admin');
        $regularAdmin = $this->user('team-admin', 'admin');
        $worker = $this->user('worker');
        $url = route('app-user-permissions.update', $worker);

        $this->actingAs($worker)->get(route('profile.show'))->assertOk()->assertDontSee('href="/ponude/"', false);
        $this->put($url, ['enabled' => '1'])->assertForbidden();
        $this->actingAs($manager)->put(route('app-user-permissions.update', $manager), ['enabled' => '1'])->assertForbidden();
        $this->actingAs($regularAdmin)->put($url, ['enabled' => '1'])->assertRedirect(route('app-user-permissions', $worker));
        $profile = $worker->fresh()->cncProfile()->firstOrFail();
        $this->assertTrue($profile->aktivan);
        $this->assertSame(['quotes' => ['view' => true]], $profile->permissions);

        $this->actingAs($worker->fresh())->get(route('profile.show'))->assertOk()->assertSee('href="/ponude/"', false);
        $this->get(route('cnc.entry'))->assertRedirect(url('ponude').'/');
        $this->actingAs($manager)->put($url, ['enabled' => '0'])->assertRedirect(route('app-user-permissions', $worker));
        $this->assertFalse($profile->fresh()->aktivan);
        $this->assertSame($profile->id, $worker->fresh()->cncProfile()->first()->id);
        $this->actingAs($worker->fresh())->get(route('profile.show', ['tab' => 'connections']))
            ->assertOk()->assertSee('Povezano · pristup isključen')->assertDontSee('href="/ponude/"', false);
        $this->get(route('cnc.entry'))->assertForbidden();
    }

    public function test_admin_views_only_basic_selected_user_profile(): void
    {
        $admin = $this->user('admin', 'admin');
        $user = $this->user('worker');

        $this->actingAs($admin)->withSession(['locale' => 'en'])
            ->get(route('app-user-view-account', $user->id))
            ->assertOk()->assertSee('worker@example.test')->assertSee('Profil')->assertDontSee('Lista projekata korisnika')
            ->assertDontSee('Aktivnosti korisnika')->assertDontSee('Završeni zadaci')->assertDontSee('tab=connections');
        foreach (['security', 'notifications', 'connections'] as $tab) {
            $this->get(route('app-user-view-account', ['id' => $user->id, 'tab' => $tab]))->assertForbidden();
        }
        $this->get(route('app-user-view-account', ['id' => $admin->id, 'tab' => 'security']))
            ->assertOk()->assertSee('Trenutna lozinka');
    }

    public function test_qla_can_view_all_tabs_for_another_user(): void
    {
        $superadmin = $this->user('qla.dev', 'admin');
        $user = $this->user('worker');

        $this->actingAs($superadmin)->get(route('app-user-view-account', ['id' => $user->id, 'tab' => 'connections']))
            ->assertOk()->assertSee('worker@example.test')->assertSee('Povezani računi')
            ->assertSee(route('app-user-view-account', ['id' => $user->id, 'tab' => 'security']));
        $this->get(route('app-user-view-account', ['id' => $user->id, 'tab' => 'security']))
            ->assertOk()->assertSee('Nedavni uređaji')->assertDontSee('Trenutna lozinka');
    }

    public function test_users_list_works_before_company_rollout_and_links_to_selected_profile(): void
    {
        $admin = $this->user('admin', 'admin');
        $user = $this->user('worker');

        $this->actingAs($admin)->get(route('app-user-list'))->assertOk()
            ->assertSee('Lista Korisnika')->assertSee($user->email)
            ->assertSee('data-profile-url="' . url('app/user/view/account') . '"', false);
        $this->get(route('app-user-view-account', $user->id))->assertOk()->assertSee($user->email);
    }

    public function test_device_history_records_current_session_and_is_specific_to_user(): void
    {
        $user = $this->user('worker');
        $other = $this->user('other');
        $admin = $this->user('qla.dev', 'admin');

        $this->actingAs($user)->withSession(['locale' => 'bs'])
            ->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0) Chrome/131.0.0.0 Safari/537.36')
            ->get(route('profile.show', ['tab' => 'security']))->assertOk()
            ->assertSee('Google Chrome')->assertSee('Windows')->assertSee('127.0.0.1');
        $this->get(route('profile.show', ['tab' => 'security']))->assertOk();
        $this->assertCount(1, app(\App\Support\UserDeviceHistory::class)->recent($user));

        $this->actingAs($admin)->get(route('app-user-view-account', ['id' => $user->id, 'tab' => 'security']))
            ->assertOk()->assertSee('Google Chrome');
        $this->get(route('app-user-view-account', ['id' => $other->id, 'tab' => 'security']))
            ->assertOk()->assertSee('Još nema evidentiranih uređaja.');
    }

    public function test_cnc_menu_remains_available_when_linked_profile_exists(): void
    {
        $user = $this->user('worker');
        DB::connection('mysql')->statement('CREATE TABLE cnc_users (id INTEGER PRIMARY KEY, enalog_user_id INTEGER, aktivan INTEGER)');
        DB::connection('mysql')->table('cnc_users')->insert(['enalog_user_id' => $user->id, 'aktivan' => 1]);

        $this->actingAs($user)->get(route('profile.show'))->assertOk()->assertSee('href="/ponude/"', false);
    }

    public function test_password_change_returns_to_security_tab_in_bosnian(): void
    {
        $user = $this->user('worker');
        $this->actingAs($user)->withSession(['locale' => 'en'])
            ->post(route('profile.password'), [
                'current_password' => 'test-password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])->assertRedirect(route('profile.show', ['tab' => 'security']))
            ->assertSessionHas('status', 'Lozinka je promijenjena.');

        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
    }

    private function user(string $username, string $role = 'user'): User
    {
        return User::create([
            'name' => ucfirst($username), 'username' => $username, 'email' => $username . '@example.test',
            'role' => $role, 'password' => Hash::make('test-password'),
        ]);
    }
}
