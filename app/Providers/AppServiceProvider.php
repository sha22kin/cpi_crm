<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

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
        // On HTTPS hosting, every generated link (assets, forms, API URLs) must be https.
        if ($this->app->isProduction() && str_starts_with((string) config('app.url'), 'https://')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        // Ceiling for every page together, on top of the stricter limits of single routes. Signed-in people
        // are counted one by one: a whole campus can share one internet address.
        RateLimiter::for('site', function (Request $request) {
            foreach (['web', 'student'] as $guard) {
                if ($id = Auth::guard($guard)->id()) {
                    return Limit::perMinute(900)->by("$guard|$id");
                }
            }

            return Limit::perMinute(600)->by('ip|'.$request->ip());
        });
    }
}
