<?php

namespace App\Providers;

use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;
use App\Models\Sanctum\PersonalAccessToken;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        $this->app->bind(\App\Services\Procurement\ProcurementGateway::class, \App\Services\Procurement\PantheonProcurementGateway::class);
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        Auth::extend('alkus-session', function ($app, $name, $config) {
            $request = $app['request'];
            $guard = new SessionGuard($name, $app['auth']->createUserProvider($config['provider']), $request->session(), $request);
            $guard->setCookieJar($app['cookie']);
            $guard->setDispatcher($app['events']);

            return $guard;
        });
    }
}
