<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SaraAiReply;
use App\Services\SaraAi\BusinessChat;
use App\Services\SaraAi\ConversationHistory;
use App\Support\ApiResponse;
use App\Support\SaraReplyStream;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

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

        $work = function (?callable $onMj2 = null) use ($chat, $replies, $user, $id, $question) {
            $lock = Cache::store('file')->lock("sara-ai:$id", 180);
            abort_unless($lock->get(), 409, 'SaraAI već obrađuje zahtjev za ovaj razgovor.');

            try {
                $thread = (clone $replies)->where('conversation_id', $id);
                $recent = (clone $thread)->orderByDesc('revision')->limit(5)->get();
                abort_if($recent->isEmpty() && SaraAiReply::where('conversation_id', $id)->exists(), 404);
                $revision = $recent->isEmpty() ? 0 : $recent->first()->revision + 2;

                $history = $recent->reverse()
                    ->flatMap(fn (SaraAiReply $turn) => $turn->contextMessages())
                    ->map(fn ($message) => [
                        'role' => $message['role'],
                        'content' => mb_substr(
                            $message['content'].(empty($message['charts']) ? '' : "\n\nPodaci grafikona: ".json_encode($message['charts'], JSON_UNESCAPED_UNICODE)),
                            0,
                            5000
                        ),
                    ])->values()->all();
                $history[] = ['role' => 'user', 'content' => $question['content']];
                $reply = $chat->answer($history, $onMj2);
                SaraAiReply::create([
                    'user_id' => $user->id,
                    'conversation_id' => $id,
                    'revision' => $revision,
                    'question' => $question['content'],
                    'reply' => $reply,
                ]);

                return $reply + ['conversationId' => $id, 'revision' => $revision];
            } finally {
                $lock->release();
            }
        };

        return $request->boolean('progress') ? SaraReplyStream::make($work) : ApiResponse::ok($work());
    }

    public function conversations(Request $request)
    {
        return ApiResponse::ok(ConversationHistory::summaries($this->replies($request)));
    }

    public function conversation(Request $request, string $conversationId)
    {
        return ApiResponse::ok(ConversationHistory::detail($this->replies($request), $conversationId));
    }

    private function replies(Request $request): Builder
    {
        $user = $request->user();
        abort_unless($user?->canAccessSaraAi() || ($user?->isAppleReviewer()
            && $request->attributes->get(\App\Http\Middleware\UseTrendyTestDatabase::SESSION_KEY)), 403, 'Nemate pristup Sara AI.');
        abort_unless(Schema::connection('mysql')->hasTable('sara_ai_replies'), 503, 'SaraAI trenutno nije dostupna.');

        return SaraAiReply::visibleTo($user);
    }
}
