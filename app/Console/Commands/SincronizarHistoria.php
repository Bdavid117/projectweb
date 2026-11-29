<?php

namespace App\Console\Commands;

use App\Models\Student;
use App\Services\AcademicHistory\AcademicHistorySync;
use Illuminate\Console\Command;

/** Sincroniza la historia académica desde la API institucional (RF-13, RF-17 · #54). */
class SincronizarHistoria extends Command
{
    protected $signature = 'historia:sincronizar {--codigo= : Solo el estudiante con este código}';

    protected $description = 'Trae la historia académica desde la API institucional y registra el resultado en sync_logs';

    public function handle(AcademicHistorySync $sync): int
    {
        $student = null;

        if ($codigo = $this->option('codigo')) {
            $student = Student::where('codigo', $codigo)->first();
            if (! $student) {
                $this->error("No existe un estudiante con el código {$codigo}.");

                return self::FAILURE;
            }
        }

        $log = $sync->run($student);

        $this->line("Estado: {$log->estado} · registros guardados: {$log->registros}");
        if ($log->mensaje_error) {
            $this->warn($log->mensaje_error);
        }

        return $log->estado === 'error' ? self::FAILURE : self::SUCCESS;
    }
}
