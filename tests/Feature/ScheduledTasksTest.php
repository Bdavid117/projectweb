<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

/**
 * Lo que el cron de `schedule:run` ejecutará de verdad. `schedule:list` no evalúa los filtros (`when`), así que una puerta mal
 * escrita pasaría desapercibida hasta que la sincronización nunca corriera en producción.
 */
class ScheduledTasksTest extends TestCase
{
    private function event(string $command): Event
    {
        $events = collect(app(Schedule::class)->events())->filter(fn (Event $e) => str_contains($e->command, $command));
        $this->assertCount(1, $events, "Debe haber una sola tarea programada para {$command}.");

        return $events->first();
    }

    public function test_the_alert_engine_runs_every_day_at_six_and_the_sync_at_three(): void
    {
        $this->assertSame('0 6 * * *', $this->event('alertas:evaluar')->expression);
        $this->assertSame('0 3 * * *', $this->event('academico:sincronizar')->expression);
    }

    public function test_the_sync_runs_only_when_the_api_address_is_configured(): void
    {
        $sync = $this->event('academico:sincronizar');

        config(['services.institutional_api.url' => '']);
        $this->assertFalse($sync->filtersPass($this->app), 'Sin URL no debe dejar un error cada noche.');

        config(['services.institutional_api.url' => null]);
        $this->assertFalse($sync->filtersPass($this->app));

        config(['services.institutional_api.url' => 'https://api.test/estudiantes']);
        $this->assertTrue($sync->filtersPass($this->app));
    }

    public function test_the_alert_engine_has_no_gate_and_neither_task_can_overlap_itself(): void
    {
        $alerts = $this->event('alertas:evaluar');
        $this->assertTrue($alerts->filtersPass($this->app));

        foreach (['alertas:evaluar', 'academico:sincronizar'] as $command) {
            $this->assertTrue($this->event($command)->withoutOverlapping, "{$command} no debe solaparse con su corrida anterior.");
        }
    }
}
