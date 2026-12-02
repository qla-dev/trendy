<?php

namespace App\Services\Alkus;

use Dotenv\Exception\ExceptionInterface as DotenvException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class OpenRouter
{
    public function __construct(private AlkusEnvironment $environment)
    {
    }

    public function complete(string $purpose, array $payload): array
    {
        try {
            $env = $this->environment->load();
        } catch (DotenvException $exception) {
            abort(503, 'Orderflow.ai nije mogao učitati .envalkus.');
        }

        $key = trim($env['OPENROUTER_API_KEY'] ?? '');
        abort_if($key === '', 503, 'AI servis nije konfigurisan.');
        $modelKey = $purpose === 'extraction' ? 'ALKUS_OPENROUTER_EXTRACTION_MODEL' : 'ALKUS_OPENROUTER_CHAT_MODEL';
        $model = trim($env[$modelKey] ?? '') ?: 'openai/gpt-4.1-mini';

        try {
            $response = Http::withToken($key)->withHeaders(['X-Title' => 'Orderflow.ai'])
                ->acceptJson()->connectTimeout(8)->timeout($purpose === 'extraction' ? 95 : 25)
                ->post('https://openrouter.ai/api/v1/chat/completions', array_merge([
                    'model' => $model,
                    'provider' => ['require_parameters' => true, 'data_collection' => 'deny'],
                    'temperature' => 0,
                ], $payload));
        } catch (ConnectionException $exception) {
            abort(502, 'Veza s AI servisom nije uspjela. Pokušajte ponovo.');
        }

        abort_if($response->status() === 429, 429, 'Dostignuto je ograničenje AI zahtjeva. Pokušajte kasnije.');
        abort_unless($response->successful(), 502, 'AI servis nije mogao obraditi zahtjev.');
        $message = $response->json('choices.0.message');
        abort_unless(is_array($message), 502, 'AI servis nije vratio odgovor.');

        return $message;
    }
}
