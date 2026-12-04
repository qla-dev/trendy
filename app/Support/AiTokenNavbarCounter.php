<?php

namespace App\Support;

use App\Models\OrderAiScan;
use App\Models\SaraAiReply;
use App\Models\User;
use App\Services\OrderAi\Support\OrderAiDocumentMetrics;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class AiTokenNavbarCounter
{
    public function __construct(private OrderAiDocumentMetrics $documentMetrics)
    {
    }

    public function currentMonthTotal(?Carbon $moment = null, ?User $user = null): int
    {
        try {
            $now = $moment ? $moment->copy() : Carbon::now();

            $start = $now->copy()->startOfMonth();
            $end = $now->copy()->endOfMonth();
            $total = $this->totalForPeriod($start, $end);
        } catch (\Throwable $exception) {
            return 0;
        }

        if ($user?->canAccessSaraAi() && Schema::connection('mysql')->hasTable('sara_ai_replies')) {
            $total += SaraAiReply::query()->where('user_id', $user->id)->whereBetween('created_at', [$start, $end])
                ->count() * SaraAiReply::TOKENS_PER_REPLY;
        }

        return $total;
    }

    public function totalForPeriod(Carbon $start, Carbon $end): int
    {
        return (int) $this->historyBaseQuery()
            ->whereRaw($this->historyEventTimestampExpression() . ' >= ?', [$start->toDateTimeString()])
            ->whereRaw($this->historyEventTimestampExpression() . ' <= ?', [$end->toDateTimeString()])
            ->get([
                'status',
                'page_count',
                'transferred_at',
                'pantheon_order_key',
                'pantheon_order_view',
                'pantheon_order_qid',
            ])
            ->sum(fn (OrderAiScan $scan): int => $this->billedTokensFor($scan));
    }

    public function historyBaseQuery(): Builder
    {
        return OrderAiScan::query()
            ->where(function (Builder $query) {
                $query
                    ->where('credits_spent', '>', 0)
                    ->orWhereNotNull('processed_at')
                    ->orWhere('status', 'failed');
            });
    }

    public function historyEventTimestampExpression(): string
    {
        return 'COALESCE(processed_at, completed_at, created_at)';
    }

    public function billedTokensFor(OrderAiScan $scan): int
    {
        return $this->hasTransferResult($scan, (string) ($scan->status ?? ''))
            ? $this->documentMetrics->calculateBilledTokens(max(0, (int) ($scan->page_count ?? 0)))
            : 0;
    }

    public function hasTransferResult(OrderAiScan $scan, string $status = ''): bool
    {
        return $scan->transferred_at !== null
            || trim((string) ($scan->pantheon_order_key ?? '')) !== ''
            || trim((string) ($scan->pantheon_order_view ?? '')) !== ''
            || (int) ($scan->pantheon_order_qid ?? 0) > 0
            || trim($status) === 'transferred';
    }
}
