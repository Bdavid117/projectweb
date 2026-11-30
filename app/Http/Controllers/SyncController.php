<?php

namespace App\Http\Controllers;

use App\Models\SyncLog;
use App\Services\Sync\AcademicSync;
use App\Services\Sync\InstitutionalApiClient;
use App\Support\Audit;
use App\Support\Navigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * RF-17: registro de cada sincronización con la API institucional (fecha, estado y mensaje de error), para correrla a
 * mano y reintentar las que fallaron. Solo Coordinación (middleware `role`). La sincronización es idempotente: reintentar es seguro.
 */
class SyncController extends Controller
{
    private const STATES = [
        'ok' => ['Correcta', 'success'],
        'parcial' => ['Parcial', 'warning'],
        'error' => ['Con error', 'danger'],
    ];

    public function index(Request $request, InstitutionalApiClient $api): View
    {
        $user = $request->user();

        $logs = SyncLog::with('term')->orderByDesc('ejecutado_en')->orderByDesc('id')
            ->paginate(config('program.page_size'))->withQueryString();

        return view('admin.sincronizaciones.index', [
            'user' => $user->viewData(),
            'navGroups' => Navigation::forRole($user->role, 'sincronizaciones'),
            'configured' => $api->isConfigured(),
            'logs' => $logs->through(fn (SyncLog $log) => [
                'id' => $log->id,
                'when' => $log->ejecutado_en->format('d/m/Y H:i'),
                'term' => $log->term?->codigo ?? '—',
                'state' => self::STATES[$log->estado][0] ?? ucfirst($log->estado),
                'tone' => self::STATES[$log->estado][1] ?? 'neutral',
                'records' => $log->registros,
                'message' => $log->mensaje_error,
                'canRetry' => in_array($log->estado, ['error', 'parcial'], true),
            ]),
        ]);
    }

    public function run(Request $request, AcademicSync $sync): RedirectResponse
    {
        return $this->execute($request, $sync, 'sincronizacion_manual');
    }

    public function retry(Request $request, AcademicSync $sync, SyncLog $sincronizacion): RedirectResponse
    {
        if (! in_array($sincronizacion->estado, ['error', 'parcial'], true)) {
            return redirect()->route('sync.index')->with('status', 'Solo se pueden reintentar las sincronizaciones que fallaron.');
        }

        return $this->execute($request, $sync, 'sincronizacion_reintentada');
    }

    private function execute(Request $request, AcademicSync $sync, string $action): RedirectResponse
    {
        // Recorre a todos los estudiantes vigentes: puede tardar más que el límite de una petición normal.
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $log = $sync->run();
        Audit::log($request, $log, $action, [], ['estado' => $log->estado, 'registros' => $log->registros]);

        return redirect()->route('sync.index')->with('status', sprintf(
            'Sincronización %s: %d %s.',
            mb_strtolower(self::STATES[$log->estado][0] ?? $log->estado),
            $log->registros,
            $log->registros === 1 ? 'registro creado o actualizado' : 'registros creados o actualizados',
        ));
    }
}
