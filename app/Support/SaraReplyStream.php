<?php

namespace App\Support;

use Illuminate\Http\Exceptions\HttpResponseException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class SaraReplyStream
{
    public static function make(callable $work)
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
}
