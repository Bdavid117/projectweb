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
        // RF-13: la historia académica se trae de la API institucional cada madrugada, antes de evaluar las alertas.
        $schedule->command('historia:sincronizar')->dailyAt('05:30')->withoutOverlapping();

        // RF-37: las reglas de alertas tempranas se evalúan cada día antes de que empiece la jornada.
        $schedule->command('alertas:evaluar')->dailyAt('06:00')->withoutOverlapping();

        // #38: soportes que quedaron escritos sin registro si una radicación falló a mitad.
        $schedule->command('soportes:limpiar')->weeklyOn(0, '03:00')->withoutOverlapping();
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
