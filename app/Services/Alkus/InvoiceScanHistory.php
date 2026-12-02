<?php

namespace App\Services\Alkus;

use App\Models\AlkusInvoiceScan;
use App\Models\User;
use App\Services\OrderAi\Support\OrderAiDocumentMetrics;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class InvoiceScanHistory
{
    public const TOKEN_PRICE_CENTS = 35;

    public function __construct(
        private InvoiceExtraction $extraction,
        private OrderAiDocumentMetrics $metrics,
    ) {
    }

    public function recordChatReply(User $user): void
    {
        AlkusInvoiceScan::create([
            'user_id' => $user->id, 'request_id' => (string) Str::uuid(), 'status' => 'completed',
            'source_name' => 'LaraAI', 'source_mime' => AlkusInvoiceScan::CHAT_USAGE_MIME,
            'page_count' => 0, 'estimated_tokens' => 1, 'billed_tokens' => 1,
            'token_price_cents' => self::TOKEN_PRICE_CENTS,
        ]);
    }

    public function process(User $user, UploadedFile $file, ?string $optimization, string $requestId): AlkusInvoiceScan
    {
        $requests = AlkusInvoiceScan::query()->where('user_id', $user->id)->where('request_id', $requestId)
            ->where('source_mime', '<>', AlkusInvoiceScan::CHAT_USAGE_MIME);
        $existing = (clone $requests)->first();
        if ($existing) {
            return $existing;
        }

        $metrics = $this->metrics->resolveForUpload($file);
        $directory = 'alkus-invoice-scans/'.now()->format('Y/m');
        $name = Str::uuid().'.'.$file->guessExtension();
        try {
            $scan = AlkusInvoiceScan::create([
                'user_id' => $user->id, 'request_id' => $requestId, 'status' => 'processing',
                'source_name' => Str::limit($file->getClientOriginalName(), 250, ''),
                'source_mime' => $file->getMimeType(),
                'page_count' => $metrics['page_count'], 'estimated_tokens' => $metrics['billed_tokens'],
                'token_price_cents' => self::TOKEN_PRICE_CENTS, 'requested_optimization' => $optimization,
            ]);
        } catch (QueryException $exception) {
            // A retry can reach the unique index while the first request is starting the scan.
            return $requests->first() ?? throw $exception;
        }

        try {
            $path = $file->storeAs($directory, $name, 'local');
            if (!$path) {
                throw new RuntimeException('Izvornu fakturu nije moguće sačuvati.');
            }
            $scan->update(['source_path' => $path]);
            $draft = $this->extraction->draft($file, $optimization);
            $matched = InvoicePromptCatalog::matchedProfile($draft['supplier'], $optimization);
        } catch (Throwable $exception) {
            if (!$exception instanceof HttpExceptionInterface) {
                report($exception);
            }
            $scan->update([
                'status' => 'failed',
                'error' => $exception instanceof HttpExceptionInterface
                    ? Str::limit($exception->getMessage(), 250, '')
                    : 'Obrada fakture nije završena. Pokušajte ponovo.',
            ]);
            return $scan;
        }

        $scan->update([
            'status' => 'completed', 'draft' => $draft, 'optimization' => $matched,
            'billed_tokens' => $scan->estimated_tokens,
        ]);

        return $scan;
    }
}
