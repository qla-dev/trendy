<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\SessionManager;

class StartAlkusSession
{
    public function handle(Request $request, Closure $next)
    {
        $session = array_replace(config('session'), [
            'driver' => 'file',
            'cookie' => 'orderflow_alkus_session',
            'path' => '/alkus',
            'domain' => null,
            'secure' => $request->isSecure() || !in_array($request->getHost(), ['localhost', '127.0.0.1', '[::1]'], true),
            'http_only' => true,
            'same_site' => 'lax',
        ]);
        $services = new Container;
        $services->instance('config', new Repository(['session' => $session]));
        $services->instance('files', app('files'));
        $services->instance('encrypter', app('encrypter'));

        return (new StartSession(new SessionManager($services)))->handle($request, $next);
    }
}
