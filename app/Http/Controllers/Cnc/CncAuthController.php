<?php

namespace App\Http\Controllers\Cnc;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CncAuthController extends Controller
{
    public function me(Request $request): JsonResponse
    {
        $user = $request->attributes->get('cnc_user');

        return response()->json([
            'id' => $user->id,
            'imePrezime' => $user->ime_prezime,
            'email' => $user->email,
            'canChangePassword' => $request->user('web')->isAdmin(),
            'username' => $request->user('web')->username,
            'role' => $user->effectiveRole(),
            'aktivan' => $user->aktivan,
            'permissions' => $user->permissions ?? [],
        ]);
    }
}
