<?php

namespace Tests\Unit;

use App\Services\OperatorWork\WorkIntervalClosingSource;
use App\Services\OperatorWork\WorkIntervalTiming;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class WorkIntervalClosingTest extends TestCase
{
    private const TZ = 'Europe/Sarajevo';

    private WorkIntervalTiming $timing;

    private WorkIntervalClosingSource $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->timing = new WorkIntervalTiming(self::TZ);
        $this->source = new WorkIntervalClosingSource($this->timing);
    }

    public function test_acceptance_example_two_operators_give_55_net_minutes(): void
    {
        // A: 40 bruto − 10 zastoj − 5 pauza (12:00–12:15) = 25. B: 30.
        $a = $this->interval('a', 10, 'Radnik A', '2026-11-24 12:10', '2026-11-24 12:50', [['2026-11-24 12:30', '2026-11-24 12:40']]);
        $b = $this->interval('b', 10, 'Radnik B', '2026-11-24 08:00', '2026-11-24 08:30');

        $timingA = $this->timing->measure($a);
        $this->assertEqualsWithDelta(40, $timingA['gross_minutes'], 0.001);
        $this->assertEqualsWithDelta(10, $timingA['holdup_minutes'], 0.001);
        $this->assertEqualsWithDelta(5, $timingA['break_minutes'], 0.001);
        $this->assertEqualsWithDelta(25, $timingA['net_minutes'], 0.001);

        $summary = $this->source->summarize([$a, $b], [$this->operation(10, 'OP10')]);
        $this->assertTrue($summary['measured']);
        $this->assertSame([], $summary['blocking']);
        $this->assertCount(2, $summary['operations'][0]['entries']);
        $this->assertEqualsWithDelta(55, $summary['net_minutes'], 0.001);
        // Poredano po početku rada.
        $this->assertSame('Radnik B', $summary['operations'][0]['entries'][0]['worker']);
    }

    public function test_holdup_overlapping_a_break_is_deducted_once(): void
    {
        // Zastoj 12:05–12:20 preklapa pauzu 12:00–12:15. Unija je 12:00–12:20.
        $timing = $this->timing->measure($this->interval('x', 10, 'A', '2026-11-24 11:50', '2026-11-24 12:30', [['2026-11-24 12:05', '2026-11-24 12:20']]));

        $this->assertEqualsWithDelta(15, $timing['holdup_minutes'], 0.001);
        $this->assertEqualsWithDelta(15, $timing['break_minutes'], 0.001);
        $this->assertEqualsWithDelta(20, $timing['deducted_minutes'], 0.001);
        $this->assertEqualsWithDelta(20, $timing['net_minutes'], 0.001);
    }

    public function test_work_over_midnight_uses_full_dates_and_breaks_of_both_days(): void
    {
        // 22:30–00:30: pauza 22:45–23:00 prvog dana, drugi dan nema pauze prije 00:30.
        $timing = $this->timing->measure($this->interval('n', 10, 'A', '2026-11-24 22:30', '2026-11-25 00:30'));
        $this->assertEqualsWithDelta(120, $timing['gross_minutes'], 0.001);
        $this->assertEqualsWithDelta(15, $timing['break_minutes'], 0.001);
        $this->assertEqualsWithDelta(105, $timing['net_minutes'], 0.001);
        $this->assertSame('2026-11-25 00:30', $timing['ended_at']->format('Y-m-d H:i'));

        // Noćna smjena do 10:20 drugog dana dotiče i pauzu 10:00–10:30.
        $long = $this->timing->measure($this->interval('m', 10, 'A', '2026-11-24 22:00', '2026-11-25 10:20'));
        $this->assertEqualsWithDelta(15 + 20, $long['break_minutes'], 0.001);
    }

    public function test_open_holdup_on_ended_interval_runs_to_the_end_of_work(): void
    {
        $interval = $this->interval('h', 10, 'A', '2026-11-24 08:00', '2026-11-24 09:00');
        $interval['holdups'][] = ['started_at' => $this->iso('2026-11-24 08:40'), 'ended_at' => null];

        $this->assertEqualsWithDelta(40, $this->timing->measure($interval)['net_minutes'], 0.001);
    }

    public function test_each_holdup_keeps_its_reason_and_minutes_inside_the_interval(): void
    {
        $interval = $this->interval('d', 10, 'A', '2026-11-24 08:00', '2026-11-24 09:00', [
            ['2026-11-24 08:10', '2026-11-24 08:20'],
            // Zastoj ispravljen tako da počinje prije rada: računa se samo dio unutar intervala.
            ['2026-11-24 07:50', '2026-11-24 08:05'],
        ]);
        $interval['holdups'][0]['reason_qid'] = 2;
        $interval['holdups'][0]['reason_name'] = 'Kvar mašine';

        $details = $this->timing->measure($interval)['holdups'];
        $this->assertSame(2, $details[0]['reason_qid']);
        $this->assertSame('Kvar mašine', $details[0]['reason_name']);
        $this->assertEqualsWithDelta(10, $details[0]['minutes'], 0.001);
        $this->assertNull($details[1]['reason_qid']);
        $this->assertEqualsWithDelta(5, $details[1]['minutes'], 0.001);
    }

    public function test_open_interval_cannot_be_measured(): void
    {
        $interval = $this->interval('o', 10, 'A', '2026-11-24 08:00', null);
        $this->expectException(RuntimeException::class);
        $this->timing->measure($interval);
    }

    public function test_completeness_blocks_open_work_and_missing_required_operations(): void
    {
        $operations = [
            $this->operation(10, 'OP10'),
            $this->operation(20, 'OP20'),
            $this->operation(30, 'OP30', optional: true),
            $this->operation(50, 'OP50', checkpoint: true),
        ];
        $intervals = [
            $this->interval('a', 10, 'Radnik A', '2026-11-24 08:00', null),
        ];

        $summary = $this->source->summarize($intervals, $operations);
        $this->assertTrue($summary['measured']);
        $this->assertSame([
            'OP10 (poz. 10): rad je još otvoren (Radnik A).',
            'OP20 (poz. 20): nema evidentiranog rada.',
        ], $summary['blocking']);
    }

    public function test_optional_checkpoint_and_repair_rules(): void
    {
        $operations = [
            $this->operation(10, 'OP10'),
            $this->operation(30, 'OP30', optional: true),
            $this->operation(50, 'OP50', checkpoint: true),
        ];
        $repair = $this->interval('r', 10, 'A', '2026-11-24 09:00', '2026-11-24 09:30');
        $repair['kind'] = 'repair';
        $intervals = [
            $this->interval('a', 10, 'A', '2026-11-24 08:00', '2026-11-24 08:30'),
            // Otvoren rad na kontrolnoj tački ne blokira 6600.
            $this->interval('k', 50, 'K', '2026-11-24 08:00', null),
            $repair,
            // Stavka koja više nije na RN-u.
            $this->interval('g', 99, 'G', '2026-11-24 08:00', '2026-11-24 08:10'),
        ];

        $summary = $this->source->summarize($intervals, $operations);
        $this->assertSame([], $summary['blocking']);
        $this->assertCount(1, $summary['operations']);
        $this->assertSame('OP10', $summary['operations'][0]['code']);
        // Task 05 (odluka 8. 12.): dorada ulazi u 6600 na istoj operaciji, ali odvojeno.
        $this->assertCount(2, $summary['operations'][0]['entries']);
        $this->assertSame(['regular', 'repair'], array_column($summary['operations'][0]['entries'], 'kind'));
        $this->assertEqualsWithDelta(60, $summary['net_minutes'], 0.001);
        $this->assertEqualsWithDelta(30, $summary['operations'][0]['repair_net_minutes'], 0.001);
        $this->assertCount(1, $summary['notices']);
    }

    public function test_repair_acceptance_example_40_regular_and_12_repair(): void
    {
        $repair = $this->interval('r', 10, 'B', '2026-11-24 09:00', '2026-11-24 09:12');
        $repair['kind'] = 'repair';
        $repair['repair_id'] = 'rep-1';
        $summary = $this->source->summarize([
            $this->interval('a', 10, 'A', '2026-11-24 08:00', '2026-11-24 08:40'),
            $repair,
        ], [$this->operation(10, 'OP10')]);

        $operation = $summary['operations'][0];
        $this->assertEqualsWithDelta(52, $operation['net_minutes'], 0.001);
        $this->assertEqualsWithDelta(12, $operation['repair_net_minutes'], 0.001);
        $this->assertSame('rep-1', $operation['entries'][1]['repair_id']);
    }

    public function test_repair_alone_does_not_make_the_work_order_measured_and_open_repair_blocks(): void
    {
        $repair = $this->interval('r', 10, 'B', '2026-11-24 09:00', '2026-11-24 09:12');
        $repair['kind'] = 'repair';
        $summary = $this->source->summarize([$repair], [$this->operation(10, 'OP10')]);
        $this->assertFalse($summary['measured']);
        $this->assertStringContainsString('Dorada', $summary['notices'][0]);

        // Regularni rad postoji, a dorada je još otvorena: RN se ne zaključuje.
        $open = $this->interval('o', 10, 'B', '2026-11-24 09:00', null);
        $open['kind'] = 'repair';
        $summary = $this->source->summarize([
            $this->interval('a', 10, 'A', '2026-11-24 08:00', '2026-11-24 08:40'),
            $open,
        ], [$this->operation(10, 'OP10')]);
        $this->assertTrue($summary['measured']);
        $this->assertStringContainsString('(dorada)', $summary['blocking'][0]);

        // Operacija samo s doradom, bez redovnog rada, i dalje nema evidentiran rad.
        $done = $this->interval('d', 20, 'B', '2026-11-24 09:00', '2026-11-24 09:10');
        $done['kind'] = 'repair';
        $summary = $this->source->summarize([
            $this->interval('a', 10, 'A', '2026-11-24 08:00', '2026-11-24 08:40'),
            $done,
        ], [$this->operation(10, 'OP10'), $this->operation(20, 'OP20')]);
        $this->assertSame(['OP20 (poz. 20): nema evidentiranog rada.'], $summary['blocking']);
    }

    public function test_work_order_without_intervals_stays_on_the_manual_flow(): void
    {
        $summary = $this->source->summarize([], [$this->operation(10, 'OP10')]);
        $this->assertFalse($summary['measured']);
        $this->assertSame([], $summary['blocking']);

        // Samo kontrolna tačka nije mjeren RN.
        $summary = $this->source->summarize(
            [$this->interval('k', 50, 'K', '2026-11-24 08:00', '2026-11-24 08:10')],
            [$this->operation(10, 'OP10'), $this->operation(50, 'OP50', checkpoint: true)]
        );
        $this->assertFalse($summary['measured']);
    }

    private function operation(int $qid, string $code, bool $optional = false, bool $checkpoint = false): array
    {
        return ['item_qid' => $qid, 'position' => $qid, 'code' => $code, 'name' => $code, 'optional' => $optional, 'checkpoint' => $checkpoint];
    }

    private function interval(string $id, int $itemQid, string $worker, string $start, ?string $end, array $holdups = []): array
    {
        return [
            'id' => $id,
            'work_order_key' => '2660000005128',
            'item_qid' => $itemQid,
            'operation_code' => 'OP' . $itemQid,
            'kind' => 'regular',
            'user_id' => 1,
            'worker_qid' => 7,
            'worker' => $worker,
            'machine' => ['id' => 'm1', 'name' => 'Laser 1'],
            'started_at' => $this->iso($start),
            'ended_at' => $end === null ? null : $this->iso($end),
            'holdups' => array_map(fn (array $h) => [
                'reason_name' => 'Ostalo', 'note' => '', 'started_at' => $this->iso($h[0]), 'ended_at' => $this->iso($h[1]),
            ], $holdups),
            'audit' => [],
        ];
    }

    private function iso(string $local): string
    {
        return (new \DateTimeImmutable($local, new \DateTimeZone(self::TZ)))->format(DATE_ATOM);
    }
}
