<?php

namespace App\Services\OperatorWork;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use RuntimeException;

/**
 * Obračun jednog radnog intervala za zaključivanje RN-a (FAZA 3, task 02).
 *
 * Interval ima pune datume, pa radi i preko ponoći. Smjenske pauze važe za
 * svaki kalendarski dan koji interval dotiče. Od bruto vremena se odbija
 * unija (zastoji ∪ pauze) unutar intervala, pa se vrijeme u kojem se zastoj
 * i pauza preklapaju odbija samo jednom.
 */
class WorkIntervalTiming
{
    /**
     * Smjenske pauze kao [početak, kraj) u minutama od ponoći, iste kao u
     * ručnom unosu u modalu Zaključi RN.
     */
    public const SHIFT_BREAKS = [[600, 630], [720, 735], [885, 915], [1080, 1110], [1200, 1215], [1365, 1380]];

    public function __construct(private ?string $timezone = null) {}

    /**
     * @return array{started_at: CarbonImmutable, ended_at: CarbonImmutable, gross_minutes: float, holdup_minutes: float, break_minutes: float, deducted_minutes: float, net_minutes: float}
     */
    public function measure(array $interval): array
    {
        if (($interval['ended_at'] ?? null) === null) {
            throw new RuntimeException('Rad je još otvoren i ne može se obračunati.');
        }

        $timezone = $this->timezone ?? (string) config('app.timezone', 'UTC');
        $start = CarbonImmutable::parse($interval['started_at'])->setTimezone($timezone);
        $end = CarbonImmutable::parse($interval['ended_at'])->setTimezone($timezone);
        $from = $start->getTimestamp();
        $to = max($from, $end->getTimestamp());

        $holdups = [];
        $holdupDetails = [];
        foreach ($interval['holdups'] ?? [] as $holdup) {
            // Zastoj bez kraja na završenom intervalu traje do kraja rada.
            $holdupEnd = ($holdup['ended_at'] ?? null) !== null
                ? CarbonImmutable::parse($holdup['ended_at'])->getTimestamp()
                : $to;
            $holdupStart = CarbonImmutable::parse($holdup['started_at'])->getTimestamp();
            $holdups[] = [$holdupStart, $holdupEnd];
            // Pojedinačni zastoj unutar intervala, za šifrirane detalje u Pantheonu (task 03).
            $holdupDetails[] = [
                'reason_qid' => ($holdup['reason_qid'] ?? null) !== null ? (int) $holdup['reason_qid'] : null,
                'reason_name' => (string) ($holdup['reason_name'] ?? 'Ostalo'),
                'note' => (string) ($holdup['note'] ?? ''),
                'minutes' => max(0, min($holdupEnd, $to) - max($holdupStart, $from)) / 60,
            ];
        }
        $breaks = $this->breakSegments($start, $end);

        $holdupSeconds = $this->unionSeconds($holdups, $from, $to);
        $breakSeconds = $this->unionSeconds($breaks, $from, $to);
        $deductedSeconds = $this->unionSeconds(array_merge($holdups, $breaks), $from, $to);
        $grossSeconds = $to - $from;

        return [
            'started_at' => $start,
            'ended_at' => $end,
            'gross_minutes' => $grossSeconds / 60,
            'holdup_minutes' => $holdupSeconds / 60,
            'break_minutes' => $breakSeconds / 60,
            'deducted_minutes' => $deductedSeconds / 60,
            'net_minutes' => ($grossSeconds - $deductedSeconds) / 60,
            'holdups' => $holdupDetails,
        ];
    }

    /** Pauze svakog kalendarskog dana koji interval dotiče, kao Unix sekunde. */
    private function breakSegments(CarbonInterface $start, CarbonInterface $end): array
    {
        $segments = [];
        $day = $start->startOfDay();
        $lastDay = $end->startOfDay();

        while ($day <= $lastDay) {
            foreach (self::SHIFT_BREAKS as [$from, $to]) {
                $segments[] = [$day->addMinutes($from)->getTimestamp(), $day->addMinutes($to)->getTimestamp()];
            }
            $day = $day->addDay();
        }

        return $segments;
    }

    /** Dužina unije segmenata, odsječenih na [from, to]. */
    private function unionSeconds(array $segments, int $from, int $to): int
    {
        $clipped = [];
        foreach ($segments as [$start, $end]) {
            $start = max($start, $from);
            $end = min($end, $to);
            if ($end > $start) {
                $clipped[] = [$start, $end];
            }
        }
        usort($clipped, fn (array $a, array $b) => $a[0] <=> $b[0]);

        $total = 0;
        $current = null;
        foreach ($clipped as $segment) {
            if ($current === null || $segment[0] > $current[1]) {
                if ($current !== null) {
                    $total += $current[1] - $current[0];
                }
                $current = $segment;
            } else {
                $current[1] = max($current[1], $segment[1]);
            }
        }
        if ($current !== null) {
            $total += $current[1] - $current[0];
        }

        return $total;
    }
}
