<?php

namespace App\Services\Sync;

use App\Models\AcademicRecord;
use App\Models\AcademicTerm;
use App\Models\AuditLog;
use App\Models\Student;
use App\Models\SyncLog;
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
 * La API no trae periodo: es una foto de HOY. Se guarda en el periodo que cubre la fecha de hoy (o, entre dos periodos, en el último
 * que empezó). Un periodo cerrado no se modifica si ya tiene registro. La API entrega a todos los estudiantes de una vez, así que se
 * cruza por documento con los del programa: los que solo están en la API NO se crean (para eso está «Cargas desde Excel») y se
 * informan los que cuadran y los que no. Es idempotente: volver a correrla no cambia nada si la API no cambió. Cada corrida deja su
 * registro en `sync_logs` con fecha, estado y mensaje. Nunca se guardan ni se registran nombres: solo los valores académicos.
 */
class AcademicSync
{
    public const SOURCE = 'api institucional';

    /** Estados de estudiante que se sincronizan; los egresados ya no cambian. */
    private const SYNCED_STATES = ['activo', 'en_riesgo', 'intercambio'];

    private const MAX_LISTED_ISSUES = 10;

    public function __construct(private readonly InstitutionalApiClient $api) {}

    /**
     * @param  Student|null  $only  un solo estudiante (aunque sea egresado); null: todos los vigentes
     * @param  bool  $dryRun  consulta la API y calcula el resultado sin guardar nada (el SyncLog devuelto no se persiste)
     */
    public function run(?Student $only = null, bool $dryRun = false): SyncLog
    {
        $term = $this->targetTerm();
        $log = new SyncLog(['fuente' => self::SOURCE, 'term_id' => $term?->id, 'ejecutado_en' => now()]);

        try {
            if (! $term) {
                throw new SyncException('no_term', 'No hay un periodo académico que cubra la fecha de hoy: créelo en «Catálogos» antes de sincronizar.');
            }

            [$written, $state, $message] = $this->process($this->api->snapshot(), $term, $only, $dryRun);
        } catch (SyncException $e) {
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
            $log->save();
        }

        return $log;
    }

    /** @return array{0: int, 1: string, 2: string} registros creados o cambiados, estado y mensaje */
    private function process(array $rows, AcademicTerm $term, ?Student $only, bool $dryRun): array
    {
        [$byDocument, $duplicates, $withoutDocument] = $this->indexRows($rows);
        $students = $this->students($only);
        $closed = $term->fecha_fin->lt(today());

        $written = $matched = 0;
        $issues = [];
        $missing = [];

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

                continue;
            }

            $written += $this->apply($student, $this->values($validator->validated()), $term, $closed, $dryRun) ? 1 : 0;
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
        if ($closed && ! AcademicTerm::query()->whereDate('fecha_inicio', '>', today())->exists()) {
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

        return [$written, $state, $this->message($summary, $issues)];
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

    /** @return Collection<int, Student> */
    private function students(?Student $only): Collection
    {
        if ($only) {
            return collect([$only]);
        }

        return Student::query()->whereIn('estado', self::SYNCED_STATES)->orderBy('id')->get();
    }

    /**
     * Crea el registro del periodo o refresca el existente. Devuelve true si creó o cambió algo.
     *
     * @param  array<string, mixed>  $values
     */
    private function apply(Student $student, array $values, AcademicTerm $term, bool $closed, bool $dryRun): bool
    {
        $record = AcademicRecord::where('student_id', $student->id)->where('term_id', $term->id)->first();

        if ($record === null) {
            if (! $dryRun) {
                $record = AcademicRecord::create(['student_id' => $student->id, 'term_id' => $term->id, 'sincronizado_en' => now()] + $values);
                $this->audit($record, [], $values);
            }

            return true;
        }

        // Un periodo cerrado es historia: no se toca, aunque la API diga otra cosa.
        if ($closed) {
            return false;
        }

        $record->fill($values);
        $dirty = $record->getDirty();

        if ($dirty === []) {
            return false;
        }

        if (! $dryRun) {
            $old = array_map(fn ($value) => $value instanceof \DateTimeInterface ? $value->format('Y-m-d H:i:s') : $value, array_intersect_key($record->getOriginal(), $dirty));
            DB::transaction(function () use ($record, $old, $dirty) {
                $record->forceFill(['sincronizado_en' => now()])->save();
                $this->audit($record, $old, $dirty);
            });
        }

        return true;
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
