<?php

namespace App\Console\Commands;

use App\Models\AcademicTerm;
use App\Models\Student;
use App\Models\SyncLog;
use App\Services\Sync\AcademicSync;
use App\Support\Document;
use Illuminate\Console\Command;

class SincronizarHistoria extends Command
{
    protected $signature = 'academico:sincronizar
        {--estudiante= : Documento de un solo estudiante (por defecto, todos los vigentes)}
        {--periodo= : Un periodo en particular, p. ej. 2026-1 (por defecto, el que cubre hoy)}
        {--todos : Todos los periodos que ya empezaron, del más antiguo al de hoy}
        {--simular : Consulta la API y muestra el resultado, sin guardar nada}';

    protected $description = 'Sincroniza la historia académica desde la API institucional (RF-13) y deja el resultado en el registro de sincronizaciones (RF-17)';

    public function handle(AcademicSync $sync): int
    {
        if ($this->option('todos') && filled($this->option('periodo'))) {
            $this->error('Las opciones --periodo y --todos no se pueden usar juntas.');

            return self::FAILURE;
        }

        $only = null;

        if (filled($this->option('estudiante'))) {
            $only = Document::findStudent((string) $this->option('estudiante'));

            if (! $only) {
                $this->error('No hay un estudiante con el documento «'.$this->option('estudiante').'».');

                return self::FAILURE;
            }
        }

        $period = null;

        if (filled($this->option('periodo'))) {
            $period = AcademicTerm::where('codigo', trim((string) $this->option('periodo')))->first();

            if (! $period) {
                $this->error('No existe el periodo «'.trim((string) $this->option('periodo')).'» en el catálogo (créelo en «Catálogos»).');

                return self::FAILURE;
            }
        }

        $dry = (bool) $this->option('simular');

        return $this->option('todos') ? $this->all($sync, $only, $dry) : $this->one($sync, $only, $dry, $period);
    }

    private function one(AcademicSync $sync, ?Student $only, bool $dry, ?AcademicTerm $period): int
    {
        $log = $sync->run($only, $dry, $period);

        $this->info($dry ? 'Simulación terminada (no se guardó nada).' : 'Sincronización terminada.');
        $this->line('Periodo '.($log->term?->codigo ?? '—'));
        $this->line('Estado: '.$log->estado);
        $this->line('Registros creados o actualizados: '.$log->registros);

        if ($log->mensaje_error) {
            $this->newLine();
            $log->estado === 'error' ? $this->error($log->mensaje_error) : $this->warn($log->mensaje_error);
        }

        return $log->estado === 'error' ? self::FAILURE : self::SUCCESS;
    }

    private function all(AcademicSync $sync, ?Student $only, bool $dry): int
    {
        $logs = $sync->runAll($only, $dry);
        $failed = $withData = 0;

        foreach ($logs as $log) {
            $code = $log->term?->codigo;

            if ($log->estado === AcademicSync::NO_DATA) {
                $this->line("Periodo {$code}: la API no tiene datos.");

                continue;
            }

            $log->estado === 'error' ? $failed++ : $withData++;
            $this->line(sprintf('Periodo %s: %s · %d registros creados o actualizados', $code ?? '—', $log->estado, $log->registros));

            if ($log->estado !== 'ok' && $log->mensaje_error) {
                $this->line($this->indent($log));
            }
        }

        $this->newLine();
        $this->info($dry ? 'Simulación terminada (no se guardó nada).' : 'Sincronización terminada.');
        $this->line(sprintf('Periodos con datos: %d · con error: %d · sin datos en la API: %d', $withData, $failed, count($logs) - $withData - $failed));

        if ($withData + $failed === 0) {
            // No es un éxito: nada se sincronizó. Con código de salida 0 un guion o el cron lo darían por bueno sin que nadie lo note.
            $this->error('La API no tiene datos de ningún periodo.');

            return self::FAILURE;
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** El mensaje de una corrida, sangrado bajo su línea de resumen. */
    private function indent(SyncLog $log): string
    {
        return '    '.str_replace("\n", "\n    ", (string) $log->mensaje_error);
    }
}
