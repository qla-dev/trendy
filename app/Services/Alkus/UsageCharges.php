<?php

namespace App\Services\Alkus;

use App\Models\AlkusInvoiceScan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class UsageCharges
{
    public const DATE = "CASE WHEN status = 'completed' THEN updated_at ELSE created_at END";

    public function profile(User $user, CarbonImmutable $today): array
    {
        $date = 'DATE('.self::DATE.')';
        $days = AlkusInvoiceScan::query()->where('user_id', $user->id)->where('billed_tokens', '>', 0)
            ->whereRaw('('.self::DATE.') < ?', [$today->addDay()->toDateTimeString()])
            ->selectRaw("$date AS day, SUM(billed_tokens) AS tokens")
            ->selectRaw("MAX(CASE WHEN status = 'completed' AND calculation_source_id IS NULL AND source_mime <> ?
                THEN UNIX_TIMESTAMP(updated_at) - UNIX_TIMESTAMP(created_at) END) AS longest_seconds", [AlkusInvoiceScan::CHAT_USAGE_MIME])
            ->groupBy('day')->orderBy('day')->toBase()->get();

        $activity = [];
        $previous = null;
        $streak = 0;
        $longestStreak = 0;
        $yearStart = $today->startOfYear()->toDateString();
        foreach ($days as $row) {
            $day = CarbonImmutable::parse($row->day, $today->getTimezone());
            $streak = $previous?->isSameDay($day->subDay()) ? $streak + 1 : 1;
            $longestStreak = max($longestStreak, $streak);
            $previous = $day;
            if ($row->day >= $yearStart) {
                $activity[$row->day] = (int) $row->tokens;
            }
        }

        $longestSeconds = $days->max('longest_seconds');

        return [
            'today' => $today->toDateString(),
            'lifetimeTokens' => (int) $days->sum('tokens'),
            'peakDailyTokens' => (int) $days->max('tokens'),
            'longestScanSeconds' => $longestSeconds === null ? null : max(0, (int) $longestSeconds),
            'longestStreak' => $longestStreak,
            'currentStreak' => $previous && $previous->gte($today->subDay()) ? $streak : 0,
            'activity' => (object) $activity,
        ];
    }

    public function grouped(User $user, Carbon $before, ?Carbon $from = null): Collection
    {
        $date = '('.self::DATE.')';
        $category = "CASE WHEN source_mime = ? THEN 'chat' WHEN calculation_source_id IS NOT NULL THEN 'calculation' ELSE 'scan' END";
        $query = AlkusInvoiceScan::query()->where('billed_tokens', '>', 0)
            ->when(!$user->canManageAlkusUsers(), fn ($query) => $query->where('user_id', $user->id))
            ->whereRaw("$date < ?", [$before->toDateTimeString()])
            ->toBase()
            ->selectRaw("SUBSTR($date, 1, 7) AS month, $category AS category", [AlkusInvoiceScan::CHAT_USAGE_MIME])
            ->selectRaw('SUM(billed_tokens) AS tokens, SUM(billed_tokens * token_price_cents) AS cost_cents')
            ->groupBy('month', 'category')->orderByDesc('month')->orderBy('category');

        if ($from !== null) {
            $query->whereRaw("$date >= ?", [$from->toDateTimeString()])
                ->addSelect('token_price_cents')->groupBy('token_price_cents')->orderBy('token_price_cents');
        }

        return $query->get();
    }
}
