<?php

namespace App\Services\Import;

use App\Enums\Role;
use App\Models\AcademicRecord;
use App\Models\AcademicTerm;
use App\Models\Student;
use App\Models\User;
use App\Support\AlertRules;
use App\Support\Audit;
use App\Support\Document;
use App\Support\TermCode;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Throwable;

/**
 * RF-05: carga masiva de estudiantes. La llave es el documento: si ya existe se actualiza (cohorte, estado, contacto y los
 * datos de la cuenta) y si no se crea la cuenta con su registro de estudiante. Las cuentas nuevas nacen con una contraseña
 * aleatoria que nadie conoce: la persona entra con «¿Olvidó su contraseña?» (RF-04).
 *
 * Además de la plantilla, entiende el reporte institucional «Estudiantes activos» (mokup/EstudiantesActivos.xlsx) tal como se descarga:
 *  - EXPEDIENTE es el código; CONVOCATORIA, la cohorte (APERTURA como respaldo); CORREO, el correo.
 *  - El nombre viene partido (NOMBRE_LEGAL, APELLIDO1_LEGAL, APELLIDO2_LEGAL) y se junta en «Nombre Apellido1 Apellido2».
 *  - PAPA, PROM_ACADEMICO_ACTUAL, AVANCE_CARRERA y MATRICULAS crean el registro académico del periodo PERIODO si todavía no existe;
 *    el que ya existe NO se sobrescribe (lo actualiza la sincronización con la API). Es el mismo periodo donde la API guarda esa misma
 *    foto: si el PAPA fuera a PERIODO_PAPA (el semestre anterior), la API repetiría los valores en el siguiente y las alertas leerían
 *    «sin avance» en todo el programa; además el panel, que muestra el periodo más reciente con datos, no cambiaría con la carga.
 *  - Sin columna «estado», MATRICULADO, CAUSA_BLOQUEO y el PAPA lo deciden: sin matrícula, bloqueado o con PAPA bajo, en riesgo.
 *  - Las demás columnas (estrato, PBM, acceso, edad, sexo…) no tienen dónde guardarse en el programa: se ignoran.
 *
 * El documento se compara en su forma canónica (App\Support\Document): «1.088.000.001», 1088000001.0 o «CC 1088000001» son el mismo
 * estudiante. Al terminar el archivo, si se guardó historia académica, se evalúan las alertas tempranas (RF-37).
 */
class StudentImport implements ImportType
{
    public const STATES = ['activo', 'en_riesgo', 'intercambio', 'egresado'];

    /** Documento/código/correo ya vistos en este archivo => fila donde aparecieron. */
    private array $seen = ['documento' => [], 'codigo' => [], 'correo' => []];

    /** @var array<string, int>|null id de cada estudiante por documento canónico; se carga una vez por archivo */
    private ?array $students = null;

    /** Registros de historia académica creados, por código de periodo. */
    private array $recordsWritten = [];

    public function key(): string
    {
        return 'estudiantes';
    }

    public function label(): string
    {
        return 'Estudiantes';
    }

