<?php

namespace App\Services\Sync;

use App\Models\AcademicRecord;
use App\Models\AcademicTerm;
use App\Models\AuditLog;
use App\Models\Student;
use App\Models\SyncLog;
use App\Models\SyncLogRow;
use App\Support\Document;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

/**
 * RF-13 y RF-17: trae de la API institucional la historia académica y la guarda como UN registro por estudiante y periodo
 * (RNF-08: lo anterior no se sobrescribe).
 *
 * Por defecto trae la foto de HOY y la guarda en el periodo que cubre la fecha de hoy (o, entre dos periodos, en el último que empezó).
 * Si la dirección de la API lleva «{periodo}» (ver InstitutionalApiClient) se puede pedir UN periodo en particular (`run(period: …)`)
 * o todos los que ya empezaron (`runAll()`), y cada foto se guarda en el periodo al que pertenece. Un periodo cerrado no se modifica
 * si ya tiene registro (sí se crean los que faltan).
 *
 * La API entrega a todos los estudiantes de una vez, así que se cruza por documento con los del programa: los que solo están en la API
 * NO se crean (para eso está «Cargas desde Excel»), pero sí se muestran: cada corrida guarda los datos que consumió (documento y valores
 * académicos, con lo que se hizo con cada fila) para verlos en la pantalla de Sincronizaciones. Se informan los que cuadran y los que no.
 * Es idempotente: volver a correrla no cambia nada si la API no cambió. Cada corrida deja su
 * registro en `sync_logs` con fecha, estado y mensaje. Nunca se guardan ni se registran nombres: solo los valores académicos.
 */
class AcademicSync
{
    public const SOURCE = 'api institucional';

    /** Estado (nunca guardado) de un periodo que la API no tiene cuando se recorren todos: no es un error. */
    public const NO_DATA = 'sin_datos';

    /** Estados de estudiante que se sincronizan; los egresados ya no cambian. */
    private const SYNCED_STATES = ['activo', 'en_riesgo', 'intercambio'];

    private const MAX_LISTED_ISSUES = 10;

    /** Fallas de la API que afectan a todos los periodos por igual. */
    private const STOPS_ALL = ['connection', 'unauthorized', 'not_configured'];

    private const NO_PERIOD_MESSAGE = 'Para elegir un periodo, INSTITUTIONAL_API_URL debe llevar «{periodo}» (p. ej. https://…/historia_academica/{periodo}); sin eso la API entrega siempre lo mismo.';

    public function __construct(private readonly InstitutionalApiClient $api) {}

    /**
     * @param  Student|null  $only  un solo estudiante (aunque sea egresado); null: todos los vigentes
     * @param  bool  $dryRun  consulta la API y calcula el resultado sin guardar nada (el SyncLog devuelto no se persiste)
     * @param  AcademicTerm|null  $period  un periodo en particular (que ya haya empezado); null: el que cubre hoy
     * @param  bool  $skipNoData  si la API no tiene datos de ese periodo, devuelve un SyncLog con NO_DATA sin guardarlo (para recorrerlos todos)
     */
    public function run(?Student $only = null, bool $dryRun = false, ?AcademicTerm $period = null, bool $skipNoData = false): SyncLog
    {
        return $this->attempt($only, $dryRun, $period, $skipNoData)[0];
    }

    /** @return array{0: SyncLog, 1: SyncException|null} la corrida y, si falló por hablar con la API, de qué clase */
    private function attempt(?Student $only, bool $dryRun, ?AcademicTerm $period, bool $skipNoData): array
    {
        $failure = null;
        $consumed = [];
        $term = $period ?? $this->targetTerm();
        $log = new SyncLog(['fuente' => self::SOURCE, 'term_id' => $term?->id, 'ejecutado_en' => now()]);

        try {
            if (! $term) {
                throw new SyncException('no_term', 'No hay un periodo académico que cubra la fecha de hoy: créelo en «Catálogos» antes de sincronizar.');
            }

            if ($period) {
                $this->assertCanAskFor($period);
            }

            [$written, $state, $message, $consumed] = $this->process($this->api->snapshot($term), $term, $only, $dryRun, $period !== null);
        } catch (SyncException $e) {
            if ($skipNoData && in_array($e->kind, ['empty', 'not_found'], true)) {
                return [$log->forceFill(['registros' => 0, 'estado' => self::NO_DATA, 'mensaje_error' => $e->getMessage()]), null];
            }

            $failure = $e;
            [$written, $state, $message] = [0, 'error', $e->getMessage()];
        } catch (Throwable $e) {
            // Cualquier otro fallo (la base, la memoria, una corrida que se cruza con otra) también deja su registro; el detalle técnico va al
            // registro de la aplicación y no a la pantalla.
            report($e);
            [$written, $state, $message] = [0, 'error', 'Error inesperado durante la sincronización; el detalle quedó en el registro de la aplicación.'];
        }

        $log->registros = $written;
        $log->estado = $state;
        $log->mensaje_error = $message;

        if (! $dryRun) {
            DB::transaction(function () use ($log, $consumed, $only) {
                $log->save();
                $this->keep($log, $consumed, $only);
            });
        }

        return [$log, $failure];
    }

