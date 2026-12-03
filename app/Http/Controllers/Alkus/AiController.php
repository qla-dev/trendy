<?php

namespace App\Http\Controllers\Alkus;

use App\Http\Controllers\Controller;
use App\Services\Alkus\ChatConversations;
use App\Services\Alkus\InvoiceChat;
use App\Services\Alkus\InvoicePromptCatalog;
use App\Services\Alkus\InvoiceScanHistory;
use App\Services\Alkus\PantheonExpenseTransfer;
use Dotenv\Exception\ExceptionInterface as DotenvException;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

class AiController extends Controller
{
    public function conversations(ChatConversations $conversations)
    {
        return response()->json(['conversations' => $conversations->summaries((int) Auth::guard('alkus')->id())])
            ->header('Cache-Control', 'private, no-store');
    }

    public function conversation(string $conversationId, ChatConversations $conversations)
    {
        $conversation = $conversations->find((int) Auth::guard('alkus')->id(), $conversationId);
        abort_if($conversation === null, 404);

        return response()->json($conversation)->header('Cache-Control', 'private, no-store');
    }

    public function chat(Request $request, InvoiceChat $chat, InvoiceScanHistory $history, ChatConversations $conversations)
    {
        $data = $request->validate([
            'messages' => ['required', 'array', 'min:1', 'max:12'],
            'messages.*' => ['required', 'array:role,content'],
            'messages.*.role' => ['required', 'in:user,assistant'],
            'messages.*.content' => ['required', 'string', 'max:5000'],
            'draft' => ['nullable', 'string', 'max:16000'],
            'conversationId' => ['sometimes', 'required', 'uuid'],
            'revision' => ['required_with:conversationId', 'integer', 'min:0'],
        ]);
        abort_unless(array_is_list($data['messages']) && end($data['messages'])['role'] === 'user', 422, 'Unesite pitanje.');
        $question = end($data['messages'])['content'];
        $user = Auth::guard('alkus')->user();

        $reply = function () use ($chat, $data, $history, $user) {
            $this->limit('chat', 10);
            try {
                $answer = $chat->answer($data['messages'], $data['draft'] ?? null);
            } catch (DotenvException | RuntimeException $exception) {
                throw_if($exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface, $exception);
                abort(503, 'Pantheon trenutno nije dostupan. Pokušajte ponovo.');
            }

            $history->recordChatReply($user);

            return $answer;
        };
        $answer = isset($data['conversationId'])
            ? $conversations->answer((int) $user->id, $data['conversationId'], (int) $data['revision'], $question, $reply)
            : $reply();
        if (isset($answer['conflict'])) {
            return response()->json(['code' => 'chat_revision_conflict', 'message' => 'Razgovor je ažuriran.'], 409);
        }
        return response()->json($answer)->header('Cache-Control', 'private, no-store');
    }

    public function extract(Request $request, InvoiceScanHistory $history, PantheonExpenseTransfer $transfer)
    {
        $data = $request->validate([
            'invoice' => ['required', 'file', 'mimetypes:application/pdf,image/jpeg,image/png', 'max:10240'],
            'optimization' => ['nullable', 'string', Rule::in(array_keys(InvoicePromptCatalog::profiles()))],
            'requestId' => ['nullable', 'uuid'],
        ]);
        $this->limit('extract', 5);
        $scan = $history->process(Auth::guard('alkus')->user(), $data['invoice'], $data['optimization'] ?? null,
            $data['requestId'] ?? (string) Str::uuid());
        $summary = $scan->summary();
        if ($summary['status'] !== 'completed') {
            $failed = $summary['status'] === 'failed';
            return response()->json([
                'message' => $failed ? $summary['error'] : 'Ovo skeniranje je još u obradi. Možeš ga pratiti u historiji.',
                'code' => $failed ? 'scan_failed' : 'scan_processing',
                'scan' => $summary,
            ], $failed ? 502 : 409)->header('Cache-Control', 'private, no-store');
        }

        $status = $transfer->reviewStatus($scan->request_id, $scan->draft['supplier'] ?? null);
        return response()->json([
            'draft' => $scan->draft, 'optimization' => $scan->optimization,
            'requestedOptimization' => $scan->requested_optimization, 'scan' => $summary,
            'duplicate' => $status['transfer'] ? null : ($scan->draft['_duplicate'] ?? null),
        ] + $status)
            ->header('Cache-Control', 'private, no-store');
    }

    private function limit(string $action, int $max): void
    {
        $limiter = new RateLimiter(Cache::store('file'));
        $user = Auth::guard('alkus')->id();
        abort_unless($limiter->attempt("alkus:ai:{$action}:{$user}", $max, fn () => true), 429, 'Previše AI zahtjeva. Pokušajte za minutu.');
    }
}
