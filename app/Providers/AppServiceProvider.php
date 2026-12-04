<?php

namespace App\Providers;

use App\Auth\SingleSessionGuard;
use App\Models\Order;
use App\Support\ModuleAccess;
use App\Models\StoreSetting;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $limits = [Limit::perMinute(30)->by('login:ip:'.$request->ip())];
            $username = $request->input('username');
            if (is_string($username) && trim($username) !== '') {
                // All role forms share this budget. Hash identifiers instead of storing them in cache keys.
                $key = hash('sha256', Str::lower(trim($username)).'|'.$request->ip());
                $limits[] = Limit::perMinute(5)->by('login:account:'.$key);
            }

            return $limits;
        });

        RateLimiter::for(
            'captcha',
            fn (Request $request) =>
                Limit::perMinute(30)->by('captcha:' . $request->ip())
        );

        RateLimiter::for('password-recovery-send', fn (Request $request) => Limit::perMinute(8)->by($request->ip()));
        RateLimiter::for('password-recovery-verify', fn (Request $request) => Limit::perMinute(15)->by($request->ip()));
        RateLimiter::for('product-suggestions', fn (Request $request) => Limit::perMinute(90)->by($request->ip()));
        RateLimiter::for('delivery-address-suggestions', function (Request $request) {
            $account = $request->user();

            return [
                Limit::perMinute(45)->by($account::class.':'.$account->getAuthIdentifier()),
                Limit::perMinute(120)->by('total'),
            ];
        });

        RateLimiter::for(
            'superadmin-master',
            fn (Request $request) => $request->routeIs('login.perform') && $request->filled('username')
                ? Limit::none()
                : Limit::perMinute(5)->by('superadmin-master:'.$request->ip())
        );

        Blade::if(
            'module',
            fn (string $role, string $module) =>
                ModuleAccess::allows($role, $module)
        );

        Blade::if(
            'moduleRoute',
            fn (string $role, string $route) =>
                ModuleAccess::allowsRoute($role, $route)
        );

        Auth::extend('single-session', function ($app, $name, array $config) {

            $guard = new SingleSessionGuard(
                $name,
                Auth::createUserProvider($config['provider']),
                $app['session.store'],
                rehashOnLogin: $app['config']->get(
                    'hashing.rehash_on_login',
                    true
                ),
                timeboxDuration: $app['config']->get(
                    'auth.timebox_duration',
                    200000
                ),
                hashKey: $app['config']->get('app.key'),
            );

            $guard->setCookieJar($app['cookie']);

            $guard->setDispatcher($app['events']);

            $guard->setRequest(
                $app->refresh(
                    'request',
                    $guard,
                    'setRequest'
                )
            );

            if (isset($config['remember'])) {
                $guard->setRememberDuration($config['remember']);
            }

            return $guard;
        });

        /*
        |--------------------------------------------------------------------------
        | SHARE STORE SETTINGS TO ALL BLADE VIEWS
        |--------------------------------------------------------------------------
        */

        // Resolve settings on the first rendered view, after migrations or test
        // setup have created the schema, rather than during application boot.
        View::composer('*', function () {
            if (! array_key_exists('storeSetting', View::getShared())) {
                View::share('storeSetting', StoreSetting::first());
            }
        });

        View::composer('staff.layout', function ($view) {
            if (ModuleAccess::allowsRoute('staff', 'staff.orders.delivery-confirmations')) {
                $view->with('deliveryConfirmationCount', Order::awaitingDeliveryCompletion()->count());
            }
        });
    }
}
