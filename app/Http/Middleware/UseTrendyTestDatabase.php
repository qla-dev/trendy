<?php

namespace App\Http\Middleware;

use Closure;
use Dotenv\Dotenv;
use Dotenv\Exception\ExceptionInterface;
use Illuminate\Http\Request;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\DB;

class UseTrendyTestDatabase
{
    public const SESSION_KEY = 'trendy_pantheon_test';
    private const PRODUCTION = 'BA_TRENDY';
    private const TEST = 'BA_TRENDY_TESTNA';
    private const DATABASE_KEYS = [
        'sqlsrv' => 'DB_DATABASE',
        'work_order_target' => 'WORK_ORDER_TARGET_DB_DATABASE',
        'ai_order_target' => 'AI_ORDER_TARGET_DB_DATABASE',
    ];

    public static function allowed(Request $request): bool
    {
        return $request->user('web')?->username === 'qla.dev';
    }

    public static function testConnections(): array
    {
        try {
            $environment = Dotenv::createArrayBacked(app()->environmentPath(), '.env.testna')->safeLoad();
        } catch (ExceptionInterface) {
            return [];
        }

        $parser = new ConfigurationUrlParser();
        $connections = [];
        foreach (config('database.connections') as $name => $original) {
            $connection = $parser->parseConfiguration($original);
            if (($connection['driver'] ?? null) !== 'sqlsrv' || ($connection['database'] ?? null) !== self::PRODUCTION) {
                continue;
            }

            $key = self::DATABASE_KEYS[$name] ?? 'DB_DATABASE';
            if (($environment[$key] ?? null) !== self::TEST || isset($connection['read']) || isset($connection['write'])) {
                return [];
            }

            $connections[$name] = array_replace($connection, ['database' => self::TEST]);
        }

        $workOrders = trim((string) config('services.work_order.target_connection')) ?: 'sqlsrv';
        $aiOrders = trim((string) config('services.ai_order.target_connection')) ?: 'sqlsrv';
        return isset($connections['sqlsrv'], $connections[$workOrders], $connections[$aiOrders]) ? $connections : [];
    }

    public function handle(Request $request, Closure $next)
    {
        if (!$request->hasSession() || !$request->session()->get(self::SESSION_KEY) || !self::allowed($request)
            || $request->routeIs('profile.pantheon')) {
            return $next($request);
        }

        $connections = self::testConnections();
        if ($connections === [] && $request->routeIs('profile.show')) {
            $request->attributes->set('trendy_pantheon_unavailable', true);

            return $next($request);
        }
        abort_if($connections === [], 503, 'Pantheon testna baza nije podešena. Vratite se na produkciju u profilu.');

        $original = config('database.connections');
        try {
            $request->attributes->set(self::SESSION_KEY, true);
            foreach ($connections as $name => $connection) {
                config(["database.connections.$name" => $connection]);
                DB::purge($name);
            }

            return $next($request);
        } finally {
            foreach (array_keys($connections) as $name) {
                DB::purge($name);
                config(["database.connections.$name" => $original[$name]]);
            }
        }
    }
}
