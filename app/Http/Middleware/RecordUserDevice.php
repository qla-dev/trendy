<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\UserDeviceHistory;
use Closure;
use Illuminate\Http\Request;

class RecordUserDevice
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user('web');
        if ($user instanceof User) {
            app(UserDeviceHistory::class)->recordWeb($request, $user);
        }

        return $next($request);
    }
}
