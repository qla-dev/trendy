<?php

namespace App\Http\Controllers;

use App\Models\SaraAiReply;
use App\Services\SaraAi\BusinessChat;
use App\Services\SaraAi\Mj2Report;
use App\Support\AiTokenNavbarCounter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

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
        $replies = $this->replies($request);
        $recent = (clone $replies)->select('conversation_id')
            ->selectRaw('MAX(created_at) AS last_reply, MAX(id) AS last_id')->groupBy('conversation_id');
        $firstReplies = $replies->where('revision', 0)->select('conversation_id', 'question');
        $conversations = $recent->getModel()->getConnection()->query()
            ->fromSub($recent, 'threads')
            ->joinSub($firstReplies, 'first_replies', 'first_replies.conversation_id', '=', 'threads.conversation_id')
            ->orderByDesc('threads.last_reply')->orderByDesc('threads.last_id')
            ->get(['threads.conversation_id', 'threads.last_reply', 'first_replies.question']);

        return $this->json($conversations->map(fn ($row) => [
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

        return $this->json([
            'id' => $turns->first()->conversation_id,
            'title' => Str::limit(Str::squish($turns->first()->question), 140),
            'updatedAt' => $turns->last()->created_at->toISOString(),
            'messages' => $turns->flatMap(fn (SaraAiReply $turn) => $turn->messages())->all(),
        ]);
    }

    public function mj2(Request $request, Mj2Report $report)
    {
        $this->replies($request);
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
                $revision = $recent->isEmpty() ? 0 : $recent->first()->revision + 2;
                if ($revision !== (int) $data['revision']) {
                    throw new HttpResponseException($this->json(['code' => 'chat_revision_conflict', 'message' => 'Razgovor je ažuriran.'], 409));
                }
                $history = $recent->reverse()->flatMap(fn (SaraAiReply $turn) => $turn->messages())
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

        return $request->boolean('progress') ? $this->streamReply($work) : $this->json($work());
    }

    private function streamReply(callable $work)
    {
        return response()->stream(function () use ($work) {
            $emit = static function (array $event) {
                echo json_encode($event, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)."\n";
                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
            };
            $previous = ignore_user_abort(true);
            try {
                $reply = $work(fn () => $emit(['type' => 'progress', 'phase' => 'mj2']));
                $emit(['type' => 'result', 'reply' => $reply]);
            } catch (HttpResponseException $error) {
                $response = $error->getResponse();
                $emit(['type' => 'error', 'status' => $response->getStatusCode()] + $response->getData(true));
            } catch (HttpExceptionInterface $error) {
                $emit(['type' => 'error', 'status' => $error->getStatusCode(), 'message' => $error->getMessage()]);
            } catch (Throwable $error) {
                report($error);
                $emit(['type' => 'error', 'status' => 500, 'message' => 'SaraAI trenutno nije dostupna.']);
            } finally {
                ignore_user_abort($previous);
            }
        }, 200, ['Content-Type' => 'application/x-ndjson', 'Cache-Control' => 'private, no-store, no-transform', 'X-Accel-Buffering' => 'no']);
    }

    private function replies(Request $request): Builder
    {
        $user = $request->user();
        abort_unless($user?->canAccessSaraAi(), 403);
        abort_unless(Schema::connection('mysql')->hasTable('sara_ai_replies'), 503, 'SaraAI trenutno nije dostupna.');

        return SaraAiReply::query();
    }

    private function json(array $data, int $status = 200)
    {
        return response()->json($data, $status)->header('Cache-Control', 'private, no-store');
    }
}
