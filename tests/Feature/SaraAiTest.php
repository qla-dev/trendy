<?php

namespace Tests\Feature;

use App\Models\OrderAiScan;
use App\Models\SaraAiReply;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class SaraAiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.connections.mysql' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'cache.stores.file' => ['driver' => 'array'],
            'ai-order-scan.openrouter.api_key' => 'test-key',
        ]);
        foreach ([
            '2026_05_17_000001_create_order_ai_scans_table.php',
            '2026_05_22_000001_add_page_metrics_to_order_ai_scans_table.php',
            '2026_05_22_000002_add_inbox_metadata_to_order_ai_scans_table.php',
            '2026_12_04_000001_create_sara_ai_replies_table.php',
        ] as $migration) {
            (require database_path('migrations/mysql/'.$migration))->up();
        }
    }

    public function test_a_saved_reply_charges_one_token_and_appears_in_filtered_usage_history(): void
    {
        $this->signIn('qla.dev');
        OrderAiScan::create([
            'source_file_name' => 'narudzba.pdf', 'source_file_path' => 'narudzba.pdf',
            'status' => 'transferred', 'transferred_at' => now(), 'processed_at' => now(), 'page_count' => 1,
        ]);
        Http::fake(['*' => Http::sequence()
            ->push(['choices' => [['message' => ['content' => json_encode([
                'answer' => '**Pregled radnih naloga.**', 'suggestions' => [], 'charts' => [],
            ])]]]])
            ->push([], 503)]);

        $id = (string) Str::uuid();
        $request = ['conversationId' => $id, 'revision' => 0, 'messages' => [
            ['role' => 'user', 'content' => 'Koji su radni nalozi otvoreni?'],
        ]];
        $this->postJson(route('sara-ai.chat'), $request)->assertOk()->assertJsonPath('tokenTotal', 11);
        $this->postJson(route('sara-ai.chat'), $request)->assertConflict()
            ->assertJsonPath('code', 'chat_revision_conflict');
        $this->postJson(route('sara-ai.chat'), ['revision' => 2] + $request)->assertStatus(502);
        $this->assertSame(1, SaraAiReply::count());
        Http::assertSentCount(2);

        $this->getJson(route('sara-ai.conversation', ['conversationId' => $id]))->assertOk()->assertJsonPath(
            'messages.1.content', '**Pregled radnih naloga.**'
        );
        $this->getJson(route('sara-ai.conversations'))->assertOk()->assertJsonPath('0.id', $id);
        $this->get(route('app-ai-token-history'))->assertOk()->assertSee('Historija potrošnje')
            ->assertSee('narudzba.pdf')->assertSee('AI poruka')->assertSee('Pregled radnih naloga.')
            ->assertDontSee('**Pregled radnih naloga.**')->assertSee('Koji su radni nalozi otvoreni?')
            ->assertSee('Otvori razgovor')->assertSee(route('sara-ai.index', ['conversation' => $id], false));
        $this->get(route('app-ai-token-history', ['activity' => 'sara_ai']))->assertOk()
            ->assertSee('AI poruka')->assertDontSee('narudzba.pdf');
        $this->get(route('app-ai-token-history', ['activity' => 'ai_scan']))->assertOk()
            ->assertSee('narudzba.pdf')->assertDontSee('AI poruka');
        $this->get(route('app-ai-token-history', ['file_name' => 'narudzba']))->assertOk()
            ->assertSee('narudzba.pdf')->assertDontSee('AI poruka');
        $this->get(route('sara-ai.index'))->assertOk()
            ->assertSee('class="header-navbar', false)
            ->assertSee('data-menu-hover="false"', false)
            ->assertSee(route('sara-ai.frame', [], false));
    }

    public function test_another_admin_with_the_same_email_cannot_open_sara_ai(): void
    {
        $this->signIn('other', 'colakovic.vedad@qla.dev');
        $this->get(route('sara-ai.index'))->assertForbidden();
        $this->get(route('sara-ai.frame'))->assertForbidden();
        $this->getJson(route('sara-ai.conversations'))->assertForbidden();
        $this->getJson(route('sara-ai.conversation', ['conversationId' => (string) Str::uuid()]))->assertForbidden();
        $this->postJson(route('sara-ai.chat'), [])->assertForbidden();
        $this->get(route('app-ai-token-history', ['activity' => 'sara_ai']))->assertOk()
            ->assertDontSee('SaraAI poruke')->assertDontSee('sara-ai-launcher');
    }

    private function signIn(string $username, ?string $email = null): void
    {
        $user = new User(['name' => 'Preview', 'username' => $username, 'email' => $email, 'role' => 'admin']);
        $user->id = 42;
        $this->actingAs($user, 'web');
    }
}
