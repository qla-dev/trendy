<?php

namespace App\Http\Controllers;

use App\Models\SaraAiReply;
use App\Services\SaraAi\BusinessChat;
use App\Services\SaraAi\ConversationHistory;
use App\Services\SaraAi\Mj2Report;
use App\Services\SaraAi\WorkerFinancials;
use App\Support\AiTokenNavbarCounter;
use App\Support\SaraReplyStream;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class SaraAiController extends Controller
{
    public function index(Request $request)
    {
        $this->replies($request);

        return response()->view('content.apps.ai.sara-ai', [
            'pageConfigs' => ['pageHeader' => false, 'mainLayoutType' => 'vertical', 'footerType' => 'hidden'],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function frame(Request $request)
    {
        $this->replies($request);
        $manifest = public_path('sara-ai-build/.vite/manifest.json');
        abort_unless(is_file($manifest), 503, 'SaraAI trenutno nije dostupna.');
        $entry = json_decode(file_get_contents($manifest), true)['src/sara-ai.tsx'] ?? null;
        abort_unless(is_array($entry) && isset($entry['file']), 503, 'SaraAI trenutno nije dostupna.');

        return response()->view('content.apps.ai.sara-ai-frame', ['entry' => $entry])
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Frame-Options', 'SAMEORIGIN');
    }

    public function conversations(Request $request)
    {
        return $this->json(ConversationHistory::summaries($this->replies($request)));
    }

    public function conversation(Request $request, string $conversationId)
    {
        return $this->json(ConversationHistory::detail($this->replies($request), $conversationId));
    }

    public function mj2(Request $request, Mj2Report $report)
    {
        $this->replies($request);
        abort_if($request->input('report') === 'worker_margin' && !WorkerFinancials::allowed(), 403, WorkerFinancials::DENIED);
        $filters = $request->validate([
            'report' => ['required', Rule::in(Mj2Report::REPORTS)],
            'from' => 'required|date_format:Y-m-d',
            'to' => 'required|date_format:Y-m-d|after_or_equal:from',
            'search' => 'nullable|string|max:100',
        ]);
        abort_if(Carbon::parse($filters['from'])->diffInDays(Carbon::parse($filters['to'])->addDay()) > 732, 422,
            'Jedan upit može obuhvatiti najviše dvije godine.');

        try {
            return $this->json($report->build($filters['report'], $filters['from'], $filters['to'], Mj2Report::productFilter($filters['search'] ?? null)));
        } catch (QueryException $exception) {
            report($exception);

            abort(503, 'Podaci iz Pantheona trenutno nisu dostupni.');
        }
    }

    public function chat(Request $request, BusinessChat $chat, AiTokenNavbarCounter $counter)
    {
        $replies = $this->replies($request);
        $data = $request->validate([
            'conversationId' => 'required|uuid',
            'revision' => 'required|integer|min:0|multiple_of:2',
            'messages' => 'required|array|min:1|max:11',
            'messages.*.content' => 'required|string|max:5000',
            'messages.*.role' => 'required|in:user,assistant',
        ]);
        $question = end($data['messages']);
        abort_unless($question['role'] === 'user' && mb_strlen($question['content']) <= 3500, 422, 'Unesite pitanje do 3500 znakova.');
        $id = strtolower($data['conversationId']);
        $user = $request->user();
        $work = function (?callable $onMj2 = null) use ($chat, $counter, $data, $id, $question, $replies, $user) {
            $lock = Cache::store('file')->lock("sara-ai:$id", 180);
            abort_unless($lock->get(), 409, 'SaraAI već obrađuje zahtjev za ovaj razgovor.');

            try {
                $thread = $replies->where('conversation_id', $id);
                $recent = (clone $thread)->orderByDesc('revision')->limit(5)->get();
                abort_if($recent->isEmpty() && SaraAiReply::where('conversation_id', $id)->exists(), 404);
                $revision = $recent->isEmpty() ? 0 : $recent->first()->revision + 2;
                if ($revision !== (int) $data['revision']) {
                    throw new HttpResponseException($this->json(['code' => 'chat_revision_conflict', 'message' => 'Razgovor je ažuriran.'], 409));
                }
                $history = $recent->reverse()->flatMap(fn (SaraAiReply $turn) => $turn->contextMessages())
                    ->map(fn ($message) => ['role' => $message['role'], 'content' => mb_substr(
                        $message['content'].(empty($message['charts']) ? '' : "\n\nPodaci grafikona: ".json_encode($message['charts'], JSON_UNESCAPED_UNICODE)),
                        0,
                        5000
                    )])->values()->all();
                $history[] = ['role' => 'user', 'content' => $question['content']];
                $reply = $chat->answer($history, $onMj2);
                $thread->create([
                    'user_id' => $user->id, 'conversation_id' => $id, 'revision' => $revision,
                    'question' => $question['content'], 'reply' => $reply,
                ]);

                return $reply + ['tokenTotal' => $counter->currentMonthTotal(user: $user)];
            } finally {
                $lock->release();
            }
        };

        return $request->boolean('progress') ? SaraReplyStream::make($work) : $this->json($work());
    }

    private function replies(Request $request): Builder
    {
        $user = $request->user();
        abort_unless($user?->canAccessSaraAi(), 403);
        abort_unless(Schema::connection('mysql')->hasTable('sara_ai_replies'), 503, 'SaraAI trenutno nije dostupna.');

        return SaraAiReply::visibleTo($user);
    }

    private function json(array $data, int $status = 200)
    {
        return response()->json($data, $status)->header('Cache-Control', 'private, no-store');
    }
}
