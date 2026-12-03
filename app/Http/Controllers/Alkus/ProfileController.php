<?php

namespace App\Http\Controllers\Alkus;

use App\Http\Controllers\Controller;
use App\Services\Alkus\PantheonInvoices;
use App\Services\Alkus\UsageCharges;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Throwable;

class ProfileController extends Controller
{
    public function show(UsageCharges $usage)
    {
        $user = Auth::guard('alkus')->user();

        return response()->json([
            'name' => $user->name,
            'username' => $user->username,
            'usage' => $usage->profile($user, CarbonImmutable::today('Europe/Sarajevo')),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function database(PantheonInvoices $invoices)
    {
        try {
            $connection = $invoices->db();
        } catch (Throwable) {
            return response()->json(['connection' => null])->header('Cache-Control', 'private, no-store');
        }

        try {
            $activeDatabase = $connection->selectOne('SELECT DB_NAME() AS database_name')->database_name ?? null;
        } catch (Throwable) {
            $activeDatabase = null;
        }

        return response()->json(['connection' => [
            'host' => $connection->getConfig('host'),
            'port' => $connection->getConfig('port'),
            'database' => $activeDatabase ?? $connection->getDatabaseName(),
            'username' => $connection->getConfig('username'),
            'driver' => $connection->getDriverName(),
            'encrypt' => $connection->getConfig('encrypt') === 'yes',
            'trustServerCertificate' => $connection->getConfig('trust_server_certificate') === 'yes',
            'loginTimeout' => $connection->getConfig('login_timeout'),
            'connected' => $activeDatabase !== null,
        ]])->header('Cache-Control', 'private, no-store');
    }
}