    public function columns(): array
    {
        return [
            'documento' => ['required' => true, 'example' => '1088999001', 'help' => 'Llave de la carga: si ya existe, se actualiza.', 'aliases' => ['cedula', 'numero_documento', 'documento_de_identidad']],
            'codigo' => ['required' => true, 'example' => '2026001', 'help' => 'Código institucional, único.', 'aliases' => ['codigo_estudiante', 'codigo_institucional', 'expediente']],
            'nombre' => ['required' => true, 'example' => 'Laura Gómez Pardo', 'help' => 'Nombre completo.', 'aliases' => ['nombre_completo', 'nombres'], 'parts' => ['nombre_legal', 'apellido1_legal', 'apellido2_legal']],
            'correo' => ['required' => true, 'example' => 'laura.gomez@unal.edu.co', 'help' => 'Correo institucional, único.', 'aliases' => ['correo_institucional', 'correo_electronico', 'email']],
            'cohorte' => ['required' => true, 'example' => '2026-1', 'help' => 'AAAA-1 o AAAA-2. Formato de texto.', 'aliases' => ['convocatoria', 'periodo_de_ingreso', 'periodo_ingreso']],
            'estado' => ['required' => false, 'example' => 'activo', 'help' => 'activo, en_riesgo, intercambio o egresado. Vacío: activo.'],
            'fecha_ingreso' => ['required' => false, 'example' => '2026-02-03', 'help' => 'AAAA-MM-DD. Vacío: se deriva de la cohorte.', 'aliases' => ['fecha_de_ingreso']],
            'telefono' => ['required' => false, 'example' => '3001234567', 'help' => 'Opcional.', 'aliases' => ['celular']],
            'ciudad' => ['required' => false, 'example' => 'Manizales', 'help' => 'Opcional.'],
            'direccion' => ['required' => false, 'example' => 'Calle 50 # 25-10', 'help' => 'Opcional.'],

            // Del reporte institucional: se leen si vienen y no van en la plantilla.
            'apertura' => ['required' => false, 'extra' => true, 'example' => '', 'help' => 'Respaldo de la cohorte cuando CONVOCATORIA no es un periodo.'],
            'cod_plan' => ['required' => false, 'extra' => true, 'example' => '', 'help' => 'Código del plan; se usa para filtrar (PROGRAM_PLAN_CODES).', 'aliases' => ['codigo_plan']],
            'papa' => ['required' => false, 'extra' => true, 'example' => '', 'help' => 'PAPA, de 0 a 5.'],
            'promedio_periodo' => ['required' => false, 'extra' => true, 'example' => '', 'help' => 'Promedio del periodo, de 0 a 5.', 'aliases' => ['prom_academico_actual', 'promedio_actual', 'promedio_academico_actual']],
            'porcentaje_avance' => ['required' => false, 'extra' => true, 'example' => '', 'help' => 'Avance de la carrera, de 0 a 100.', 'aliases' => ['avance_carrera', 'avance']],
            'numero_matricula' => ['required' => false, 'extra' => true, 'example' => '', 'help' => 'Número de matrículas.', 'aliases' => ['matriculas', 'cantidad_matriculas', 'numero_de_matriculas']],
            'periodo' => ['required' => false, 'extra' => true, 'example' => '', 'help' => 'Periodo del reporte: ahí se guarda la historia académica, como en la sincronización con la API.', 'aliases' => ['periodo_academico']],
            'matriculado' => ['required' => false, 'extra' => true, 'example' => '', 'help' => 'SI o NO. Sin matrícula, el estado es en_riesgo.'],
            'causa_bloqueo' => ['required' => false, 'extra' => true, 'example' => '', 'help' => 'Con una causa de bloqueo, el estado es en_riesgo.'],
        ];
    }

    public function import(array $row, int $line, Request $request): string
    {
        $row = $this->normalize($row);
        $this->validate($row);
        $this->rejectOtherPlans($row);
        $academic = $this->academicSnapshot($row);
        $derived = $row['estado'] === null ? $this->derivedState($row) : null;
        $this->rejectRepeats($row, $line);

        $this->students ??= Document::studentIndex();
        $id = $this->students[$row['documento']] ?? null;
        $student = $id ? Student::find($id) : null;

        $codeTaken = Student::where('codigo', $row['codigo'])->when($student, fn ($q) => $q->whereKeyNot($student->id))->exists();
        if ($codeTaken) {
            throw new RowRejected("El código {$row['codigo']} ya pertenece a otro estudiante.");
        }

        $emailTaken = User::where('email', $row['correo'])->when($student?->user_id, fn ($q, $id) => $q->whereKeyNot($id))->exists();
        if ($emailTaken) {
            throw new RowRejected("El correo {$row['correo']} ya pertenece a otra cuenta.");
        }

        $result = $student ? $this->update($student, $row, $derived, $request) : $this->create($row, $derived, $request);

        // Se consulta (no se usa la relación ya cargada, que puede estar desfasada).
        $student = Student::where('documento', $row['documento'])->firstOrFail();

        if ($academic !== null) {
            $this->saveAcademicRecord($student, $academic, $request);
        }

        $this->students[$row['documento']] = $student->id;

        return $result;
    }

