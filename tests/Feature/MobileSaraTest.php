<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SaraAi\BusinessChat;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MobileSaraTest extends TestCase
{
    public function test_report_progress_and_charts_survive_saving_and_reopening_the_thread(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('Requires pdo_sqlite.');
        }
        config(['database.connections.mysql' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::purge('mysql');
        (require database_path('migrations/mysql/2026_12_04_000001_create_sara_ai_replies_table.php'))->up();
        $user = new User(['role' => User::ROLE_ADMIN]);
        $user->id = 12;
        $this->actingAs($user, 'sanctum');

        $chart = [
            'type' => 'bar', 'title' => 'Proizvodnja', 'unit' => 'kom', 'labels' => ['A', 'B'],
            'series' => [['name' => 'Nalozi', 'values' => [2, 3]]],
        ];
        $reply = ['answer' => 'Rezultat', 'charts' => [$chart], 'sources' => [], 'suggestions' => []];
        $this->mock(BusinessChat::class)->shouldReceive('answer')->twice()
            ->andReturnUsing(function ($history, $progress) use ($reply) {
                if ($progress) {
                    $progress();
                } else {
                    $this->assertStringContainsString('Podaci grafikona', $history[1]['content']);
                }
                return $reply;
            });
        $id = (string) Str::uuid();
        $payload = ['conversationId' => $id, 'messages' => [['role' => 'user', 'content' => 'Prikaži grafikon.']]];
        $response = $this->postJson('/api/sara/chat?progress=1', $payload)->assertOk();
        $events = array_map(fn ($line) => json_decode($line, true), explode("\n", trim($response->streamedContent())));
        $this->assertSame(['type' => 'progress', 'phase' => 'mj2'], $events[0]);
        $this->assertSame($chart, $events[1]['reply']['charts'][0]);
        $this->getJson('/api/sara/conversations/'.$id)->assertOk()->assertJsonPath('data.messages.1.charts.0.title', 'Proizvodnja');
        $this->postJson('/api/sara/chat', $payload)->assertOk()->assertJsonPath('data.revision', 2);

        $file = storage_path('app/sara-reports.jsonl');
        $before = is_file($file) ? file_get_contents($file) : null;
        try {
            $report = ['conversationId' => $id, 'answer' => 'Sporan odgovor č', 'reason' => 'incorrect'];
            $this->postJson('/api/sara/reports', $report)->assertOk()->assertJsonPath('data.reported', true);
            $lines = file($file, FILE_IGNORE_NEW_LINES);
            $this->assertSame('Sporan odgovor č', json_decode(end($lines), true)['answer']);
            $this->postJson('/api/sara/reports', ['reason' => 'x'] + $report)->assertUnprocessable();
            $this->postJson('/api/sara/reports', ['conversationId' => (string) Str::uuid()] + $report)->assertNotFound();
        } finally {
            $before === null ? @unlink($file) : file_put_contents($file, $before);
        }
    }
}