    /**
     * Guarda lo que la API entregó en esta corrida (una fila por documento) para mostrarlo en la pantalla de Sincronizaciones.
     *
     * @param  list<array<string, mixed>>  $consumed
     */
    private function keep(SyncLog $log, array $consumed, ?Student $only = null): void
    {
        foreach (array_chunk($consumed, 500) as $chunk) {
            SyncLogRow::insert(array_map(fn (array $row) => ['sync_log_id' => $log->id] + $row, $chunk));
        }

        // Una corrida de un solo estudiante guarda una fila: no debe borrar el detalle de las corridas de todos los estudiantes.
        if ($consumed !== [] && $only === null) {
            $this->prune($log);
        }
    }

    /**
     * Borra el detalle (`sync_log_rows`) de las corridas del mismo periodo que tienen más de `program.sync_detail_days` días, para que la tabla no
     * crezca sin límite (cada corrida guarda una fila por documento de la API). Solo se poda cuando una corrida NUEVA guarda datos: una racha de
     * errores (la API caída varias noches) no deja filas y por eso nunca borra el último detalle bueno. El registro de la corrida (`sync_logs`) no se toca.
     */
    private function prune(SyncLog $log): void
    {
        if ($log->term_id === null) {
            return;
        }

        $limit = now()->subDays(max(1, (int) config('program.sync_detail_days')));

        SyncLogRow::whereIn('sync_log_id', SyncLog::where('term_id', $log->term_id)->where('id', '!=', $log->id)->where('ejecutado_en', '<', $limit)->select('id'))->delete();
    }

    /**
     * Sincroniza todos los periodos que ya empezaron, del más antiguo al de hoy, uno por consulta a la API. Un periodo que la API no
     * tiene no cuenta como error (queda con estado NO_DATA y sin guardar); si uno falla de verdad, los demás siguen.
     *
     * @return list<SyncLog> uno por periodo
     */
    public function runAll(?Student $only = null, bool $dryRun = false): array
    {
        try {
            $this->api->ensureConfigured();

            if (! $this->api->usesPeriod()) {
                throw new SyncException('no_period', self::NO_PERIOD_MESSAGE);
            }

            $terms = AcademicTerm::query()->whereDate('fecha_inicio', '<=', today())->orderBy('fecha_inicio')->get();

            if ($terms->isEmpty()) {
                throw new SyncException('no_term', 'No hay un periodo académico que ya haya empezado: créelo en «Catálogos» antes de sincronizar.');
            }
        } catch (SyncException $e) {
            $log = new SyncLog(['fuente' => self::SOURCE, 'estado' => 'error', 'registros' => 0, 'mensaje_error' => $e->getMessage(), 'ejecutado_en' => now()]);
            $dryRun || $log->save();

            return [$log];
        }

        $logs = [];

        foreach ($terms as $term) {
            [$log, $failure] = $this->attempt($only, $dryRun, $term, skipNoData: true);
            $logs[] = $log;

            // Sin conexión o con credenciales rechazadas, los demás periodos fallarían igual: se queda en un solo error.
            if (in_array($failure?->kind, self::STOPS_ALL, true)) {
                break;
            }
        }

        return $logs;
    }

    /** @throws SyncException */
    private function assertCanAskFor(AcademicTerm $period): void
    {
        $this->api->ensureConfigured();

        if (! $this->api->usesPeriod()) {
            throw new SyncException('no_period', self::NO_PERIOD_MESSAGE);
        }

        if ($period->fecha_inicio->gt(today())) {
            throw new SyncException('future', "El periodo {$period->codigo} no ha empezado: la API aún no tiene su historia.");
        }
    }