    /** Al terminar el archivo: con historia académica nueva, las alertas tempranas se evalúan de una vez (RF-37). */
    public function finish(Request $request): array
    {
        if ($this->recordsWritten === []) {
            return [];
        }

        $notes = [];
        foreach ($this->recordsWritten as $term => $count) {
            $notes[] = sprintf('Historia académica del periodo %s: %d %s.', $term, $count, $count === 1 ? 'registro nuevo' : 'registros nuevos');
        }

        $alerts = count(app(AlertRules::class)->run());
        $notes[] = match ($alerts) {
            0 => 'Ninguna alerta nueva.',
            1 => '1 alerta nueva.',
            default => "{$alerts} alertas nuevas.",
        };

        return $notes;
    }

    /**
     * Estado según la matrícula del reporte: sin matrícula, con una causa de bloqueo o con el PAPA por debajo del mínimo, en riesgo.
     * Null si la fila no trae nada de eso.
     */
    private function derivedState(array $row): ?string
    {
        if ($row['matriculado'] === null && $row['causa_bloqueo'] === null && $row['papa'] === null) {
            return null;
        }

        $lowPapa = $row['papa'] !== null && (float) $row['papa'] < (float) config('program.papa_alert');

        return $row['matriculado'] === 'no' || $row['causa_bloqueo'] !== null || $lowPapa ? 'en_riesgo' : 'activo';
    }

    /** Con PROGRAM_PLAN_CODES definido solo se cargan los planes de la lista: el reporte puede traer a toda la facultad. */
    private function rejectOtherPlans(array $row): void
    {
        $plans = (array) config('program.import_plan_codes');

        if ($plans === []) {
            return;
        }

        if ($row['cod_plan'] === null) {
            throw new RowRejected('Falta el código del plan (COD_PLAN): esta instalación solo carga los planes '.implode(', ', $plans).'.');
        }

        // De otro plan: no es un error de la fila, simplemente no corresponde a este programa. Se omite (y se cuenta aparte) para que no tape los rechazos reales.
        if (! in_array($row['cod_plan'], $plans, true)) {
            throw new RowSkipped("El estudiante es de otro plan (COD_PLAN {$row['cod_plan']}); esta instalación solo carga los planes ".implode(', ', $plans).'.');
        }
    }

    /**
     * Datos académicos de la fila listos para guardar, o null si la fila no los trae. Sin PAPA no hay registro (la columna es obligatoria).
     * El periodo es el de PERIODO; sin él, el que cubre hoy (el mismo criterio de la sincronización con la API). Todo se valida aquí, antes de escribir nada.
     *
     * @return array{term: AcademicTerm, values: array<string, mixed>}|null
     */
    private function academicSnapshot(array $row): ?array
    {
        if ($row['papa'] === null) {
            return null;
        }

        if ($row['periodo'] !== null) {
            $code = TermCode::parse($row['periodo']) ?? throw new RowRejected("El periodo «{$row['periodo']}» no tiene el formato AAAA-1 o AAAA-2.");
            $term = AcademicTerm::where('codigo', $code)->first() ?? throw new RowRejected("El periodo {$code} no existe: créelo en «Catálogos» o corrija la fila.");

            // Un registro en un periodo futuro movería el «periodo actual» de toda la aplicación (AcademicTerm::current() toma el último con registros).
            if ($term->fecha_inicio->gt(today())) {
                throw new RowRejected("El periodo {$code} todavía no empieza (empieza el {$term->fecha_inicio->format('d/m/Y')}): el PAPA debe ser de un periodo ya iniciado.");
            }
        } else {
            $term = AcademicTerm::whereDate('fecha_inicio', '<=', today())->orderByDesc('fecha_inicio')->first()
                ?? throw new RowRejected('No hay un periodo vigente donde guardar el PAPA: indique PERIODO o cree el periodo en «Catálogos».');
        }

        $advance = $row['porcentaje_avance'] === null ? null : round((float) $row['porcentaje_avance'], 2);

        return ['term' => $term, 'values' => array_filter([
            'papa' => round((float) $row['papa'], 2),
            'promedio_periodo' => $row['promedio_periodo'] === null ? null : round((float) $row['promedio_periodo'], 2),
            'porcentaje_avance' => $advance,
            // El reporte no entrega los créditos cursados: se derivan del avance y del total del plan, igual que en la sincronización.
            'creditos_cursados' => $advance === null ? null : (int) round($advance / 100 * (int) config('program.total_credits')),
            'numero_matricula' => $row['numero_matricula'] === null ? null : (int) $row['numero_matricula'],
        ], fn ($value) => $value !== null)];
    }

