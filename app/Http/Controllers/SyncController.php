<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\SyncLog;
use App\Services\AcademicHistory\AcademicHistoryClient;
use App\Services\AcademicHistory\AcademicHistorySync;
use App\Support\Labels;
use App\Support\Navigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Historial y disparo manual de la sincronización con la API institucional (RF-13, RF-17 · #54). Solo Coordinación. */
class SyncController extends Controller
{
    public const STATES = [
        'ok' => ['Correcta', 'success'],
        'parcial' => ['Parcial', 'warning'],
        'error' => ['Fallida', 'danger'],
    ];

    public function index(Request $request, AcademicHistoryClient $client): View
    {
        $user = $request->user();
        $logs = SyncLog::with('term')->latest('ejecutado_en')->latest('id')
            ->paginate(config('program.page_size'))->withQueryString();

        return view('admin.sincronizaciones.index', [
            'user' => $user->viewData(),
            'navGroups' => Navigation::forRole($user->role, 'sincronizaciones'),
            'configured' => $client->isConfigured(),
            'simulated' => $client->simulated(),
            'logs' => $logs->through(fn (SyncLog $log) => [
                'id' => $log->id,
                'when' => $log->ejecutado_en->format('d/m/Y H:i'),
                'scope' => str_contains($log->fuente, ':') ? 'Estudiante '.explode(':', $log->fuente, 2)[1] : 'Todos los estudiantes',
                'term' => $log->term?->codigo ?? '—',
                'state' => self::STATES[$log->estado] ?? [ucfirst($log->estado), 'neutral'],
                'records' => $log->registros,
                'message' => $log->mensaje_error,
                'retryable' => $log->estado !== 'ok',
            ]),
        ]);
    }

    public function run(AcademicHistorySync $sync): RedirectResponse
    {
        return $this->report($sync->run(), route('sincronizaciones.index'));
    }

    public function retry(AcademicHistorySync $sync, SyncLog $log): RedirectResponse
    {
        return $this->report($sync->retry($log), route('sincronizaciones.index'));
    }

    /** Desde la ficha: sincroniza solo a ese estudiante. */
    public function student(AcademicHistorySync $sync, Student $student): RedirectResponse
    {
        return $this->report($sync->run($student), route('students.show', $student).'#panel-academica');
    }

    private function report(SyncLog $log, string $to): RedirectResponse
    {
        $text = match ($log->estado) {
            'ok' => "Sincronización correcta: {$log->registros} ".($log->registros === 1 ? 'registro guardado.' : 'registros guardados.'),
            'parcial' => "Sincronización parcial: {$log->registros} registros guardados y algunos con problemas. Revise el detalle.",
            default => 'La sincronización falló: '.strtok((string) $log->mensaje_error, "\n"),
        };

        return redirect()->to($to)->with($log->estado === 'error' ? 'sync_error' : 'status', $text);
    }
}