    /**
     * @param  bool  $explicit  el periodo lo eligió una persona (no es «el de hoy»): se esperan solo los estudiantes que ya habían
     *                          ingresado en él y no se avisa de que ya terminó, que es justo lo que se quiso
     * @return array{0: int, 1: string, 2: string, 3: list<array<string, mixed>>} registros creados o cambiados, estado, mensaje y las filas
     *                                                                            que entregó la API con lo que se hizo con cada una
     */
    private function process(array $rows, AcademicTerm $term, ?Student $only, bool $dryRun, bool $explicit = false): array
    {
        [$byDocument, $duplicates, $withoutDocument] = $this->indexRows($rows);
        $students = $this->students($only, $explicit ? $term : null);
        $closed = $term->fecha_fin->lt(today());

        $written = $matched = 0;
        $issues = [];
        $missing = [];
        $outcome = [];   // por documento de la API: [resultado, mensaje, id del estudiante]

        foreach ($students as $student) {
            $row = $byDocument[self::normalize($student->documento)] ?? null;

            if ($row === null) {
                $missing[] = $student->documento;

                continue;
            }

            $matched++;

            if (isset($duplicates[self::normalize($student->documento)])) {
                $issues[] = "Documento {$student->documento}: aparece más de una vez en la API; se usó la primera fila.";
            }

            $validator = $this->validator($row);
            if ($validator->fails()) {
                $issues[] = "Documento {$student->documento}: ".lcfirst($validator->errors()->first());
                $outcome[self::normalize($student->documento)] = ['rechazado', ucfirst($validator->errors()->first()), $student->id];

                continue;
            }

            $result = $this->apply($student, $this->values($validator->validated()), $term, $closed, $dryRun);
            $written += in_array($result, ['creado', 'actualizado'], true) ? 1 : 0;
            $outcome[self::normalize($student->documento)] = [$result, $result === 'cerrado' ? 'Periodo cerrado: lo que ya tenía no se modifica.' : null, $student->id];
        }

        foreach (array_slice($missing, 0, self::MAX_LISTED_ISSUES) as $document) {
            $issues[] = "Documento {$document}: no aparece en la API institucional.";
        }
        if (count($missing) > self::MAX_LISTED_ISSUES) {
            $issues[] = '… y '.(count($missing) - self::MAX_LISTED_ISSUES).' estudiantes más del programa que no aparecen en la API.';
        }
        if ($withoutDocument > 0) {
            $issues[] = "{$withoutDocument} filas de la API no traen documento y se omitieron.";
        }

        $summary = sprintf(
            'API: %d estudiantes · Programa: %d · Coinciden: %d · Solo en la API: %d · Solo en el programa: %d',
            count($byDocument), $students->count(), $matched, $only ? 0 : $this->apiOnly($byDocument), count($missing),
        );

        // Periodo ya terminado y ninguno por venir: la foto de hoy no tiene dónde ir y lo cerrado no se toca. Durante unas vacaciones,
        // con el siguiente periodo ya creado, es lo normal y no se avisa.
        if (! $explicit && $closed && ! AcademicTerm::query()->whereDate('fecha_inicio', '>', today())->exists()) {
            $issues[] = "El periodo {$term->codigo} terminó el {$term->fecha_fin->format('d/m/Y')} y no hay uno vigente ni próximo: cree el siguiente en «Catálogos» para que la historia se siga actualizando.";
        }

        $state = match (true) {
            $students->isNotEmpty() && $matched === 0 => 'error',
            $issues !== [] => 'parcial',
            default => 'ok',
        };

        if ($state === 'error') {
            $issues = ['Ningún documento de la API coincide con los estudiantes del programa: revise que estén cargados («Cargas desde Excel») y que el documento sea el mismo.', ...$issues];
        }

        return [$written, $state, $this->message($summary, $issues), $this->consumedRows($byDocument, $outcome, $only)];
    }

