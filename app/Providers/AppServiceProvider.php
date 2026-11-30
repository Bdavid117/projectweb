<?php

namespace App\Providers;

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
        // RNF-02: los enlaces que genera la aplicación también salen con https cuando se exige.
        if (config('app.force_https')) {
            URL::forceScheme('https');
        }
    }
}
