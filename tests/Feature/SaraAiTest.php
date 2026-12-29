<?php

namespace Tests\Feature;

use App\Models\OrderAiScan;
use App\Models\SaraAiReply;
use App\Models\User;
use App\Services\SaraAi\BusinessChat;
use App\Services\SaraAi\Mj2Report;
use App\Services\SaraAi\WorkerFinancials;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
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
            '2026_12_10_000001_share_sara_ai_conversations.php',
        ] as $migration) {
            (require database_path('migrations/mysql/'.$migration))->up();
        }
    }

    public function test_mobile_can_list_and_continue_the_same_shared_threads_as_web(): void
    {
        $this->signIn('trendy-admin');
        $reply = ['answer' => 'Result', 'charts' => [], 'sources' => [], 'suggestions' => []];
        for ($i = 0; $i < 51; $i++) {
            $id = (string) Str::uuid();
            SaraAiReply::create([
                'user_id' => 43, 'conversation_id' => $id, 'revision' => 0,
                'question' => "Question $i", 'reply' => $reply,
            ]);
        }

        $web = $this->getJson(route('sara-ai.conversations'))->assertOk()->assertJsonCount(51)->json();
        $this->assertSame($id, $web[0]['id']);
        $this->actingAs(auth('web')->user(), 'sanctum');
        $this->getJson('/api/sara/conversations')->assertOk()->assertJsonPath('data', $web);
        $this->mock(BusinessChat::class)->shouldReceive('answer')->once()
            ->withArgs(fn ($history) => array_column($history, 'content') === ['Question 50', 'Result', 'More'])
            ->andReturn($reply);
        $payload = [
            'conversationId' => $id, 'messages' => [['role' => 'user', 'content' => 'More']],
        ];
        Cache::store('file')->lock("sara-ai:$id", 180)->get(function () use ($payload) {
            $this->postJson('/api/sara/chat', $payload)->assertStatus(409);
        });
        $this->postJson('/api/sara/chat', $payload)->assertOk()->assertJsonPath('data.revision', 2);
        $mobile = $this->getJson('/api/sara/conversations/'.$id)->assertOk()->assertJsonCount(4, 'data.messages')->json('data');
        $this->signIn('qla.dev', id: 43);
        $this->getJson(route('sara-ai.conversation', ['conversationId' => $id]))->assertOk()->assertExactJson($mobile);
    }

    public function test_mj2_chat_uses_each_requested_period_and_preserves_its_download(): void
    {
        $this->signIn('trendy-admin');
        $id = (string) Str::uuid();
        $periods = [['2026-02-01', '2026-02-28', 'MJ2', ''], ['2026-08-01', '2026-08-31', 'W753188', 'W753188']];
        $report = $this->partialMock(Mj2Report::class);
        $responses = Http::sequence();
        foreach ($periods as [$from, $to, $toolSearch, $product]) {
            $filters = ['report' => 'mj2', 'from' => $from, 'to' => $to, 'search' => $toolSearch];
            $report->shouldReceive('build')->with('mj2', $from, $to, $product)->twice()->andReturn([
                'summary' => ['products' => 1], 'filename' => "MJ2_{$from}_{$to}.xlsx",
                'sheets' => [['name' => 'MJ2', 'columns' => ['Šifra'],
                    'rows' => [['W753188', 'Proizvod', 20, 30, 10, 5, 'KO', null, null]]]],
            ]);
            $responses->push(['choices' => [['message' => ['tool_calls' => [[
                'id' => 'mj2', 'type' => 'function', 'function' => ['name' => 'trendy_report', 'arguments' => json_encode($filters)],
            ]]]]]]);
            $responses->push(['choices' => [['message' => ['content' => '{"answer":"","suggestions":[],"charts":[]}']]]]);
        }
        Http::fake(['*' => $responses]);

        foreach ($periods as $index => [$from, $to, $toolSearch, $product]) {
            $url = route('sara-ai.mj2', ['report' => 'mj2', 'from' => $from, 'to' => $to, 'search' => $product], false);
            $response = $this->postJson(route('sara-ai.chat', $index === 0 ? [] : ['progress' => 1]), [
                'conversationId' => $id, 'revision' => 2 * $index,
                'messages' => [['role' => 'user', 'content' => "MJ2 od $from do $to $product"]],
            ])->assertOk();
            if ($index === 0) {
                $reply = $response->json();
            } else {
                $response->assertHeader('Content-Type', 'application/x-ndjson');
                $events = array_map(fn ($line) => json_decode($line, true, 512, JSON_THROW_ON_ERROR), explode("\n", trim($response->streamedContent())));
                $this->assertSame(['type' => 'progress', 'phase' => 'mj2'], $events[0]);
                $this->assertSame('result', $events[1]['type']);
                $reply = $events[1]['reply'];
            }
            $this->assertSame('Preuzmi MJ2', $reply['sources'][0]['reference']);
            $this->assertTrue($reply['sources'][0]['download']);
            $this->assertSame($url, $reply['sources'][0]['url']);
            $this->assertStringContainsString("$from – $to", $reply['answer']);
            $this->assertStringContainsString('| Šifra | Izrađeno |', $reply['answer']);
            $this->getJson($url)->assertOk()->assertJsonPath('filename', "MJ2_{$from}_{$to}.xlsx");
            $this->getJson(route('sara-ai.conversation', ['conversationId' => $id]))->assertOk()
                ->assertJsonPath('messages.'.(2 * $index + 1).'.sources.0.url', $url);
        }
    }

    public function test_a2i_and_worker_activity_show_names_and_use_distinct_downloads(): void
    {
        $this->signIn('trendy-admin');
        $service = $this->partialMock(Mj2Report::class);
        $work = ['name' => 'Evidencija rada', 'columns' => ['Radni nalog', 'Radnik', 'Minute'],
            'rows' => [['26-6000-000009', 'Testni Radnik', 15.0]]];
        $orders = ['name' => 'A2I', 'columns' => ['Radni nalog', 'Izrada (KM)'],
            'rows' => [['26-6000-000009', 25.0]]];
        $responses = Http::sequence();
        $id = (string) Str::uuid();

        foreach ([
            ['a2i', 'A2I', '', 'A2I.xlsx', [$orders, $work]],
            ['worker_activity', '26-6000-000009', '26-6000-000009', 'Evidencija_rada.xlsx', [$work]],
        ] as [$report, $toolSearch, $search, $filename, $sheets]) {
            $filters = ['report' => $report, 'from' => '2026-01-01', 'to' => '2026-12-11', 'search' => $toolSearch];
            $service->shouldReceive('build')->with($report, $filters['from'], $filters['to'], $search)->twice()->andReturn([
                'summary' => ['orders' => 1, 'cost' => 25, 'sales' => 50, 'margin' => 25],
                'filename' => $filename, 'sheets' => $sheets,
            ]);
            $responses->push(['choices' => [['message' => ['tool_calls' => [[
                'id' => $report, 'type' => 'function', 'function' => ['name' => 'trendy_report', 'arguments' => json_encode($filters)],
            ]]]]]]);
            $responses->push(['choices' => [['message' => ['content' => '{"answer":"","suggestions":[],"charts":[]}']]]]);
        }
        Http::fake(['*' => $responses]);

        foreach (['Prikaži A2I' => 'Preuzmi A2I', 'Ko je radio na nalogu?' => 'Preuzmi evidenciju rada'] as $question => $label) {
            $revision = $question === 'Prikaži A2I' ? 0 : 2;
            $reply = $this->postJson(route('sara-ai.chat'), [
                'conversationId' => $id, 'revision' => $revision,
                'messages' => [['role' => 'user', 'content' => $question]],
            ])->assertOk()->assertJsonPath('sources.0.reference', $label);
            $this->assertStringContainsString('Testni Radnik', $reply->json('answer'));
            $this->getJson($reply->json('sources.0.url'))->assertOk()
                ->assertJsonPath('filename', $revision === 0 ? 'A2I.xlsx' : 'Evidencija_rada.xlsx');
        }
    }

    public function test_non_admin_gets_a_chat_explanation_for_restricted_questions(): void
    {
        Http::fake();
        $this->signIn('qla.dev', role: 'user');
        foreach (['mozes li mi napraviti spisak ljudi sa njihovim netto platama', 'Neto plaće zaposlenih', 'Obračun plata',
            'Koliku maržu su napravili radnici?', 'profitabilnost po radniku', 'marze radnika'] as $question) {
            $response = $this->postJson(route('sara-ai.chat'), [
                'conversationId' => (string) Str::uuid(), 'revision' => 0,
                'messages' => [['role' => 'user', 'content' => $question]],
            ])->assertOk()->assertJsonPath('charts', []);
            $response->assertJsonPath('answer', WorkerFinancials::DENIED)->assertJsonPath('sources', []);
        }
        $this->getJson(route('sara-ai.mj2', ['report' => 'worker_margin', 'from' => '2026-01-01', 'to' => '2026-01-31']))->assertForbidden();
        $this->actingAs(auth('web')->user(), 'sanctum');
        $this->postJson('/api/sara/chat', ['conversationId' => (string) Str::uuid(),
            'messages' => [['role' => 'user', 'content' => 'Plate']]])
            ->assertOk()->assertJsonPath('data.answer', WorkerFinancials::DENIED);
        Http::assertNothingSent();
    }

    public function test_indirect_margin_tool_call_and_legacy_margin_threads_are_restricted(): void
    {
        $this->signIn('qla.dev', role: 'user');
        $id = (string) Str::uuid();
        foreach ([0, 2] as $revision) {
            SaraAiReply::create([
                'user_id' => 42, 'conversation_id' => $id, 'revision' => $revision,
                'question' => 'Pitanje '.$revision,
                'reply' => ['answer' => 'Odgovor', 'charts' => [], 'suggestions' => [],
                    'sources' => $revision ? [['url' => '/report?report=worker_margin']] : []],
            ]);
        }
        $this->getJson(route('sara-ai.conversations'))->assertExactJson([]);
        $this->getJson(route('sara-ai.conversation', ['conversationId' => $id]))->assertNotFound();
        $this->mock(Mj2Report::class)->shouldNotReceive('build');
        $call = [
            'id' => 'report', 'function' => ['name' => 'trendy_report', 'arguments' => '{"report":"worker_margin"}'],
        ];
        Http::fake(['*' => Http::sequence()->push(['choices' => [['message' => ['tool_calls' => [$call]]]]])]);
        $this->postJson(route('sara-ai.chat'), [
            'conversationId' => (string) Str::uuid(), 'revision' => 0,
            'messages' => [['role' => 'user', 'content' => 'Ko je najviše doprinio?']],
        ])->assertOk()->assertJsonPath('answer', WorkerFinancials::DENIED);
        $this->signIn('trendy-admin');
        $this->getJson(route('sara-ai.conversation', ['conversationId' => $id]))->assertOk();
    }

    public function test_admin_payroll_is_private_in_storage_history_and_follow_ups(): void
    {
        $call = ['id' => 'net', 'type' => 'function',
            'function' => ['name' => 'trendy_report', 'arguments' => '{"report":"payroll"}']];
        $summary = 'U posljednjem knjiženom obračunu je jedan radnik.';
        Http::fake(['*' => Http::sequence()
            ->push(['choices' => [['message' => ['tool_calls' => [$call]]]]])
            ->push(['choices' => [['message' => ['content' => json_encode(['answer' => $summary, 'charts' => [], 'suggestions' => []])]]]])]);
        config(['services.work_order.target_connection' => 'mysql']);
        DB::connection('mysql')->unprepared("
            CREATE TABLE tHR_SlryCalcSum (acKey, acWorker, acDocType, acValid, acPeriod, anNet);
            CREATE TABLE tHR_SlryPrep (acKey, acPosted);
            CREATE TABLE tHR_SlryCalcPrsn (acKey, acWorker, acName, acSurname);
            INSERT INTO tHR_SlryPrep VALUES (1, 'T'), (2, 'F');
            INSERT INTO tHR_SlryCalcSum VALUES (1, 10, 'P000', 'T', '2026-11', 1234.56), (2, 10, 'P000', 'T', '2026-12', 9000);
            INSERT INTO tHR_SlryCalcPrsn VALUES (1, 10, 'Test', 'Radnik');
        ");
        $this->signIn('trendy-admin');
        $id = (string) Str::uuid();
        $payload = ['conversationId' => $id, 'revision' => 0,
            'messages' => [['role' => 'user', 'content' => 'mozes li mi napraviti spisak ljudi sa njihovim netto platama']]];
        $answer = $this->postJson(route('sara-ai.chat'), $payload)->assertOk()->json('answer');
        $this->assertStringStartsWith($summary, $answer);
        $messages = Http::recorded()[1][0]['messages'];
        $tool = json_decode(end($messages)['content'], true);
        $this->assertNotEmpty($tool['display']);
        unset($tool['display']);
        $this->assertSame(['report' => 'payroll', 'month' => '2026-11', 'workers' => 1, 'currency' => 'KM'], $tool);
        $this->assertStringContainsString('| Test Radnik | 1.234,56 |', $answer);
        $this->assertStringContainsString('2026-11', $answer);
        $turn = SaraAiReply::firstOrFail();
        $this->assertStringNotContainsString('Test Radnik', $turn->getRawOriginal('reply'));
        $this->assertStringNotContainsString('1.234,56', $turn->contextMessages()[1]['content']);
        $url = route('sara-ai.conversation', ['conversationId' => $id]);
        $this->getJson($url)->assertOk()->assertJsonPath('messages.1.content', $answer);
        $this->signIn('qla.dev', role: 'user', id: 43);
        $this->getJson($url)->assertNotFound();
        $this->getJson(route('sara-ai.conversations'))->assertExactJson([]);
        $payload['revision'] = 2;
        $payload['messages'][0]['content'] = 'Ponovi tabelu';
        $this->postJson(route('sara-ai.chat'), $payload)->assertNotFound();
        $this->actingAs(auth('web')->user(), 'sanctum');
        $this->getJson('/api/sara/conversations/'.$id)->assertNotFound();
        $this->getJson('/api/sara/conversations')->assertJsonPath('data', []);
        $this->postJson('/api/sara/chat', $payload)->assertNotFound();
        Http::assertSentCount(2);
    }

    public function test_initial_worker_margin_request_shows_every_worker_and_their_margin_in_chat(): void
    {
        $this->signIn('trendy-admin');
        $filters = ['report' => 'worker_margin', 'from' => '2026-01-01', 'to' => '2026-12-11', 'search' => ''];
        $rows = array_map(fn ($index) => ["Testni Radnik $index", 100.0 - $index], range(1, 16));
        $this->partialMock(Mj2Report::class)->shouldReceive('build')
            ->with('worker_margin', '2026-01-01', '2026-12-11', '')->once()->andReturn([
                'summary' => ['orders' => 10, 'workers' => 16, 'revenue' => 2000, 'cost' => 600,
                    'margin' => 1400, 'margin_percent' => 70],
                'sheets' => [
                    ['name' => 'MJ2'],
                    ['name' => 'Po radniku', 'columns' => ['Radnik', 'Proizvodna marža (KM)'], 'rows' => $rows],
                ],
            ]);
        Http::fake(['*' => Http::sequence()
            ->push(['choices' => [['message' => ['tool_calls' => [[
                'id' => 'worker_margin', 'type' => 'function',
                'function' => ['name' => 'trendy_report', 'arguments' => json_encode($filters)],
            ]]]]]])
            ->push(['choices' => [['message' => ['content' => '{"answer":"","suggestions":[],"charts":[]}']]]])]);

        $reply = $this->postJson(route('sara-ai.chat'), [
            'conversationId' => (string) Str::uuid(), 'revision' => 0,
            'messages' => [['role' => 'user', 'content' => 'Možeš li mi dati profitabilnost po radniku za period od 01.01.2026 pa do danas?']],
        ])->assertOk()->assertJsonPath('sources.0.reference', 'Preuzmi maržu po radniku');
        $answer = $reply->json('answer');
        $this->assertStringContainsString('| Testni Radnik 1 | 99,00 |', $answer);
        $this->assertStringContainsString('| Testni Radnik 16 | 84,00 |', $answer);
        $this->assertLessThan(strpos($answer, '| Obračun | Vrijednost |'), strpos($answer, '| Radnik | Proizvodna marža (KM) |'));
    }

    public function test_admins_share_conversations_and_usage_history(): void
    {
        $this->signIn('trendy-admin');
        OrderAiScan::create([
            'source_file_name' => 'narudzba.pdf', 'source_file_path' => 'narudzba.pdf',
            'status' => 'transferred', 'transferred_at' => now(), 'processed_at' => now(), 'page_count' => 1,
        ]);
        Http::fake(['*' => Http::sequence()
            ->push(['choices' => [['message' => ['content' => json_encode([
                'answer' => '**Pregled radnih naloga.**', 'suggestions' => [], 'charts' => [],
            ])]]]])
            ->push([], 503)
            ->push(['choices' => [['message' => ['content' => json_encode([
                'answer' => 'Pregled za ovaj mjesec.', 'suggestions' => [], 'charts' => [],
            ])]]]])]);

        $id = (string) Str::uuid();
        $request = ['conversationId' => $id, 'revision' => 0, 'messages' => [
            ['role' => 'user', 'content' => 'Koji su radni nalozi otvoreni?'],
        ]];
        $this->postJson(route('sara-ai.chat'), $request)->assertOk()->assertJsonPath('tokenTotal', 11);
        $this->postJson(route('sara-ai.chat'), $request)->assertConflict()
            ->assertJsonPath('code', 'chat_revision_conflict');
        $streamConflict = $this->postJson(route('sara-ai.chat', ['progress' => 1]), $request)->assertOk()->streamedContent();
        $this->assertSame(['type' => 'error', 'status' => 409, 'code' => 'chat_revision_conflict', 'message' => 'Razgovor je ažuriran.'],
            json_decode($streamConflict, true, 512, JSON_THROW_ON_ERROR));
        $this->postJson(route('sara-ai.chat'), ['revision' => 2] + $request)->assertStatus(502);
        $this->assertSame(1, SaraAiReply::count());
        Http::assertSentCount(2);

        $this->getJson(route('sara-ai.conversation', ['conversationId' => $id]))->assertOk()->assertJsonPath(
            'messages.1.content', '**Pregled radnih naloga.**'
        );
        $this->getJson(route('sara-ai.conversations'))->assertOk()->assertJsonPath('0.id', $id);
        $this->get(route('app-ai-token-history'))->assertOk()->assertSee('Historija potrošnje')
            ->assertSee('id="sara-ai-launcher"', false)->assertSee('SaraAI poruke')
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

        $this->signIn('qla.dev', id: 43);
        $this->getJson(route('sara-ai.conversations'))->assertOk()->assertJsonPath('0.id', $id)
            ->assertJsonPath('0.title', 'Koji su radni nalozi otvoreni?');
        $this->getJson(route('sara-ai.conversation', ['conversationId' => $id]))->assertOk()
            ->assertJsonPath('messages.1.content', '**Pregled radnih naloga.**');
        $this->get(route('app-ai-token-history', ['activity' => 'sara_ai']))->assertOk()
            ->assertSee('Koji su radni nalozi otvoreni?')->assertSee('data-ai-token-count="11"', false);

        $followUp = ['conversationId' => $id, 'revision' => 2, 'messages' => [
            ['role' => 'user', 'content' => 'Prikazi samo ovaj mjesec.'],
        ]];
        $this->postJson(route('sara-ai.chat'), $followUp)->assertOk()->assertJsonPath('tokenTotal', 12);
        $this->assertSame(43, (int) SaraAiReply::query()->where('revision', 2)->firstOrFail()->user_id);
        $this->signIn('trendy-admin');
        $this->postJson(route('sara-ai.chat'), $followUp)->assertConflict()
            ->assertJsonPath('code', 'chat_revision_conflict');
        $this->getJson(route('sara-ai.conversation', ['conversationId' => $id]))->assertOk()
            ->assertJsonPath('messages.3.content', 'Pregled za ovaj mjesec.');
        $this->get(route('app-ai-token-history', ['activity' => 'sara_ai']))->assertOk()
            ->assertSee('Prikazi samo ovaj mjesec.')
            ->assertViewHas('tokenHistorySummary', fn (array $summary) => $summary['charged_tokens'] === 12);
    }

    public function test_sharing_preserves_legacy_threads_that_used_the_same_id(): void
    {
        $migration = require database_path('migrations/mysql/2026_12_10_000001_share_sara_ai_conversations.php');
        $migration->down();

        $id = (string) Str::uuid();
        foreach ([42, 43] as $userId) {
            foreach ([0, 2] as $revision) {
                SaraAiReply::create([
                    'user_id' => $userId, 'conversation_id' => $id, 'revision' => $revision,
                    'question' => "Pitanje $userId / $revision",
                    'reply' => ['answer' => 'Odgovor', 'suggestions' => [], 'charts' => [], 'sources' => []],
                ]);
            }
        }

        $migration->up();
        $this->signIn('trendy-admin');
        $this->getJson(route('sara-ai.conversations'))->assertOk()->assertJsonCount(2);
        $this->getJson(route('sara-ai.conversation', ['conversationId' => $id]))->assertOk()
            ->assertJsonCount(4, 'messages')->assertJsonPath('messages.2.content', 'Pitanje 42 / 2');
        $otherId = SaraAiReply::query()->where('user_id', 43)->value('conversation_id');
        $this->getJson(route('sara-ai.conversation', ['conversationId' => $otherId]))->assertOk()
            ->assertJsonCount(4, 'messages')->assertJsonPath('messages.2.content', 'Pitanje 43 / 2');
    }

    public function test_a_non_admin_with_the_qla_dev_email_cannot_open_sara_ai(): void
    {
        $this->signIn('other', 'colakovic.vedad@qla.dev', role: 'manager');
        $this->get(route('sara-ai.index'))->assertForbidden();
        $this->get(route('sara-ai.frame'))->assertForbidden();
        $this->getJson(route('sara-ai.conversations'))->assertForbidden();
        $this->getJson(route('sara-ai.mj2'))->assertForbidden();
        $this->getJson(route('sara-ai.conversation', ['conversationId' => (string) Str::uuid()]))->assertForbidden();
        $this->postJson(route('sara-ai.chat'), [])->assertForbidden();
        $this->get(route('app-ai-token-history', ['activity' => 'sara_ai']))->assertOk()
            ->assertDontSee('SaraAI poruke')->assertDontSee('sara-ai-launcher');
    }

    private function signIn(string $username, ?string $email = null, string $role = User::ROLE_ADMIN, int $id = 42): void
    {
        $user = new User(['name' => 'Preview', 'username' => $username, 'email' => $email, 'role' => $role]);
        $user->id = $id;
        $user->setRelation('cncProfile', null);
        $this->actingAs($user, 'web');
    }
}