    /**
     * Las filas que entregó la API, en el orden en que llegaron, con lo que se hizo con cada una. Las de quien no se sincronizó (egresado, o
     * que ingresó después del periodo) se marcan «omitido» y las de quien no está en el programa, «solo_api». Nunca llevan el nombre.
     *
     * @param  array<string, array<string, mixed>>  $byDocument
     * @param  array<string, array{0: string, 1: string|null, 2: int}>  $outcome
     * @return list<array<string, mixed>>
     */
    private function consumedRows(array $byDocument, array $outcome, ?Student $only): array
    {
        $others = $only || count($outcome) === count($byDocument)
            ? collect()
            : Student::query()->get(['id', 'documento', 'estado', 'cohorte'])->keyBy(fn (Student $student) => self::normalize($student->documento));

        $consumed = [];

        foreach ($byDocument as $document => $row) {
            if (! isset($outcome[$document])) {
                if ($only) {
                    continue;
                }

                $known = $others->get($document);
                $outcome[$document] = match (true) {
                    $known === null => ['solo_api', null, null],
                    $known->estado === 'egresado' => ['omitido', 'Egresado: ya no se sincroniza.', $known->id],
                    default => ['omitido', "Ingresó después de este periodo (cohorte {$known->cohorte}).", $known->id],
                };
            }

            [$result, $message, $studentId] = $outcome[$document];
            $consumed[] = [
                'documento' => Str::limit($document, 40, ''),
                'student_id' => $studentId,
                'papa' => self::raw($row, 'PAPA'),
                'promedio_periodo' => self::raw($row, 'PROMEDIO_ACTUAL'),
                'cupo_creditos' => self::raw($row, 'CUPO_CREDITOS'),
                'porcentaje_avance' => self::raw($row, 'PORCENTAJE_AVANCE'),
                'numero_matricula' => self::raw($row, 'CANTIDAD_MATRICULAS'),
                'resultado' => $result,
                'mensaje' => $message === null ? null : Str::limit($message, 250),
            ];
        }

        return $consumed;
    }

    /** El valor tal como llegó (texto), o null si no vino o vino vacío. */
    private static function raw(array $row, string $key): ?string
    {
        $value = $row[$key] ?? null;

        return is_scalar($value) && trim((string) $value) !== '' ? Str::limit(trim((string) $value), 40, '') : null;
    }

    /**
     * Indexa las filas de la API por documento normalizado.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{0: array<string, array<string, mixed>>, 1: array<string, true>, 2: int} filas por documento, documentos repetidos y filas sin documento
     */
    private function indexRows(array $rows): array
    {
        $byDocument = $duplicates = [];
        $withoutDocument = 0;

        foreach ($rows as $row) {
            $document = self::normalize($row['DOCUMENTO'] ?? null);

            if ($document === '') {
                $withoutDocument++;

                continue;
            }

            if (isset($byDocument[$document])) {
                $duplicates[$document] = true;

                continue;
            }

            $byDocument[$document] = $row;
        }

        return [$byDocument, $duplicates, $withoutDocument];
    }

    /**
     * Documentos de la API que no son de ningún estudiante del programa. Los egresados no se sincronizan, pero SÍ son del programa:
     * no cuentan como «solo en la API» (antes sí, y el resumen sugería cargar a estudiantes que ya estaban cargados).
     *
     * @param  array<string, array<string, mixed>>  $byDocument
     */
    private function apiOnly(array $byDocument): int
    {
        $known = Student::query()->pluck('documento')->mapWithKeys(fn ($document) => [self::normalize($document) => true]);

        return count(array_diff_key($byDocument, $known->all()));
    }

    /** La API puede mandar el documento como número o como texto en cualquier formato: ver Document::normalize(). */
    public static function normalize(mixed $document): string
    {
        return Document::normalize($document);
    }

    /** El periodo que cubre hoy; entre dos periodos, el último que ya empezó. */
    private function targetTerm(): ?AcademicTerm
    {
        return AcademicTerm::query()->whereDate('fecha_inicio', '<=', today())->orderByDesc('fecha_inicio')->first();
    }

    /**
     * @param  AcademicTerm|null  $enteredBy  solo quienes ya habían ingresado en ese periodo (su cohorte no es posterior)
     * @return Collection<int, Student>
     */
    private function students(?Student $only, ?AcademicTerm $enteredBy = null): Collection
    {
        if ($only) {
            return collect([$only]);
        }

        return Student::query()->whereIn('estado', self::SYNCED_STATES)
            ->when($enteredBy, fn ($query) => $query->where('cohorte', '<=', $enteredBy->codigo))
            ->orderBy('id')->get();
    }

