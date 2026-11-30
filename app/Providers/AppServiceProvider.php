<?php

namespace App\Providers;

use App\Support\SafeValueBinder;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use PhpOffice\PhpSpreadsheet\Cell\Cell;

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
        // Nada de lo que se exporta a Excel puede convertirse en fórmula (ver SafeValueBinder).
        Cell::setValueBinder(new SafeValueBinder);

        // RNF-02: los enlaces que genera la aplicación también salen con https cuando se exige.
        if (config('app.force_https')) {
            URL::forceScheme('https');
        }
    }
}
