<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;

/**
 * Every mobile-API response carries the same four keys: `message` for people, `data` for the
 * payload, `meta` for anything about the payload (counts, stats, pagination), `errors` for what
 * went wrong. A client that can read one endpoint can read all of them.
 *
 * Ported from the ABC Doctors backend so the eNalog Expo app's api client works unchanged.
 */
class ApiResponse
{
    /** @param array<string, mixed> $meta */
    public static function ok(mixed $data = null, string $message = '', array $meta = [], int $status = 200): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'data' => $data,
            'meta' => $meta,
            'errors' => [],
        ], $status)->header('Cache-Control', 'private, no-store');
    }

    /** @param array<string, list<string>> $errors */
    public static function fail(string $message, array $errors = [], int $status = 422): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'data' => null,
            'meta' => [],
            'errors' => $errors,
        ], $status)->header('Cache-Control', 'private, no-store');
    }
}
