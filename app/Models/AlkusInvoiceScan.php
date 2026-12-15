<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class AlkusInvoiceScan extends Model
{
    public const CHAT_USAGE_MIME = 'application/vnd.orderflow.laraai-reply';

    protected $connection = 'mysql';

    protected $fillable = [
        'user_id', 'request_id', 'status', 'source_name', 'source_path', 'source_mime',
        'page_count', 'estimated_tokens', 'billed_tokens', 'token_price_cents',
        'requested_optimization', 'optimization', 'draft', 'note', 'error',
        'calculation_source_id',
    ];

    protected $casts = [
        'draft' => 'array', 'page_count' => 'integer', 'estimated_tokens' => 'integer',
        'billed_tokens' => 'integer', 'token_price_cents' => 'integer',
    ];

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->when(!$user->canManageAlkusUsers(), fn (Builder $scans) => $scans->where('user_id', $user->id));
    }

    public function state(): string
    {
        return $this->status === 'processing' && $this->created_at->lt(now()->subMinutes(10)) ? 'failed' : $this->status;
    }

    public function summary(): array
    {
        $status = $this->state();

        return [
            'id' => $this->id,
            'calculationSourceId' => $this->calculation_source_id === null ? null : (int) $this->calculation_source_id,
            'isChatReply' => $this->source_mime === self::CHAT_USAGE_MIME,
            'sourceName' => $this->source_name,
            'sourceMime' => $this->source_mime,
            'hasSource' => $this->source_path !== null,
            'createdAt' => $this->created_at->toIso8601String(),
            'historyAt' => $this->historyAt()->toIso8601String(),
            'status' => $status,
            'pageCount' => $this->page_count,
            'estimatedTokens' => $this->estimated_tokens,
            'billedTokens' => $this->billed_tokens,
            'tokenPriceCents' => $this->token_price_cents,
            'costCents' => $this->billed_tokens * $this->token_price_cents,
            'note' => $this->note,
            'error' => $status === 'failed' ? ($this->error ?? 'Obrada je prekinuta. Pokušajte ponovo.') : null,
        ];
    }

    public function historyAt(): Carbon
    {
        return $this->status === 'completed' ? $this->updated_at : $this->created_at;
    }
}