    /**
     * Crea el registro del periodo o refresca el existente. Devuelve lo que hizo: creado, actualizado, sin_cambios, o cerrado (el periodo
     * ya terminó y su registro no se toca).
     *
     * @param  array<string, mixed>  $values
     */
    private function apply(Student $student, array $values, AcademicTerm $term, bool $closed, bool $dryRun): string
    {
        $record = AcademicRecord::where('student_id', $student->id)->where('term_id', $term->id)->first();

        if ($record === null) {
            if (! $dryRun) {
                $record = AcademicRecord::create(['student_id' => $student->id, 'term_id' => $term->id, 'sincronizado_en' => now()] + $values);
                $this->audit($record, [], $values);
            }

            return 'creado';
        }

        // Un periodo cerrado es historia: no se toca, aunque la API diga otra cosa.
        if ($closed) {
            return 'cerrado';
        }

        $record->fill($values);
        $dirty = $record->getDirty();

        if ($dirty === []) {
            return 'sin_cambios';
        }

        if (! $dryRun) {
            $old = array_map(fn ($value) => $value instanceof \DateTimeInterface ? $value->format('Y-m-d H:i:s') : $value, array_intersect_key($record->getOriginal(), $dirty));
            DB::transaction(function () use ($record, $old, $dirty) {
                $record->forceFill(['sincronizado_en' => now()])->save();
                $this->audit($record, $old, $dirty);
            });
        }

        return 'actualizado';
    }

    /** @param  array<string, mixed>  $row */
    private function validator(array $row): ValidatorContract
    {
        // El servicio entrega los números como texto («3.85»); se acepta también la coma decimal.
        $data = [
            'papa' => $this->number($row['PAPA'] ?? null),
            'promedio_periodo' => $this->number($row['PROMEDIO_ACTUAL'] ?? null),
            'cupo_creditos' => $this->number($row['CUPO_CREDITOS'] ?? null),
            'porcentaje_avance' => $this->number($row['PORCENTAJE_AVANCE'] ?? null),
            'numero_matricula' => $this->number($row['CANTIDAD_MATRICULAS'] ?? null),
        ];

        return Validator::make($data, [
            'papa' => ['required', 'numeric', 'between:0,5'],
            'promedio_periodo' => ['nullable', 'numeric', 'between:0,5'],
            'cupo_creditos' => ['nullable', 'integer', 'between:0,60'],
            'porcentaje_avance' => ['required', 'numeric', 'between:0,100'],
            'numero_matricula' => ['nullable', 'integer', 'between:0,40'],
        ], [
            'required' => 'falta :attribute.',
            'numeric' => ':attribute debe ser un número.',
            'integer' => ':attribute debe ser un número entero.',
            'between' => ':attribute está fuera de rango (:min a :max).',
        ], [
            'papa' => 'el PAPA', 'promedio_periodo' => 'el promedio actual', 'cupo_creditos' => 'el cupo de créditos',
            'porcentaje_avance' => 'el porcentaje de avance', 'numero_matricula' => 'el número de matrículas',
        ]);
    }

    private function number(mixed $value): mixed
    {
        return is_string($value) ? (($trimmed = trim(str_replace(',', '.', $value))) === '' ? null : $trimmed) : $value;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function values(array $data): array
    {
        $advance = round((float) $data['porcentaje_avance'], 2);

        return [
            'papa' => round((float) $data['papa'], 2),
            'promedio_periodo' => isset($data['promedio_periodo']) ? round((float) $data['promedio_periodo'], 2) : null,
            'cupo_creditos' => isset($data['cupo_creditos']) ? (int) $data['cupo_creditos'] : null,
            // La API no entrega los créditos cursados: se derivan del avance y del total del plan (config/program.php).
            'creditos_cursados' => (int) round($advance / 100 * (int) config('program.total_credits')),
            'porcentaje_avance' => $advance,
            'numero_matricula' => isset($data['numero_matricula']) ? (int) $data['numero_matricula'] : null,
        ];
    }

    /** La sincronización la hace el sistema, no una persona: el autor queda vacío («Sistema» en la bitácora). */
    private function audit(AcademicRecord $record, array $old, array $new): void
    {
        AuditLog::create([
            'user_id' => null,
            'auditable_type' => $record->getMorphClass(),
            'auditable_id' => $record->getKey(),
            'accion' => 'historia_academica_sincronizada',
            'valores_anteriores' => $old,
            'valores_nuevos' => $new,
        ]);
    }

    /** @param  list<string>  $issues */
    private function message(string $summary, array $issues): string
    {
        $listed = array_map(fn (string $issue) => Str::limit($issue, 220), array_slice($issues, 0, self::MAX_LISTED_ISSUES + 4));
        $rest = count($issues) - count($listed);

        return implode("\n", [$summary, ...$listed]).($rest > 0 ? "\n… y {$rest} más." : '');
    }
}