    /** Crea el registro del periodo si no existe; si existe lo deja como está (la sincronización con la API es quien lo actualiza). */
    private function saveAcademicRecord(Student $student, array $academic, Request $request): void
    {
        $exists = AcademicRecord::where('student_id', $student->id)->where('term_id', $academic['term']->id)->exists();

        if ($exists) {
            return;
        }

        $record = AcademicRecord::create(['student_id' => $student->id, 'term_id' => $academic['term']->id] + $academic['values']);
        $this->recordsWritten[$academic['term']->codigo] = ($this->recordsWritten[$academic['term']->codigo] ?? 0) + 1;

        Audit::log($request, $record, 'historia_academica_cargada', [], $academic['values'] + ['periodo' => $academic['term']->codigo]);
    }

    private function create(array $row, ?string $derived, Request $request): string
    {
        $user = User::create([
            'name' => $row['nombre'],
            'email' => $row['correo'],
            'role' => Role::Estudiante,
            'password' => self::unusablePassword(),
            'active' => true,
        ]);

        $student = Student::create([
            'user_id' => $user->id,
            'codigo' => $row['codigo'],
            'documento' => $row['documento'],
            'cohorte' => $row['cohorte'],
            'estado' => $row['estado'] ?? $derived ?? 'activo',
            'fecha_ingreso' => $row['fecha_ingreso'] ?? self::entryDate($row['cohorte']),
            'telefono' => $row['telefono'],
            'direccion' => $row['direccion'],
            'ciudad' => $row['ciudad'],
        ]);

        Audit::log($request, $student, 'estudiante_creado_por_carga', [], array_filter([
            'codigo' => $student->codigo, 'documento' => $student->documento, 'cohorte' => $student->cohorte,
            'estado' => $student->estado, 'nombre' => $user->name, 'correo' => $user->email,
        ]));

        return 'insertada';
    }

    private function update(Student $student, array $row, ?string $derived, Request $request): string
    {
        // El estado que se deduce de la matrícula y el PAPA no pisa un intercambio ni un egreso: esos los marca Coordinación.
        $state = $row['estado'] ?? ($derived !== null && in_array($student->estado, ['activo', 'en_riesgo'], true) ? $derived : null);

        // Una celda vacía deja el dato como estaba: la carga completa, no borra. El documento guardado en otro formato
        // («1.088.000.001») queda en la forma canónica.
        $changes = array_filter([
            'documento' => $row['documento'],
            'codigo' => $row['codigo'],
            'cohorte' => $row['cohorte'],
            'estado' => $state,
            'fecha_ingreso' => $row['fecha_ingreso'],
            'telefono' => $row['telefono'],
            'direccion' => $row['direccion'],
            'ciudad' => $row['ciudad'],
        ], fn ($value) => $value !== null);

        Audit::update($request, $student, $changes, 'estudiante_actualizado_por_carga');

        if ($student->user) {
            Audit::update($request, $student->user, ['name' => $row['nombre'], 'email' => $row['correo']], 'estudiante_cuenta_actualizada_por_carga');
        } else {
            $user = User::create(['name' => $row['nombre'], 'email' => $row['correo'], 'role' => Role::Estudiante, 'password' => self::unusablePassword(), 'active' => true]);
            $student->forceFill(['user_id' => $user->id])->save();
        }

        return 'actualizada';
    }

