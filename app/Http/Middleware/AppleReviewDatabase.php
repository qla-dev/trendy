<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\DB;
use Throwable;

final class AppleReviewDatabase
{
    public const DATABASE = 'BA_TRENDY_TESTNA';
    public const ABILITY = 'enalog:review';

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        abort_unless($user?->isAppleReviewer() && $user->getRole() === 'user'
            && ($user->currentAccessToken()->name ?? null) === self::ABILITY
            && $user->tokenCan(self::ABILITY), 403);

        // Allow sign-out even during a Pantheon outage.
        if ($request->routeIs('api.auth.logout', 'api.auth.me')) {
            return $next($request);
        }

        abort_unless($request->routeIs('api.mobile.orders', 'api.mobile.work-orders', 'api.mobile.ai-scans',
            'api.sara.chat', 'api.sara.conversations', 'api.sara.conversation', 'api.sara.report'), 403);

        return $this->withClone(function () use ($request, $next) {
            $request->attributes->set(UseTrendyTestDatabase::SESSION_KEY, true);
            // The streaming callback runs after middleware restores the connections.
            // Use the synchronous JSON response supported by the same client.
            if ($request->routeIs('api.sara.chat')) {
                $request->query->remove('progress');
                $request->merge(['progress' => false]);
            }

            return $next($request)->header('X-eNalog-Data', 'test');
        });
    }

    public function withClone(Closure $work)
    {
        $original = config('database.connections');
        $targets = [
            'services.work_order.target_connection' => config('services.work_order.target_connection'),
            'services.ai_order.target_connection' => config('services.ai_order.target_connection'),
            'workorders.schema' => config('workorders.schema'),
        ];
        $changed = [];
        try {
            try {
                $source = (new ConfigurationUrlParser())->parseConfiguration($original['sqlsrv']);
                if ($source['driver'] !== 'sqlsrv' || !in_array($source['database'], ['BA_TRENDY', self::DATABASE], true)) {
                    throw new \RuntimeException('Unexpected Pantheon connection.');
                }
                unset($source['url'], $source['read'], $source['write']);
                $source['database'] = self::DATABASE;

                // Use the Trendy server for all three aliases, including Sara's reports.
                foreach (['sqlsrv', 'work_order_target', 'ai_order_target'] as $name) {
                    $changed[] = $name;
                    DB::purge($name);
                    config(["database.connections.$name" => $source]);
                }
                config([
                    'services.work_order.target_connection' => 'sqlsrv',
                    'services.ai_order.target_connection' => 'sqlsrv',
                    'workorders.schema' => 'dbo',
                ]);
                $database = DB::connection('sqlsrv')->selectOne('SELECT DB_NAME() AS review_db')->review_db ?? null;
                if ($database !== self::DATABASE) {
                    throw new \RuntimeException('Unexpected Pantheon database.');
                }
            } catch (Throwable $failure) {
                return ApiResponse::fail('Testna baza trenutno nije dostupna.', [], 503);
            }

            return $work();
        } finally {
            foreach ($changed as $name) {
                DB::purge($name);
            }
            config(['database.connections' => $original] + $targets);
        }
    }
}
