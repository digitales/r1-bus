<?php

namespace App\Providers;

use App\Accounts\CurrentHousehold;
use App\Accounts\People;
use App\Accounts\PeopleUserProvider;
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
        $this->app->scoped(CurrentHousehold::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Auth::provider('people', fn ($app) => new PeopleUserProvider($app->make(People::class)));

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