    /** Lleva cada celda a su forma canónica: correo en minúsculas, estado sin tildes y la fecha como AAAA-MM-DD. */
    private function normalize(array $row): array
    {
        $row['documento'] = isset($row['documento']) ? (Document::normalize($row['documento']) ?: null) : null;
        $row['correo'] = isset($row['correo']) ? Str::lower($row['correo']) : null;
        $row['matriculado'] = isset($row['matriculado']) ? SpreadsheetReader::normalize($row['matriculado']) : null;
        $row['nombre'] = isset($row['nombre']) ? self::tidyName($row['nombre']) : null;
        // La cohorte: lo que diga CONVOCATORIA (o «cohorte»), leído como periodo; si no es un periodo, APERTURA. Si ninguno lo es, se deja
        // el texto original para que el rechazo diga qué se leyó.
        $row['cohorte'] = TermCode::parse($row['cohorte'] ?? null) ?? TermCode::parse($row['apertura'] ?? null) ?? ($row['cohorte'] ?? null);
        foreach (['papa', 'promedio_periodo', 'porcentaje_avance'] as $number) {
            $row[$number] = isset($row[$number]) ? self::number($row[$number]) : null;
        }
        $row['estado'] = isset($row['estado']) ? SpreadsheetReader::normalize($row['estado']) : null;
        $row['fecha_ingreso'] = isset($row['fecha_ingreso']) ? (self::parseDate($row['fecha_ingreso']) ?? $row['fecha_ingreso']) : null;

        return $row + array_fill_keys(array_keys($this->columns()), null);
    }

    private function validate(array $row): void
    {
        $text = fn () => ['regex:/^[^=@]/'];
        $validator = Validator::make($row, [
            'documento' => ['required', 'string', 'max:30', 'regex:/^[0-9A-Z]+$/'],
            'codigo' => ['required', 'string', 'max:30', 'regex:/^[0-9A-Za-z.-]+$/'],
            'nombre' => ['required', 'string', 'max:255', ...$text()],
            'correo' => ['required', 'string', 'email', 'max:255'],
            'cohorte' => ['required', 'string', 'regex:/^\d{4}-[12]$/'],
            'estado' => ['nullable', Rule::in(self::STATES)],
            'fecha_ingreso' => ['nullable', 'date_format:Y-m-d'],
            'telefono' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\s-]+$/'],
            'ciudad' => ['nullable', 'string', 'max:255', ...$text()],
            'direccion' => ['nullable', 'string', 'max:255', ...$text()],
            'cod_plan' => ['nullable', 'string', 'max:30', ...$text()],
            'papa' => ['nullable', 'numeric', 'between:0,5'],
            'promedio_periodo' => ['nullable', 'numeric', 'between:0,5'],
            'porcentaje_avance' => ['nullable', 'numeric', 'between:0,100'],
            'numero_matricula' => ['nullable', 'integer', 'between:0,40'],
            'matriculado' => ['nullable', Rule::in(['si', 'no'])],
            'causa_bloqueo' => ['nullable', 'string', 'max:255'],
        ], [
            'numeric' => ':attribute debe ser un número.',
            'integer' => ':attribute debe ser un número entero.',
            'between' => ':attribute debe estar entre :min y :max.',
            'required' => 'Falta :attribute.',
            'max' => ':attribute es demasiado largo (máximo :max caracteres).',
            'email' => ':attribute no es un correo válido.',
            'documento.regex' => 'El documento solo puede tener letras y números (los puntos, espacios y guiones se ignoran).',
            'matriculado.in' => 'La columna matriculado debe decir SI o NO.',
            'codigo.regex' => 'El código solo puede tener letras, números, puntos y guiones.',
            'cohorte.regex' => 'La cohorte debe tener el formato AAAA-1 o AAAA-2 (por ejemplo 2026-1).',
            'estado.in' => 'El estado debe ser activo, en_riesgo, intercambio o egresado.',
            'fecha_ingreso.date_format' => 'La fecha de ingreso debe tener el formato AAAA-MM-DD.',
            'telefono.regex' => 'El teléfono solo puede tener números, espacios y los símbolos + ( ) -.',
            'regex' => ':attribute no puede empezar por = ni @.',
        ], [
            'documento' => 'el documento', 'codigo' => 'el código', 'nombre' => 'el nombre', 'correo' => 'el correo',
            'cohorte' => 'la cohorte', 'estado' => 'el estado', 'fecha_ingreso' => 'la fecha de ingreso',
            'telefono' => 'el teléfono', 'ciudad' => 'la ciudad', 'direccion' => 'la dirección', 'cod_plan' => 'el código del plan',
            'papa' => 'el PAPA', 'promedio_periodo' => 'el promedio del periodo', 'porcentaje_avance' => 'el avance de la carrera',
            'numero_matricula' => 'el número de matrículas', 'causa_bloqueo' => 'la causa de bloqueo',
        ]);

