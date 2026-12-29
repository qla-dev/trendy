<?php

namespace Tests\Unit;

use App\Services\OperatorWork\OperatorWorkException;
use App\Services\OperatorWork\OperatorWorkService;
use App\Services\OperatorWork\WorkIntervalStore;
use Carbon\Carbon;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class OperatorWorkServiceTest extends TestCase
{
    private string $directory;
    private OperatorWorkService $service;
    private array $ana = ['user_id' => 11, 'user_name' => 'Ana'];
    private array $edo = ['user_id' => 12, 'user_name' => 'Edo'];
    private array $admin = ['user_id' => 1, 'user_name' => 'Voditelj'];
    private array $machines;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/operator-work-test-' . Str::random(8);
        $this->service = new OperatorWorkService(new WorkIntervalStore($this->directory));
        Carbon::setTestNow(Carbon::parse('2026-11-24 07:00:00', 'Europe/Sarajevo'));
        $this->service->linkWorker($this->admin, 11, ['id' => 501, 'worker' => 'Ana Anić', 'text' => 'Ana Anić']);
        $this->service->linkWorker($this->admin, 12, ['id' => 502, 'worker' => 'Edo Edić', 'text' => 'Edo Edić']);
        $this->machines = $this->service->saveMachines(['Glodalica 1', 'Glodalica 2']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }
        @rmdir($this->directory);
        parent::tearDown();
    }

    private function op(int $itemQid = 9001, bool $finished = false): array
    {
        return [
            'work_order_key' => '2660000999001', 'work_order_id' => '2660000999001', 'work_order_number' => '26-6000-999001',
            'item_qid' => $itemQid, 'code' => 'OP30', 'name' => 'Glodanje', 'position' => '3', 'finished' => $finished,
        ];
    }

    private function cmd(array $actor, string $action, array $input = [], ?array $operation = null, ?callable $closer = null): array
    {
        return $this->service->command($actor, $operation ?? $this->op(), $action, $input + ['request_id' => (string) Str::uuid()], $closer);
    }

    private function clock(string $time): void
    {
        Carbon::setTestNow(Carbon::parse($time, 'Europe/Sarajevo'));
    }

    private function expectReason(string $reason, callable $callback): OperatorWorkException
    {
        try {
            $callback();
        } catch (OperatorWorkException $exception) {
            $this->assertSame($reason, $exception->reason(), $exception->getMessage());

            return $exception;
        }
        $this->fail("Očekivana greška: $reason");
    }

    public function test_all_five_commands_with_server_time_and_holdup(): void
    {
        $started = $this->cmd($this->ana, 'start', ['machine' => $this->machines[0]['id']]);
        $this->assertSame('running', $started['interval']['status']);
        $this->assertSame('Glodalica 1', $started['interval']['machine']['name']);
        $this->assertSame('2026-11-24T07:00:00+01:00', $started['interval']['started_at']);

        $this->clock('2026-11-24 08:00:00');
        $held = $this->cmd($this->ana, 'hold', ['reason_qid' => 2, 'reason_code' => '01', 'reason_name' => 'Kvar mašine']);
        $this->assertSame('held', $held['interval']['status']);

        $this->clock('2026-11-24 08:20:00');
        $this->assertSame('running', $this->cmd($this->ana, 'resume')['interval']['status']);

        $this->clock('2026-11-24 09:00:00');
        $this->cmd($this->ana, 'hold', ['note' => 'Čekam materijal']);
        $this->clock('2026-11-24 09:10:00');
        $this->cmd($this->ana, 'resume');

        $this->clock('2026-11-24 10:00:00');
        $ended = $this->cmd($this->ana, 'end_close', [], null, fn () => null);
        $interval = $ended['interval'];
        $this->assertSame('ended', $interval['status']);
        $this->assertTrue($interval['closed_operation']);
        $this->assertEquals(180, $interval['gross_minutes']);
        $this->assertEquals(30, $interval['holdup_minutes']);
        $this->assertCount(2, $interval['holdups']);
        $this->assertSame('Ostalo', $interval['holdups'][1]['reason_name']);
        $this->assertSame('Čekam materijal', $interval['holdups'][1]['note']);
    }

    public function test_two_operators_on_two_machines_and_closing_blocked_by_other_open_work(): void
    {
        $this->cmd($this->ana, 'start', ['machine' => $this->machines[0]['id']]);
        $this->cmd($this->edo, 'start', ['machine' => $this->machines[1]['id']]);
        $this->cmd($this->edo, 'hold', ['note' => 'Pauza alata']);

        $closed = 0;
        $closer = function () use (&$closed) { $closed++; };
        $error = $this->expectReason('others_working', fn () => $this->cmd($this->ana, 'end_close', [], null, $closer));
        $this->assertStringContainsString('Edo Edić', $error->getMessage());
        $this->assertSame(0, $closed);

        // Svoj rad Ana uvijek može završiti.
        $this->assertSame('ended', $this->cmd($this->ana, 'end')['interval']['status']);

        // Edo je posljednji: zatvara operaciju, uz potvrdu otvorenog zastoja.
        $this->expectReason('holdup_open', fn () => $this->cmd($this->edo, 'end_close', [], null, $closer));
        $result = $this->cmd($this->edo, 'end_close', ['confirm_holdup' => true], null, $closer);
        $this->assertSame(1, $closed);
        $this->assertNotNull($result['interval']['holdups'][0]['ended_at']);

        $state = $this->service->workOrderState('2660000999001', 11, [$this->op(9001, true)]);
        $this->assertSame('finished', $state['operations'][0]['status']);
        $this->assertSame('ended', $state['operations'][0]['my_status']);
        $this->assertSame(2, $state['operations'][0]['interval_count']);
    }

    public function test_one_open_work_per_operator_across_devices(): void
    {
        $this->cmd($this->ana, 'start');
        // Drugi uređaj, druga operacija: odbijeno na serveru.
        $this->expectReason('open_work_exists', fn () => $this->cmd($this->ana, 'start', [], $this->op(9002)));
        // Zastoj je i dalje otvoren rad.
        $this->cmd($this->ana, 'hold', ['note' => 'x']);
        $this->expectReason('open_work_exists', fn () => $this->cmd($this->ana, 'start', [], $this->op(9002)));
        // Ponovljen Početak za isti posao daje isti rezultat, bez novog intervala.
        $this->cmd($this->ana, 'resume');
        $again = $this->cmd($this->ana, 'start');
        $this->assertSame('Rad je već u toku.', $again['message']);
        $this->assertCount(1, $this->service->intervalsForWorkOrder('2660000999001'));
    }

    public function test_repeated_request_returns_first_result(): void
    {
        $requestId = (string) Str::uuid();
        $first = $this->cmd($this->ana, 'start', ['request_id' => $requestId]);
        $this->clock('2026-11-24 07:05:00');
        $second = $this->cmd($this->ana, 'start', ['request_id' => $requestId]);
        $this->assertFalse($first['replayed']);
        $this->assertTrue($second['replayed']);
        $this->assertSame($first['interval']['id'], $second['interval']['id']);
        $this->assertCount(1, $this->service->intervalsForWorkOrder('2660000999001'));

        $this->expectReason('request_conflict', fn () => $this->cmd($this->ana, 'end', ['request_id' => $requestId]));
    }

    public function test_new_interval_in_next_shift_on_same_operation(): void
    {
        $this->clock('2026-11-24 14:00:00');
        $this->cmd($this->ana, 'start');
        $this->clock('2026-11-24 15:00:00');
        $this->cmd($this->ana, 'end');

        $this->clock('2026-11-25 07:00:00');
        $this->cmd($this->ana, 'start');
        $intervals = $this->service->intervalsForWorkOrder('2660000999001');
        $this->assertCount(2, $intervals);
        $this->assertSame('2026-11-25T07:00:00+01:00', $intervals[1]['started_at']);

        $state = $this->service->workOrderState('2660000999001', 11, [$this->op()]);
        $this->assertSame('in_progress', $state['operations'][0]['status']);
        $this->assertSame('running', $state['operations'][0]['my_status']);
    }

    public function test_work_over_midnight_keeps_full_dates(): void
    {
        $this->clock('2026-11-24 22:30:00');
        $this->cmd($this->ana, 'start');
        $this->clock('2026-11-25 01:00:00');
        $interval = $this->cmd($this->ana, 'end')['interval'];
        $this->assertEquals(150, $interval['gross_minutes']);
        $this->assertSame('2026-11-25T01:00:00+01:00', $interval['ended_at']);
    }

    public function test_supervisor_correction_records_who_when_why(): void
    {
        $this->cmd($this->ana, 'start');
        $this->cmd($this->ana, 'hold', ['note' => 'x']);
        $this->clock('2026-11-24 23:30:00');

        try {
            $this->service->correct($this->admin, $this->service->intervalsForWorkOrder('2660000999001')[0]['id'], '2026-11-24 06:00', 'Zaboravio kraj');
            $this->fail('Kraj prije početka mora biti odbijen.');
        } catch (OperatorWorkException) {
        }

        $id = $this->service->intervalsForWorkOrder('2660000999001')[0]['id'];
        $result = $this->service->correct($this->admin, $id, '2026-11-24 15:00', 'Zaboravio kraj rada');
        $interval = $result['interval'];
        $this->assertSame('ended', $interval['status']);
        $this->assertSame('2026-11-24T15:00:00+01:00', $interval['ended_at']);
        $this->assertSame('2026-11-24T15:00:00+01:00', $interval['holdups'][0]['ended_at']);
        $this->assertTrue($interval['corrected']);
        $audit = $interval['audit'][0];
        $this->assertSame('Voditelj', $audit['user_name']);
        $this->assertSame('Zaboravio kraj rada', $audit['reason']);
        $this->assertSame('2026-11-24T23:30:00+01:00', $audit['at']);
        $this->assertSame('held', $audit['before']['status']);

        // Nakon ispravke operater može početi novi rad.
        $this->assertSame('running', $this->cmd($this->ana, 'start', [], $this->op(9002))['interval']['status']);

        // Obračunat interval (task 02) se više ne može ispraviti.
        $this->assertCount(2, $this->service->rawIntervalsForWorkOrder('2660000999001'));
        $this->service->markSettled([$id], '26-6600-000001', \Illuminate\Support\Carbon::now());
        $this->expectReason('interval_settled', fn () => $this->service->correct($this->admin, $id, '2026-11-24 14:00', 'Kasna ispravka'));
    }

    public function test_failed_pantheon_close_keeps_work_open(): void
    {
        $this->cmd($this->ana, 'start');
        try {
            $this->cmd($this->ana, 'end_close', [], null, function () { throw new RuntimeException('Pantheon nedostupan'); });
            $this->fail('Greška Pantheona mora se proslijediti.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Pantheon nedostupan', $exception->getMessage());
        }
        $this->assertSame('running', $this->service->intervalsForWorkOrder('2660000999001')[0]['status']);
    }

    public function test_supervisor_adds_missed_work_with_reason_and_overlap_guard(): void
    {
        // Ana radi 07:00–08:00 kroz panel.
        $this->cmd($this->ana, 'start');
        $this->clock('2026-11-24 08:00:00');
        $this->cmd($this->ana, 'end');
        $this->clock('2026-11-24 10:00:00');

        $ana = ['id' => 501, 'worker' => 'Ana Anić'];
        $edo = ['id' => 502, 'worker' => 'Edo Edić'];
        $add = fn (array $worker, string $from, string $to, string $reason = 'Zaboravio skenirati', ?string $machine = null)
            => $this->service->addManual($this->admin, $worker, $this->op(9005), $from, $to, $machine, $reason);

        $this->expectReason('invalid', fn () => $add($edo, '2026-11-24 08:00', '2026-11-24 09:00', ''));
        $this->expectReason('invalid', fn () => $add($edo, '2026-11-24 09:00', '2026-11-24 08:00'));
        $this->expectReason('invalid', fn () => $add($edo, '2026-11-24 09:00', '2026-11-24 11:00'));
        // Ana je u to vrijeme već radila na drugoj operaciji.
        $overlap = $this->expectReason('overlap', fn () => $add($ana, '2026-11-24 07:30', '2026-11-24 07:45'));
        $this->assertStringContainsString('Ana Anić', $overlap->getMessage());

        $interval = $add($edo, '2026-11-24 08:00', '2026-11-24 09:30', 'Zaboravio skenirati', $this->machines[0]['id'])['interval'];
        $this->assertSame('ended', $interval['status']);
        $this->assertTrue($interval['manual']);
        $this->assertFalse($interval['corrected']);
        $this->assertSame(9005, $interval['item_qid']);
        $this->assertSame('Glodalica 1', $interval['machine']['name']);
        $this->assertEquals(90, $interval['gross_minutes']);
        $this->assertSame('manual_add', $interval['audit'][0]['action']);
        $this->assertSame('Voditelj', $interval['audit'][0]['user_name']);
        $this->assertSame('Zaboravio skenirati', $interval['audit'][0]['reason']);

        // Ručni unos ne zauzima operaterov otvoren rad: Edo može odmah početi.
        $this->assertSame('running', $this->cmd($this->edo, 'start')['interval']['status']);

        // Nakon obračuna RN-a novi ručni unos se odbija.
        $this->service->markSettled([$interval['id']], '26-6600-000002', Carbon::now());
        $this->expectReason('interval_settled', fn () => $add($ana, '2026-11-24 08:30', '2026-11-24 09:00'));
    }

    public function test_holdup_history_filters_and_sums_by_reason(): void
    {
        // Ana: Kvar mašine 07:10–07:30, pa Ostalo 07:40–07:45 na RN 999001.
        $this->cmd($this->ana, 'start');
        $this->clock('2026-11-24 07:10:00');
        $this->cmd($this->ana, 'hold', ['reason_qid' => 2, 'reason_code' => '01', 'reason_name' => 'Kvar mašine']);
        $this->clock('2026-11-24 07:30:00');
        $this->cmd($this->ana, 'resume');
        $this->clock('2026-11-24 07:40:00');
        $this->cmd($this->ana, 'hold', ['note' => 'Čekam materijal']);
        $this->clock('2026-11-24 07:45:00');
        $this->cmd($this->ana, 'end', ['confirm_holdup' => true]);

        // Edo: Kvar mašine na drugom RN-u, sutradan, još otvoren.
        $this->clock('2026-11-25 08:00:00');
        $other = ['work_order_key' => '2660000999002', 'work_order_id' => '2660000999002', 'work_order_number' => '26-6000-999002'] + $this->op(9100);
        $this->cmd($this->edo, 'start', [], $other);
        $this->cmd($this->edo, 'hold', ['reason_qid' => 2, 'reason_code' => '01', 'reason_name' => 'Kvar mašine'], $other);
        $this->clock('2026-11-25 08:12:00');

        $all = $this->service->holdupHistory();
        $this->assertSame(3, $all['total']);
        $this->assertEquals(20 + 5 + 12, $all['total_minutes']);
        $this->assertSame(['Kvar mašine', 'Ostalo'], $all['reasons']);
        // Najnoviji prvi; otvoren zastoj traje do sada.
        $this->assertTrue($all['rows'][0]['open']);
        $this->assertEquals(12, $all['rows'][0]['minutes']);
        $this->assertSame('Kvar mašine', $all['summary'][0]['reason_name']);
        $this->assertSame(2, $all['summary'][0]['count']);
        $this->assertEquals(32, $all['summary'][0]['minutes']);
        $this->assertSame('Čekam materijal', $all['rows'][1]['note']);

        $this->assertSame(1, $this->service->holdupHistory(['work_order' => '999002'])['total']);
        $this->assertSame(2, $this->service->holdupHistory(['work_order' => '26-6000-999001'])['total']);
        $this->assertSame(1, $this->service->holdupHistory(['reason' => 'Ostalo'])['total']);
        $this->assertSame(2, $this->service->holdupHistory(['from' => '2026-11-24', 'to' => '2026-11-24'])['total']);
        $this->assertSame(1, $this->service->holdupHistory(['from' => '2026-11-25'])['total']);
    }

    public function test_offered_reason_without_pantheon_code_keeps_its_name(): void
    {
        $this->cmd($this->ana, 'start');
        $held = $this->cmd($this->ana, 'hold', ['note' => 'Nema materijala']);
        $this->assertSame('Nema materijala', $held['interval']['holdups'][0]['reason_name']);
        $this->assertNull($held['interval']['holdups'][0]['note']);
        $this->assertNull($held['interval']['holdups'][0]['reason_qid']);

        $history = $this->service->holdupHistory(['reason' => 'Nema materijala']);
        $this->assertSame(1, $history['total']);
        $this->assertSame(['Nema materijala'], $history['reasons']);
    }

    public function test_guards(): void
    {
        $stranger = ['user_id' => 99, 'user_name' => 'Bez veze'];
        $this->expectReason('worker_missing', fn () => $this->cmd($stranger, 'start'));
        $this->expectReason('operation_closed', fn () => $this->cmd($this->ana, 'start', [], $this->op(9001, true)));
        $this->expectReason('no_open_work', fn () => $this->cmd($this->ana, 'end'));

        $this->cmd($this->ana, 'start');
        $this->expectReason('invalid', fn () => $this->cmd($this->ana, 'hold'));
        $this->expectReason('operation_mismatch', fn () => $this->cmd($this->ana, 'end_close', [], $this->op(9002)));

        $this->expectException(OperatorWorkException::class);
        $this->service->linkWorker($this->admin, 13, ['id' => 501, 'worker' => 'Ana Anić']);
    }

    private function repairOp(string $repairId = 'aaaaaaaa-0000-4000-8000-000000000001'): array
    {
        // Dorada se radi na već zatvorenoj operaciji OP30.
        return $this->op(9001, true) + ['repair' => ['id' => $repairId, 'finding_id' => 'f-1']];
    }

    public function test_repair_runs_on_a_finished_operation_and_returns_pieces_to_control(): void
    {
        $this->expectReason('operation_closed', fn () => $this->cmd($this->ana, 'start', [], $this->op(9001, true)));

        $started = $this->cmd($this->ana, 'start', [], $this->repairOp());
        $this->assertSame('Dorada je započeta.', $started['message']);
        $this->cmd($this->edo, 'start', [], $this->repairOp());

        $returned = [];
        $closer = function (array $interval) use (&$returned) { $returned[] = $interval['repair_id']; };

        // Edo još radi na istoj doradi.
        $this->expectReason('others_working', fn () => $this->cmd($this->ana, 'end_close', [], $this->repairOp(), $closer));
        // Druga dorada iste operacije nije ova.
        $this->expectReason('operation_mismatch', fn () => $this->cmd($this->edo, 'end_close', [], $this->repairOp('aaaaaaaa-0000-4000-8000-000000000002'), $closer));

        $this->clock('2026-11-24 07:12:00');
        $this->cmd($this->ana, 'end', [], $this->repairOp());
        $state = $this->service->workOrderState('2660000999001', 12, [$this->op(9001, true)], [[
            'id' => 'aaaaaaaa-0000-4000-8000-000000000001', 'finding_id' => 'f-1', 'item_qid' => 9001, 'position' => '3',
            'operation_code' => 'OP30', 'operation_name' => 'Glodanje', 'quantity' => '3.000000', 'reason' => 'Ogrebotina',
        ]]);
        $this->assertSame('finished', $state['operations'][0]['status']);
        $this->assertSame(0, $state['operations'][0]['interval_count']);
        $this->assertSame('in_progress', $state['repairs'][0]['status']);
        $this->assertSame('running', $state['repairs'][0]['my_status']);
        $this->assertSame(2, $state['repairs'][0]['interval_count']);
        $this->assertCount(1, $state['repairs'][0]['open']);

        $done = $this->cmd($this->edo, 'end_close', [], $this->repairOp(), $closer);
        $this->assertSame('Dorada je završena i komadi su vraćeni na kontrolu.', $done['message']);
        $this->assertSame(['aaaaaaaa-0000-4000-8000-000000000001'], $returned);

        // Zatvaranje dorade ne bilježi zatvaranje Pantheon operacije.
        $operations = (new WorkIntervalStore($this->directory))->read()['operations'] ?? [];
        $this->assertArrayNotHasKey('2660000999001|9001', $operations);
    }

    public function test_open_repair_does_not_block_closing_the_regular_operation(): void
    {
        $this->cmd($this->edo, 'start', [], $this->op(9002) + ['repair' => ['id' => 'aaaaaaaa-0000-4000-8000-000000000003', 'finding_id' => 'f-2']]);
        $this->cmd($this->ana, 'start', [], $this->op(9002));
        $closed = $this->cmd($this->ana, 'end_close', [], $this->op(9002), fn () => null);
        $this->assertSame('Rad je završen i operacija je zatvorena.', $closed['message']);
    }
}
