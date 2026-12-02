<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AlkusAccess
{
    public function handle(Request $request, Closure $next)
    {
        $user = Auth::guard('alkus')->user();
        abort_if($user === null, 401);
        abort_unless($user->canAccessApplication('alkus'), 403);

        return $next($request);
    }
}
