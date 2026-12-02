<?php

namespace App\Http\Controllers\Alkus;

use App\Http\Controllers\Controller;
use App\Services\Alkus\InvoiceChat;
use App\Services\Alkus\InvoiceExtraction;
use Dotenv\Exception\ExceptionInterface as DotenvException;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class AiController extends Controller
{
    public function chat(Request $request, InvoiceChat $chat)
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

        return response()->json($answer)->header('Cache-Control', 'private, no-store');
    }

    public function extract(Request $request, InvoiceExtraction $extraction)
    {
        $data = $request->validate([
            'invoice' => ['required', 'file', 'mimetypes:application/pdf,image/jpeg,image/png', 'max:10240'],
        ]);
        $this->limit('extract', 5);

        return response()->json(['draft' => $extraction->draft($data['invoice'])])
            ->header('Cache-Control', 'private, no-store');
    }

    private function limit(string $action, int $max): void
    {
        $limiter = new RateLimiter(Cache::store('file'));
        $user = Auth::guard('alkus')->id();
        abort_unless($limiter->attempt("alkus:ai:{$action}:{$user}", $max, fn () => true), 429, 'Previše AI zahtjeva. Pokušajte za minutu.');
    }
}
