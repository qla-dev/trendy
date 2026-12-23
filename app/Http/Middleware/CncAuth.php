<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class CncAuth
{
    public function handle(Request $request, Closure $next)
    {
        $account = $request->user('web');
        if (!$account) {
            return response()->json(['message' => 'Potrebna je prijava u eNalog.'], 401);
        }
        abort_unless($account->canAccessApplication('enalog'), 403);
        $profile = $account->availableCncProfile();
        abort_unless($profile && $profile->aktivan, 403, 'Ovom eNalog računu nije dodijeljen aktivan CNC pristup.');
        $profile->setRelation('account', $account);
        $profile->ime_prezime = $account->name ?: $account->username;
        $profile->email = $account->email ?? '';
        $request->attributes->set('cnc_user', $profile);
        return $next($request);
    }
}
