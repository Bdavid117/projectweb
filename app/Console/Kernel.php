<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // RF-37: las reglas de alertas tempranas se evalúan cada día antes de que empiece la jornada.
        $schedule->command('alertas:evaluar')->dailyAt('06:00')->withoutOverlapping();

        // RF-13: la historia académica se sincroniza de madrugada, antes que las alertas que la leen. Solo si hay API configurada:
        // sin ella cada noche quedaría un error en el registro de sincronizaciones.
        $schedule->command('academico:sincronizar')->dailyAt('03:00')->withoutOverlapping()
            ->when(fn () => filled(config('services.institutional_api.url')));
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
