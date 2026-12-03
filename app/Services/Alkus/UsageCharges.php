<?php

namespace App\Services\Alkus;

use App\Models\AlkusInvoiceScan;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class UsageCharges
{
    public const DATE = "CASE WHEN status = 'completed' THEN updated_at ELSE created_at END";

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