        if ($validator->fails()) {
            throw RowRejected::fromValidator($validator);
        }
    }

    private function rejectRepeats(array $row, int $line): void
    {
        foreach (['documento' => 'El documento', 'codigo' => 'El código', 'correo' => 'El correo'] as $field => $label) {
            if (isset($this->seen[$field][$row[$field]])) {
                throw new RowRejected("{$label} {$row[$field]} ya aparece en la fila {$this->seen[$field][$row[$field]]} de este archivo.");
            }
        }

        foreach (['documento', 'codigo', 'correo'] as $field) {
            $this->seen[$field][$row[$field]] = $line;
        }
    }

    /**
     * El reporte trae los nombres en MAYÚSCULAS («JUAN SEBASTIAN»): se pasan a «Juan Sebastian», con «de», «del», «la», «las», «los», «y» y «e»
     * en minúscula salvo al principio. Un nombre que ya trae minúsculas se deja como está.
     */
    public static function tidyName(string $name): string
    {
        if ($name !== mb_strtoupper($name)) {
            return $name;
        }

        $title = (string) preg_replace_callback('/(^|[\s\'’\-])(\p{L})/u', fn (array $m) => $m[1].mb_strtoupper($m[2]), mb_strtolower($name));
        $words = explode(' ', $title);

        foreach ($words as $i => $word) {
            if ($i > 0 && in_array(mb_strtolower($word), ['de', 'del', 'la', 'las', 'los', 'y', 'e'], true)) {
                $words[$i] = mb_strtolower($word);
            }
        }

        return implode(' ', $words);
    }

    /** «3,85», «60,5 %» o «60.5» → «3.85», «60.5», «60.5». Lo que no es un número se devuelve igual para que la validación lo rechace. */
    private static function number(string $text): string
    {
        $clean = str_replace(',', '.', trim(str_replace('%', '', $text)));

        return is_numeric($clean) ? $clean : $text;
    }

    /** Excel entrega las fechas como número de serie; también se aceptan AAAA-MM-DD y DD/MM/AAAA. */
    public static function parseDate(string $value): ?string
    {
        try {
            if (is_numeric($value) && (float) $value > 20000 && (float) $value < 80000) {
                return Carbon::instance(Date::excelToDateTimeObject((float) $value))->format('Y-m-d');
            }

            foreach (['Y-m-d', 'd/m/Y'] as $format) {
                if (Carbon::hasFormat($value, $format)) {
                    $date = Carbon::createFromFormat($format, $value);
                    if ($date->format($format) === $value) {
                        return $date->format('Y-m-d');
                    }
                }
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    /**
     * Contraseña inicial de una cuenta cargada: 40 caracteres aleatorios que se descartan, así que nadie la conoce y la persona
     * entra con «¿Olvidó su contraseña?». Como no hay nada que adivinar, el costo alto de bcrypt no protege nada y sí cuesta
     * ~0,2 s por cuenta (unos 6 minutos en una carga de 2000 filas): se usa costo 4. El cast `hashed` no lo vuelve a hashear.
     */
    private static function unusablePassword(): string
    {
        return Hash::driver('bcrypt')->make(Str::random(40), ['rounds' => 4]);
    }

    /** El primer semestre empieza en febrero y el segundo en agosto. */
    private static function entryDate(string $cohort): string
    {
        return substr($cohort, 0, 4).(str_ends_with($cohort, '-1') ? '-02-03' : '-08-03');
    }
}
