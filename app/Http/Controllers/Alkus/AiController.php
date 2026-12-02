<?php

namespace App\Http\Controllers\Alkus;

use App\Http\Controllers\Controller;
use App\Services\Alkus\InvoiceChat;
use App\Services\Alkus\InvoicePromptCatalog;
use App\Services\Alkus\InvoiceScanHistory;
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
    public function chat(Request $request, InvoiceChat $chat, InvoiceScanHistory $history)
    {
        $data = $request->validate([
            'messages' => ['required', 'array', 'min:1', 'max:12'],
            'messages.*' => ['required', 'array:role,content'],
            'messages.*.role' => ['required', 'in:user,assistant'],
            'messages.*.content' => ['required', 'string', 'max:5000'],
            'draft' => ['nullable', 'string', 'max:16000'],
        ]);
        abort_unless(array_is_list($data['messages']) && end($data['messages'])['role'] === 'user', 422, 'Unesite pitanje.');
        $this->limit('chat', 10);

        try {
            $answer = $chat->answer($data['messages'], $data['draft'] ?? null);
        } catch (DotenvException | RuntimeException $exception) {
            throw_if($exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface, $exception);
            abort(503, 'Pantheon trenutno nije dostupan. Pokušajte ponovo.');
        }

        $history->recordChatReply(Auth::guard('alkus')->user());

        return response()->json($answer)->header('Cache-Control', 'private, no-store');
    }

    public function extract(Request $request, InvoiceScanHistory $history)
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

        return response()->json([
            'draft' => $scan->draft, 'optimization' => $scan->optimization,
            'requestedOptimization' => $scan->requested_optimization, 'scan' => $summary,
        ])
            ->header('Cache-Control', 'private, no-store');
    }

    private function limit(string $action, int $max): void
    {
        $limiter = new RateLimiter(Cache::store('file'));
        $user = Auth::guard('alkus')->id();
        abort_unless($limiter->attempt("alkus:ai:{$action}:{$user}", $max, fn () => true), 429, 'Previše AI zahtjeva. Pokušajte za minutu.');
    }
}
