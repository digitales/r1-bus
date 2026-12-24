<?php

namespace App\Providers;

use App\Auth\BusStoreUserProvider;
use App\Services\BusStore;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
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
        Auth::provider('bus-store', fn ($app) => new BusStoreUserProvider($app->make(BusStore::class)));

        // The second limit covers everyone together, for guesses sent from many addresses.
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by('login:'.$request->ip()),
            Limit::perMinute(20)->by('login:everyone'),
        ]);

        if ($this->app->isProduction()) {
            URL::forceHttps();
        }
    }
}
