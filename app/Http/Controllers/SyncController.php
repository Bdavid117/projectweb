<?php

namespace App\Http\Controllers;

use App\Models\AcademicTerm;
use App\Models\SyncLog;
use App\Models\SyncLogRow;
use App\Services\Sync\AcademicSync;
use App\Services\Sync\InstitutionalApiClient;
use App\Support\Audit;
use App\Support\Input;
use App\Support\Navigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * RF-17: registro de cada sincronización con la API institucional (fecha, estado y mensaje de error), para correrla a
 * mano y reintentar las que fallaron. Solo Coordinación (middleware `role`). La sincronización es idempotente: reintentar es seguro.
 * Si la dirección de la API lleva «{periodo}», se elige el periodo de hoy (por defecto), uno en particular o todos los que ya empezaron.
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

        $logs = SyncLog::with('term')->withCount('rows')->orderByDesc('ejecutado_en')->orderByDesc('id')
            ->paginate(config('program.page_size'))->withQueryString();

        return view('admin.sincronizaciones.index', [
            'user' => $user->viewData(),
            'navGroups' => Navigation::forRole($user->role, 'sincronizaciones'),
            'configured' => $api->isConfigured(),
            'source' => $api->sourceLabel(),
            'usesPeriod' => $api->usesPeriod(),
            'todayTerm' => AcademicTerm::query()->whereDate('fecha_inicio', '<=', today())->orderByDesc('fecha_inicio')->value('codigo'),
            'periods' => $this->startedPeriods(),
            'logs' => $logs->through(fn (SyncLog $log) => [
                'id' => $log->id,
                'when' => $log->ejecutado_en->format('d/m/Y H:i'),
                'term' => $log->term?->codigo ?? '—',
                'state' => self::STATES[$log->estado][0] ?? ucfirst($log->estado),
                'tone' => self::STATES[$log->estado][1] ?? 'neutral',
                'records' => $log->registros,
                'message' => $log->mensaje_error,
                'rows' => $log->rows_count,
                'canRetry' => in_array($log->estado, ['error', 'parcial'], true),
            ]),
        ]);
    }

    /** Los datos que la API entregó en una corrida: una fila por documento, con lo que se hizo con ella. */
    public function show(Request $request, SyncLog $sincronizacion): View
    {
        $user = $request->user();
        $result = Input::text($request, 'resultado');
        $result = array_key_exists($result, SyncLogRow::RESULTS) ? $result : '';
        $search = Input::text($request, 'q');

        $counts = $sincronizacion->rows()->selectRaw('resultado, count(*) as total')->groupBy('resultado')->pluck('total', 'resultado');

        $rows = $sincronizacion->rows()->with('student.user')
            ->when($result !== '', fn ($query) => $query->where('resultado', $result))
            ->when($search !== '', fn ($query) => $query->where('documento', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->orderBy('id')->paginate(25)->withQueryString();

        $number = fn (?string $value, int $digits) => $value === null ? '—' : (is_numeric($value) ? number_format((float) $value, $digits, ',', '') : $value);

        return view('admin.sincronizaciones.show', [
            'user' => $user->viewData(),
            'navGroups' => Navigation::forRole($user->role, 'sincronizaciones'),
            'log' => [
                'id' => $sincronizacion->id,
                'when' => $sincronizacion->ejecutado_en->format('d/m/Y H:i'),
                'term' => $sincronizacion->term?->codigo,
                'state' => self::STATES[$sincronizacion->estado][0] ?? ucfirst($sincronizacion->estado),
                'tone' => self::STATES[$sincronizacion->estado][1] ?? 'neutral',
            ],
            'total' => (int) $counts->sum(),
            'counts' => collect(SyncLogRow::COUNTED_AS)->map(fn (array $words, string $key) => ['total' => (int) ($counts[$key] ?? 0), 'label' => (int) ($counts[$key] ?? 0) === 1 ? $words[0] : $words[1]])->filter(fn (array $item) => $item['total'] > 0),
            'resultOptions' => collect(SyncLogRow::RESULTS)->map(fn (array $info) => $info[0])->all(),
            'filters' => ['resultado' => $result, 'q' => $search],
            'rows' => $rows->through(fn (SyncLogRow $row) => [
                'document' => $row->documento,
                'student' => $row->student ? ['name' => $row->student->user?->name ?? $row->student->codigo, 'url' => route('students.show', $row->student_id)] : null,
                'papa' => $number($row->papa, 2),
                'average' => $number($row->promedio_periodo, 2),
                'credits' => $row->cupo_creditos ?? '—',
                'advance' => $number($row->porcentaje_avance, 2),
                'enrollments' => $row->numero_matricula ?? '—',
                'result' => SyncLogRow::RESULTS[$row->resultado][0] ?? $row->resultado,
                'tone' => SyncLogRow::RESULTS[$row->resultado][1] ?? 'neutral',
                'message' => $row->mensaje,
            ]),
        ]);
    }

    public function run(Request $request, AcademicSync $sync): RedirectResponse
    {
        $choice = $request->validate([
            'periodo' => ['nullable', 'string', Rule::in(['todos', ...$this->startedPeriods()])],
        ], [
            'periodo.in' => 'Elija un periodo de la lista: solo los que ya empezaron.',
            'periodo.string' => 'Elija un periodo de la lista: solo los que ya empezaron.',
        ])['periodo'] ?? null;

        return $this->execute($request, $sync, 'sincronizacion_manual', $choice);
    }

    public function retry(Request $request, AcademicSync $sync, SyncLog $sincronizacion): RedirectResponse
    {
        if (! in_array($sincronizacion->estado, ['error', 'parcial'], true)) {
            return redirect()->route('sync.index')->with('status', 'Solo se pueden reintentar las sincronizaciones que fallaron.');
        }

        // Reintentar repite el periodo de esa corrida (si la dirección permite elegirlo; si no, es la foto de hoy como siempre).
        return $this->execute($request, $sync, 'sincronizacion_reintentada', $sincronizacion->term?->codigo);
    }

    /** @return list<string> los códigos de los periodos que ya empezaron, del más reciente al más antiguo */
    private function startedPeriods(): array
    {
        return AcademicTerm::query()->whereDate('fecha_inicio', '<=', today())->orderByDesc('fecha_inicio')->pluck('codigo')->all();
    }

    /** @param  string|null  $choice  «todos», el código de un periodo o null (el de hoy) */
    private function execute(Request $request, AcademicSync $sync, string $action, ?string $choice = null): RedirectResponse
    {
        // Recorre a todos los estudiantes vigentes (y, con «todos», un periodo tras otro): puede tardar más que una petición normal.
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        if ($choice === 'todos') {
            $logs = $sync->runAll();
            $this->audit($request, $logs, $action);

            return redirect()->route('sync.index')->with('status', $this->summaryOfAll($logs));
        }

        $period = ($choice !== null && $choice !== '' && app(InstitutionalApiClient::class)->usesPeriod())
            ? AcademicTerm::where('codigo', $choice)->first()
            : null;

        $log = $sync->run(period: $period);
        $this->audit($request, [$log], $action);

        return redirect()->route('sync.index')->with('status', sprintf(
            'Sincronización %s%s: %d %s.',
            mb_strtolower(self::STATES[$log->estado][0] ?? $log->estado),
            $log->term ? " del periodo {$log->term->codigo}" : '',
            $log->registros,
            $log->registros === 1 ? 'registro creado o actualizado' : 'registros creados o actualizados',
        ));
    }

    /** @param  list<SyncLog>  $logs  las corridas guardadas se asientan en la bitácora; las de un periodo sin datos no existen */
    private function audit(Request $request, array $logs, string $action): void
    {
        foreach ($logs as $log) {
            if ($log->exists) {
                Audit::log($request, $log, $action, [], ['estado' => $log->estado, 'registros' => $log->registros, 'periodo' => $log->term?->codigo]);
            }
        }
    }

    /** @param  list<SyncLog>  $logs */
    private function summaryOfAll(array $logs): string
    {
        $withData = array_values(array_filter($logs, fn (SyncLog $log) => $log->estado !== AcademicSync::NO_DATA));
        $without = count($logs) - count($withData);

        if ($withData === []) {
            return 'Sincronización de todos los periodos: la API no tiene datos de ninguno.';
        }

        $parts = array_map(fn (SyncLog $log) => sprintf(
            '%s %s (%d)',
            $log->term?->codigo ?? '—',
            mb_strtolower(self::STATES[$log->estado][0] ?? $log->estado),
            $log->registros,
        ), $withData);

        return sprintf(
            'Sincronización de todos los periodos: %s%s.',
            implode(', ', $parts),
            $without > 0 ? " · {$without} ".($without === 1 ? 'periodo' : 'periodos').' sin datos en la API' : '',
        );
    }
}
