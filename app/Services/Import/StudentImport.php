<?php

namespace App\Services\Import;

use App\Enums\Role;
use App\Models\AcademicRecord;
use App\Models\AcademicTerm;
use App\Models\Student;
use App\Models\User;
use App\Support\AcademicValues;
use App\Support\AlertRules;
use App\Support\Audit;
use App\Support\Document;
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
 * También acepta la exportación de estudiantes del SIA tal cual («EstudiantesActivos.xlsx»): el nombre en NOMBRE_LEGAL y los
 * apellidos, el código en EXPEDIENTE, la cohorte como «2024-1S» y el estado según MATRICULADO, CAUSA_BLOQUEO y el PAPA. Si la fila
 * trae PAPA y avance, guarda la historia académica del periodo (PERIODO o, si no viene, el vigente), que es lo que leen el panel,
 * los indicadores y las alertas; al terminar el archivo se evalúan las alertas tempranas.
 */
class StudentImport implements ImportType
{
    public const STATES = ['activo', 'en_riesgo', 'intercambio', 'egresado'];

    /** Documento/código/correo ya vistos en este archivo => fila donde aparecieron. */
    private array $seen = ['documento' => [], 'codigo' => [], 'correo' => []];

    /** @var array<string, int>|null id de cada estudiante por documento canónico; se carga una vez por archivo */
    private ?array $students = null;

    /** @var array<string, AcademicTerm|null> periodos ya buscados por código */
    private array $terms = [];

