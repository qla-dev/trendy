<?php

namespace App\Services\SaraAi;

use App\Models\SaraAiReply;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

final class ConversationHistory
{
    public static function summaries(Builder $replies): array
    {
        $recent = (clone $replies)->select('conversation_id')
            ->selectRaw('MAX(created_at) AS last_reply, MAX(id) AS last_id')->groupBy('conversation_id');
        $firstReplies = $replies->where('revision', 0)->select('conversation_id', 'question');
        $conversations = $recent->getModel()->getConnection()->query()
            ->fromSub($recent, 'threads')
            ->joinSub($firstReplies, 'first_replies', 'first_replies.conversation_id', '=', 'threads.conversation_id')
            ->orderByDesc('threads.last_reply')->orderByDesc('threads.last_id')
            ->get(['threads.conversation_id', 'threads.last_reply', 'first_replies.question']);

        return $conversations->map(fn ($row) => [
            'id' => $row->conversation_id,
            'title' => Str::limit(Str::squish($row->question), 140),
            'updatedAt' => $row->last_reply,
        ])->all();
    }

    public static function detail(Builder $replies, string $conversationId): array
    {
        $turns = $replies->where('conversation_id', strtolower($conversationId))
            ->orderBy('revision')->get();
        abort_if($turns->isEmpty(), 404);

        return [
            'id' => $turns->first()->conversation_id,
            'title' => Str::limit(Str::squish($turns->first()->question), 140),
            'updatedAt' => $turns->last()->created_at->toISOString(),
            'messages' => $turns->flatMap(fn (SaraAiReply $turn) => $turn->messages())->all(),
        ];
    }
}
