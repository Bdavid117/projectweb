<?php

namespace App\Console\Commands;

use App\Models\Student;
use App\Services\Sync\AcademicSync;
use Illuminate\Console\Command;

class SincronizarHistoria extends Command
{
    protected $signature = 'academico:sincronizar
        {--estudiante= : Documento de un solo estudiante (por defecto, todos los vigentes)}
        {--simular : Consulta la API y muestra el resultado, sin guardar nada}';

    protected $description = 'Sincroniza la historia académica desde la API institucional (RF-13) y deja el resultado en el registro de sincronizaciones (RF-17)';

    public function handle(AcademicSync $sync): int
    {
        $only = null;

        if (filled($this->option('estudiante'))) {
            $only = Student::where('documento', (string) $this->option('estudiante'))->first();

            if (! $only) {
                $this->error('No hay un estudiante con el documento «'.$this->option('estudiante').'».');

                return self::FAILURE;
            }
        }

        $dry = (bool) $this->option('simular');
        $log = $sync->run($only, $dry);

        $this->info($dry ? 'Simulación terminada (no se guardó nada).' : 'Sincronización terminada.');
        $this->line('Estado: '.$log->estado);
        $this->line('Registros creados o actualizados: '.$log->registros);

        if ($log->mensaje_error) {
            $this->newLine();
            $log->estado === 'error' ? $this->error($log->mensaje_error) : $this->warn($log->mensaje_error);
        }

        return $log->estado === 'error' ? self::FAILURE : self::SUCCESS;
    }
}