    /** Registros de historia académica creados o cambiados, por código de periodo. */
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
            'nombre' => ['required' => true, 'example' => 'Laura Gómez Pardo', 'help' => 'Nombre completo.', 'aliases' => ['nombre_completo', 'nombres', 'nombre_legal']],
            'correo' => ['required' => true, 'example' => 'laura.gomez@unal.edu.co', 'help' => 'Correo institucional, único.', 'aliases' => ['correo_institucional', 'correo_electronico', 'email']],
            'cohorte' => ['required' => true, 'example' => '2026-1', 'help' => 'AAAA-1 o AAAA-2 (también 2026-1S). Formato de texto.', 'aliases' => ['convocatoria']],
            'estado' => ['required' => false, 'example' => 'activo', 'help' => 'activo, en_riesgo, intercambio o egresado. Vacío: activo.'],
            'fecha_ingreso' => ['required' => false, 'example' => '2026-02-03', 'help' => 'AAAA-MM-DD. Vacío: se deriva de la cohorte.', 'aliases' => ['fecha_de_ingreso']],
            'telefono' => ['required' => false, 'example' => '3001234567', 'help' => 'Opcional.', 'aliases' => ['celular']],
            'ciudad' => ['required' => false, 'example' => 'Manizales', 'help' => 'Opcional.'],
            'direccion' => ['required' => false, 'example' => 'Calle 50 # 25-10', 'help' => 'Opcional.'],
            'periodo' => ['required' => false, 'example' => '2026-1', 'help' => 'Periodo de la historia académica: AAAA-1 o AAAA-2 (también 2026-1S). Vacío: el periodo vigente.'],
            'papa' => ['required' => false, 'example' => '3.85', 'help' => 'PAPA, de 0 a 5. Si viene junto con el avance, se guarda la historia académica del periodo.'],
            'promedio' => ['required' => false, 'example' => '4.10', 'help' => 'Promedio del periodo, de 0 a 5. Opcional.', 'aliases' => ['prom_academico_actual', 'promedio_actual', 'promedio_periodo']],
            'avance' => ['required' => false, 'example' => '60', 'help' => 'Porcentaje de avance en el plan, de 0 a 100.', 'aliases' => ['avance_carrera', 'porcentaje_avance']],
            'matriculas' => ['required' => false, 'example' => '6', 'help' => 'Número de matrículas. Opcional.', 'aliases' => ['cantidad_matriculas', 'numero_matricula', 'numero_de_matriculas']],
            // Solo para leer la exportación del SIA: no van en la plantilla.
            'apellido1' => ['required' => false, 'example' => '', 'help' => 'Primer apellido, si el nombre viene separado.', 'aliases' => ['apellido1_legal', 'primer_apellido'], 'template' => false],
            'apellido2' => ['required' => false, 'example' => '', 'help' => 'Segundo apellido, si el nombre viene separado.', 'aliases' => ['apellido2_legal', 'segundo_apellido'], 'template' => false],
            'matriculado' => ['required' => false, 'example' => '', 'help' => 'SI o NO. Sin matrícula, el estado es en_riesgo.', 'template' => false],
            'causa_bloqueo' => ['required' => false, 'example' => '', 'help' => 'Con una causa de bloqueo, el estado es en_riesgo.', 'template' => false],
        ];
    }

    public function import(array $row, int $line, Request $request): string
    {
        $row = $this->normalize($row);
        $this->validate($row);
        // Antes de escribir nada: si la historia académica no sirve, la fila completa se rechaza.
        $academic = $this->academic($row);
        $derived = $row['estado'] === null ? $this->derivedState($row, $academic) : null;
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

        if ($student) {
            $this->update($student, $row, $derived, $request);
        } else {
            $student = $this->create($row, $derived, $request);
        }

        if ($academic) {
            $this->storeRecord($student, $academic['term'], $academic['values'], $request);
        }

        $this->students[$row['documento']] = $student->id;

        return $id ? 'actualizada' : 'insertada';
    }

    /** Al terminar el archivo: con historia académica nueva, las alertas tempranas se evalúan de una vez (RF-37). */
    public function finish(Request $request): array
    {
        if ($this->recordsWritten === []) {
            return [];
        }

        $notes = [];
        foreach ($this->recordsWritten as $term => $count) {
            $notes[] = sprintf('Historia académica del periodo %s: %d %s.', $term, $count, $count === 1 ? 'registro' : 'registros');
        }

        $alerts = count(app(AlertRules::class)->run());
        $notes[] = match ($alerts) {
            0 => 'Ninguna alerta nueva.',
            1 => '1 alerta nueva.',
            default => "{$alerts} alertas nuevas.",
        };

        return $notes;
    }

    private function create(array $row, ?string $derived, Request $request): Student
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

        return $student;
    }

    private function update(Student $student, array $row, ?string $derived, Request $request): void
    {
        // El estado que se deduce de la matrícula y el PAPA no pisa un intercambio ni un egreso: esos los marca Coordinación.
        $state = $row['estado'] ?? ($derived !== null && in_array($student->estado, ['activo', 'en_riesgo'], true) ? $derived : null);

        // Una celda vacía deja el dato como estaba: la carga completa, no borra.
        // El documento también: si estaba guardado en otro formato («1.088.000.001») queda en la forma canónica.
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
    }

    /**
     * Historia académica de la fila, validada y con su periodo, o null si la fila no trae PAPA (un admitido que aún no tiene notas).
     *
     * @return array{term: AcademicTerm, values: array<string, mixed>}|null
     *
     * @throws RowRejected si los valores están fuera de rango o el periodo no existe
     */
    private function academic(array $row): ?array
    {
        if ($row['papa'] === null) {
            return null;
        }

        $validator = AcademicValues::validator([
            'papa' => $row['papa'], 'promedio_periodo' => $row['promedio'], 'porcentaje_avance' => $row['avance'], 'numero_matricula' => $row['matriculas'],
        ]);
        if ($validator->fails()) {
            throw RowRejected::fromValidator($validator);
        }

        return ['term' => $this->term($row['periodo']), 'values' => AcademicValues::values($validator->validated())];
    }

    /** El periodo indicado o, si la fila no lo trae, el que cubre hoy (entre dos periodos, el último que empezó). */
    private function term(?string $code): AcademicTerm
    {
        $key = $code ?? '';

        if (! array_key_exists($key, $this->terms)) {
            $this->terms[$key] = $code !== null
                ? AcademicTerm::where('codigo', $code)->first()
                : AcademicTerm::whereDate('fecha_inicio', '<=', today())->orderByDesc('fecha_inicio')->first();
        }

        return $this->terms[$key] ?? throw new RowRejected($code !== null
            ? "El periodo {$code} no existe: créelo en «Catálogos» antes de cargar."
            : 'No hay un periodo académico vigente: créelo en «Catálogos» o indique el periodo en la columna «periodo».');
    }

    /**
     * Estado según la matrícula del SIA: sin matrícula, con una causa de bloqueo o con el PAPA por debajo del mínimo, en riesgo.
     * Null si la fila no trae nada de eso.
     */
    private function derivedState(array $row, ?array $academic): ?string
    {
        if ($row['matriculado'] === null && $row['causa_bloqueo'] === null && $academic === null) {
            return null;
        }

        $lowPapa = $academic !== null && $academic['values']['papa'] < (float) config('program.papa_alert');

        return $row['matriculado'] === 'no' || $row['causa_bloqueo'] !== null || $lowPapa ? 'en_riesgo' : 'activo';
    }

    /** Crea o actualiza el registro del estudiante en el periodo: un solo registro por estudiante y periodo (RNF-08). */
    private function storeRecord(Student $student, AcademicTerm $term, array $values, Request $request): void
    {
        $record = AcademicRecord::where('student_id', $student->id)->where('term_id', $term->id)->first();

        if ($record === null) {
            $record = AcademicRecord::create(['student_id' => $student->id, 'term_id' => $term->id, 'sincronizado_en' => now()] + $values);
            Audit::log($request, $record, 'historia_academica_cargada', [], $values);
        } else {
            Audit::update($request, $record, $values, 'historia_academica_cargada');
        }

        $this->recordsWritten[$term->codigo] = ($this->recordsWritten[$term->codigo] ?? 0) + 1;
    }

    /** Lleva cada celda a su forma canónica: documento sin puntos ni espacios, correo en minúsculas, estado sin tildes y la fecha como AAAA-MM-DD. */
    private function normalize(array $row): array
    {
        $row['documento'] = isset($row['documento']) ? (Document::normalize($row['documento']) ?: null) : null;
        $row['nombre'] = self::fullName($row['nombre'] ?? null, $row['apellido1'] ?? null, $row['apellido2'] ?? null);
        $row['correo'] = isset($row['correo']) ? Str::lower($row['correo']) : null;
        $row['cohorte'] = isset($row['cohorte']) ? self::termCode($row['cohorte']) : null;
        $row['periodo'] = isset($row['periodo']) ? self::termCode($row['periodo']) : null;
        $row['matriculado'] = isset($row['matriculado']) ? SpreadsheetReader::normalize($row['matriculado']) : null;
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
            'periodo' => ['nullable', 'string', 'regex:/^\d{4}-[12]$/'],
            'matriculado' => ['nullable', Rule::in(['si', 'no'])],
            'causa_bloqueo' => ['nullable', 'string', 'max:255'],
        ], [
            'required' => 'Falta :attribute.',
            'max' => ':attribute es demasiado largo (máximo :max caracteres).',
            'email' => ':attribute no es un correo válido.',
            'documento.regex' => 'El documento solo puede tener letras y números (los puntos, espacios y guiones se ignoran).',
            'codigo.regex' => 'El código solo puede tener letras, números, puntos y guiones.',
            'cohorte.regex' => 'La cohorte debe tener el formato AAAA-1 o AAAA-2 (por ejemplo 2026-1).',
            'periodo.regex' => 'El periodo debe tener el formato AAAA-1 o AAAA-2 (por ejemplo 2026-1).',
            'matriculado.in' => 'La columna matriculado debe decir SI o NO.',
            'estado.in' => 'El estado debe ser activo, en_riesgo, intercambio o egresado.',
            'fecha_ingreso.date_format' => 'La fecha de ingreso debe tener el formato AAAA-MM-DD.',
            'telefono.regex' => 'El teléfono solo puede tener números, espacios y los símbolos + ( ) -.',
            'regex' => ':attribute no puede empezar por = ni @.',
        ], [
            'documento' => 'el documento', 'codigo' => 'el código', 'nombre' => 'el nombre', 'correo' => 'el correo',
            'cohorte' => 'la cohorte', 'estado' => 'el estado', 'fecha_ingreso' => 'la fecha de ingreso',
            'telefono' => 'el teléfono', 'ciudad' => 'la ciudad', 'direccion' => 'la dirección',
            'causa_bloqueo' => 'la causa de bloqueo',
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

    /** «2024-1S», «2024-1 S» o «2024-1» → «2024-1»: el SIA marca los semestres con una S. Lo que no se parece queda igual y lo rechaza la validación. */
    public static function termCode(string $value): string
    {
        $value = trim($value);

        return preg_match('/^(\d{4})\s*-\s*([12])\s*S?$/i', $value, $m) ? $m[1].'-'.$m[2] : $value;
    }

    /**
     * El nombre con los apellidos si vienen aparte (NOMBRE_LEGAL, APELLIDO1_LEGAL, APELLIDO2_LEGAL). Un nombre todo en mayúsculas,
     * como lo entrega el SIA, pasa a «Jorge Beltrán Arias», con las partículas («de», «del», «la») en minúscula.
     */
    private static function fullName(?string ...$parts): ?string
    {
        $name = trim(implode(' ', array_filter($parts, fn ($part) => $part !== null && trim($part) !== '')));

        if ($name === '') {
            return null;
        }

        if (mb_strtoupper($name) === $name && preg_match('/\p{Lu}/u', $name)) {
            $name = mb_convert_case(mb_strtolower($name), MB_CASE_TITLE);
            $name = (string) preg_replace_callback('/(?<=\s)(De|Del|La|Las|Los|Y)(?=\s)/u', fn ($m) => mb_strtolower($m[1]), $name);
        }

        return (string) preg_replace('/\s+/u', ' ', $name);
    }

    /** El primer semestre empieza en febrero y el segundo en agosto. */
    private static function entryDate(string $cohort): string
    {
        return substr($cohort, 0, 4).(str_ends_with($cohort, '-1') ? '-02-03' : '-08-03');
    }
}
