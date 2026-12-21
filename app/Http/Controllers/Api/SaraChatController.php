<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SaraAiReply;
use App\Services\SaraAi\BusinessChat;
use App\Support\ApiResponse;
use App\Support\SaraReplyStream;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Mobile clients can request the web chat's progress events or a single JSON response.
 */
class SaraChatController extends Controller
{
    public function chat(Request $request, BusinessChat $chat)
    {
        $replies = $this->replies($request);

        $data = $request->validate([
            'conversationId' => 'required|uuid',
            'messages' => 'required|array|min:1|max:11',
            'messages.*.content' => 'required|string|max:5000',
            'messages.*.role' => 'required|in:user,assistant',
        ]);

        $question = end($data['messages']);
        abort_unless($question['role'] === 'user' && mb_strlen($question['content']) <= 3500, 422, 'Unesite pitanje do 3500 znakova.');

        $id = strtolower($data['conversationId']);
        $user = $request->user();

        $thread = (clone $replies)->where('conversation_id', $id);
        $recent = (clone $thread)->orderByDesc('revision')->limit(5)->get();
        $revision = $recent->isEmpty() ? 0 : $recent->first()->revision + 2;

        $history = $recent->reverse()
            ->flatMap(fn (SaraAiReply $turn) => $turn->messages())
            ->map(fn ($message) => [
                'role' => $message['role'],
                'content' => mb_substr(
                    $message['content'].(empty($message['charts']) ? '' : "\n\nPodaci grafikona: ".json_encode($message['charts'], JSON_UNESCAPED_UNICODE)),
                    0,
                    5000
                ),
            ])->values()->all();
        $history[] = ['role' => 'user', 'content' => $question['content']];

        $work = function (?callable $onMj2 = null) use ($chat, $history, $user, $id, $revision, $question) {
            $reply = $chat->answer($history, $onMj2);
            SaraAiReply::create([
                'user_id' => $user->id,
                'conversation_id' => $id,
                'revision' => $revision,
                'question' => $question['content'],
                'reply' => $reply,
            ]);

            return $reply + ['conversationId' => $id, 'revision' => $revision];
        };

        return $request->boolean('progress') ? SaraReplyStream::make($work) : ApiResponse::ok($work());
    }

    public function conversations(Request $request)
    {
        $replies = $this->replies($request);
        $recent = (clone $replies)->select('conversation_id')
            ->selectRaw('MAX(created_at) AS last_reply, MAX(id) AS last_id')->groupBy('conversation_id');
        $firstReplies = (clone $replies)->where('revision', 0)->select('conversation_id', 'question');

        $conversations = $recent->getModel()->getConnection()->query()
            ->fromSub($recent, 'threads')
            ->joinSub($firstReplies, 'first_replies', 'first_replies.conversation_id', '=', 'threads.conversation_id')
            ->orderByDesc('threads.last_reply')->orderByDesc('threads.last_id')
            ->limit(50)
            ->get(['threads.conversation_id', 'threads.last_reply', 'first_replies.question']);

        return ApiResponse::ok($conversations->map(fn ($row) => [
            'id' => $row->conversation_id,
            'title' => Str::limit(Str::squish($row->question), 140),
            'updatedAt' => $row->last_reply,
        ])->all());
    }

    public function conversation(Request $request, string $conversationId)
    {
        $turns = $this->replies($request)->where('conversation_id', strtolower($conversationId))
            ->orderBy('revision')->get();
        abort_if($turns->isEmpty(), 404);

        return ApiResponse::ok([
            'id' => $turns->first()->conversation_id,
            'title' => Str::limit(Str::squish($turns->first()->question), 140),
            'updatedAt' => optional($turns->last()->created_at)->toISOString(),
            'messages' => $turns->flatMap(fn (SaraAiReply $turn) => $turn->messages())->all(),
        ]);
    }

    /** User-scoped reply query, gated the same way the web chat is. */
    private function replies(Request $request): Builder
    {
        $user = $request->user();
        abort_unless($user?->canAccessSaraAi() || ($user?->isAppleReviewer()
            && $request->attributes->get(\App\Http\Middleware\UseTrendyTestDatabase::SESSION_KEY)), 403, 'Nemate pristup Sara AI.');
        abort_unless(Schema::connection('mysql')->hasTable('sara_ai_replies'), 503, 'SaraAI trenutno nije dostupna.');

        return SaraAiReply::query()->where('user_id', $user->id);
    }
}
