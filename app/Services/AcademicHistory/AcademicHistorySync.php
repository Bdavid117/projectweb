<?php

namespace App\Services\AcademicHistory;

use App\Models\AcademicRecord;
use App\Models\AcademicTerm;
use App\Models\Student;
use App\Models\SyncLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Sincroniza la historia académica desde la API institucional (RF-13, RF-17 · #54).
 *
 * - Idempotente: crea el registro de un periodo que no existe; si ya existe, solo actualiza el del periodo más reciente
 *   que trae la API (el que todavía puede cambiar). Los periodos anteriores no se sobrescriben (RNF-08).
 * - Asocia cada respuesta al estudiante por su código y valida cada periodo antes de guardarlo: un periodo incompleto
 *   o con valores fuera de rango se omite y se informa, sin detener el resto.
 * - Cada ejecución queda en `sync_logs` (estado ok / parcial / error, registros y mensaje), y se puede reintentar.
 */
class AcademicHistorySync
{
    public const SOURCE = 'api_historia';

    /** Máximo de mensajes de error que se guardan en el registro de la sincronización. */
    private const MAX_MESSAGES = 15;

    public function __construct(private readonly AcademicHistoryClient $client)
    {
    }

    /** Sincroniza a todos los estudiantes (o solo a uno) y registra la ejecución. */
    public function run(?Student $only = null): SyncLog
    {
        $students = $only ? collect([$only]) : Student::orderBy('codigo')->get();
        $summary = ['creados' => 0, 'actualizados' => 0, 'sin_cambios' => 0, 'errores' => []];
        $aborted = false;

        foreach ($students as $student) {
            $result = $this->client->fetch($student);

            if (! $result->ok()) {
                $summary['errores'][] = $result->message;
                if ($result->serviceDown()) {
                    $aborted = true; // La API no responde: no se insiste con los demás estudiantes en esta ejecución.
                    break;
                }

                continue;
            }

            $outcome = $this->apply($student, $result->periods);
            $summary['creados'] += $outcome['creados'];
            $summary['actualizados'] += $outcome['actualizados'];
            $summary['sin_cambios'] += $outcome['sin_cambios'];
            array_push($summary['errores'], ...$outcome['errores']);
        }

        $written = $summary['creados'] + $summary['actualizados'];
        $state = match (true) {
            $summary['errores'] === [] => 'ok',
            $aborted || ($written === 0 && $summary['sin_cambios'] === 0) => 'error',
            default => 'parcial',
        };

        return SyncLog::create([
            'fuente' => $only ? self::SOURCE.':'.$only->codigo : self::SOURCE,
            'term_id' => AcademicTerm::current()?->id,
            'estado' => $state,
            'registros' => $written,
            'mensaje_error' => $this->message($summary),
            'ejecutado_en' => now(),
        ]);
    }

    /** Repite una sincronización con el mismo alcance (todos o un estudiante). */
    public function retry(SyncLog $log): SyncLog
    {
        [, $codigo] = array_pad(explode(':', $log->fuente, 2), 2, null);

        return $this->run($codigo ? Student::where('codigo', $codigo)->firstOrFail() : null);
    }

    /**
     * @param  list<array<string, mixed>>  $periods
     * @return array{creados: int, actualizados: int, sin_cambios: int, errores: list<string>}
     */
    public function apply(Student $student, array $periods): array
    {
        $outcome = ['creados' => 0, 'actualizados' => 0, 'sin_cambios' => 0, 'errores' => []];
        $terms = AcademicTerm::whereIn('codigo', array_filter(array_column($periods, 'periodo'), 'is_string'))->get()->keyBy('codigo');
        $latest = $terms->sortByDesc('fecha_inicio')->first();
        $seen = [];

        foreach ($periods as $period) {
            $label = is_string($period['periodo'] ?? null) ? $period['periodo'] : 'sin periodo';
            $validator = Validator::make($period, [
                'periodo' => ['required', 'string'],
                'papa' => ['required', 'numeric', 'between:0,5'],
                'promedio_periodo' => ['nullable', 'numeric', 'between:0,5'],
                'cupo_creditos' => ['nullable', 'integer', 'between:0,60'],
                'creditos_cursados' => ['required', 'integer', 'between:0,'.max(1, (int) config('program.total_credits', 160) * 2)],
                'porcentaje_avance' => ['required', 'numeric', 'between:0,100'],
                'numero_matricula' => ['nullable', 'integer', 'between:1,30'],
            ]);

            if ($validator->fails()) {
                $outcome['errores'][] = "{$student->codigo} · {$label}: datos incompletos o inválidos (".implode(', ', $validator->errors()->keys()).').';

                continue;
            }

            $term = $terms->get($label);
            if (! $term) {
                $outcome['errores'][] = "{$student->codigo} · {$label}: el periodo no existe en el catálogo de periodos.";

                continue;
            }

            if (isset($seen[$term->id])) {
                $outcome['errores'][] = "{$student->codigo} · {$label}: periodo duplicado en la respuesta; se tomó el primero.";

                continue;
            }
            $seen[$term->id] = true;

            $values = [
                'papa' => round((float) $period['papa'], 2),
                'promedio_periodo' => isset($period['promedio_periodo']) ? round((float) $period['promedio_periodo'], 2) : null,
                'cupo_creditos' => $period['cupo_creditos'] ?? null,
                'creditos_cursados' => (int) $period['creditos_cursados'],
                'porcentaje_avance' => round((float) $period['porcentaje_avance'], 2),
                'numero_matricula' => $period['numero_matricula'] ?? null,
            ];

            DB::transaction(function () use ($student, $term, $latest, $values, &$outcome) {
                $record = AcademicRecord::where('student_id', $student->id)->where('term_id', $term->id)->lockForUpdate()->first();

                if (! $record) {
                    AcademicRecord::create($values + ['student_id' => $student->id, 'term_id' => $term->id, 'sincronizado_en' => now()]);
                    $outcome['creados']++;

                    return;
                }

                // Periodo cerrado: lo que ya está guardado es la historia y no se sobrescribe.
                if ($term->id !== $latest?->id) {
                    $outcome['sin_cambios']++;

                    return;
                }

                $record->fill($values);
                $changed = $record->isDirty();
                $record->sincronizado_en = now();
                $record->save();
                $outcome[$changed ? 'actualizados' : 'sin_cambios']++;
            });
        }

        return $outcome;
    }

    private function message(array $summary): ?string
    {
        $counts = "Creados: {$summary['creados']} · actualizados: {$summary['actualizados']} · sin cambios: {$summary['sin_cambios']}.";

        if ($summary['errores'] === []) {
            return null;
        }

        $errors = array_slice($summary['errores'], 0, self::MAX_MESSAGES);
        $more = count($summary['errores']) - count($errors);

        return $counts."\n".implode("\n", $errors).($more > 0 ? "\n… y {$more} más." : '');
    }
}
