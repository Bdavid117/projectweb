<?php

namespace App\Services\Import;

use App\Enums\Role;
use App\Models\Student;
use App\Models\User;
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
 */
class StudentImport implements ImportType
{
    public const STATES = ['activo', 'en_riesgo', 'intercambio', 'egresado'];

    /** Documento/código/correo ya vistos en este archivo => fila donde aparecieron. */
    private array $seen = ['documento' => [], 'codigo' => [], 'correo' => []];

    /** @var array<string, int>|null id de cada estudiante por documento canónico; se carga una vez por archivo */
    private ?array $students = null;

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
            'codigo' => ['required' => true, 'example' => '2026001', 'help' => 'Código institucional, único.', 'aliases' => ['codigo_estudiante', 'codigo_institucional']],
            'nombre' => ['required' => true, 'example' => 'Laura Gómez Pardo', 'help' => 'Nombre completo.', 'aliases' => ['nombre_completo', 'nombres']],
            'correo' => ['required' => true, 'example' => 'laura.gomez@unal.edu.co', 'help' => 'Correo institucional, único.', 'aliases' => ['correo_institucional', 'correo_electronico', 'email']],
            'cohorte' => ['required' => true, 'example' => '2026-1', 'help' => 'AAAA-1 o AAAA-2. Formato de texto.'],
            'estado' => ['required' => false, 'example' => 'activo', 'help' => 'activo, en_riesgo, intercambio o egresado. Vacío: activo.'],
            'fecha_ingreso' => ['required' => false, 'example' => '2026-02-03', 'help' => 'AAAA-MM-DD. Vacío: se deriva de la cohorte.', 'aliases' => ['fecha_de_ingreso']],
            'telefono' => ['required' => false, 'example' => '3001234567', 'help' => 'Opcional.', 'aliases' => ['celular']],
            'ciudad' => ['required' => false, 'example' => 'Manizales', 'help' => 'Opcional.'],
            'direccion' => ['required' => false, 'example' => 'Calle 50 # 25-10', 'help' => 'Opcional.'],
        ];
    }

    public function import(array $row, int $line, Request $request): string
    {
        $row = $this->normalize($row);
        $this->validate($row);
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
            return $this->update($student, $row, $request);
        }

        $result = $this->create($row, $request);
        $this->students[$row['documento']] = Student::where('documento', $row['documento'])->value('id');

        return $result;
    }

    private function create(array $row, Request $request): string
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
            'estado' => $row['estado'] ?? 'activo',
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

    private function update(Student $student, array $row, Request $request): string
    {
        // Una celda vacía deja el dato como estaba: la carga completa, no borra.
        // El documento también: si estaba guardado en otro formato («1.088.000.001») queda en la forma canónica.
        $changes = array_filter([
            'documento' => $row['documento'],
            'codigo' => $row['codigo'],
            'cohorte' => $row['cohorte'],
            'estado' => $row['estado'],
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

    /** Lleva cada celda a su forma canónica: documento sin puntos ni espacios, correo en minúsculas, estado sin tildes y la fecha como AAAA-MM-DD. */
    private function normalize(array $row): array
    {
        $row['documento'] = isset($row['documento']) ? (Document::normalize($row['documento']) ?: null) : null;
        $row['correo'] = isset($row['correo']) ? Str::lower($row['correo']) : null;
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
        ], [
            'required' => 'Falta :attribute.',
            'max' => ':attribute es demasiado largo (máximo :max caracteres).',
            'email' => ':attribute no es un correo válido.',
            'documento.regex' => 'El documento solo puede tener letras y números (los puntos, espacios y guiones se ignoran).',
            'codigo.regex' => 'El código solo puede tener letras, números, puntos y guiones.',
            'cohorte.regex' => 'La cohorte debe tener el formato AAAA-1 o AAAA-2 (por ejemplo 2026-1).',
            'estado.in' => 'El estado debe ser activo, en_riesgo, intercambio o egresado.',
            'fecha_ingreso.date_format' => 'La fecha de ingreso debe tener el formato AAAA-MM-DD.',
            'telefono.regex' => 'El teléfono solo puede tener números, espacios y los símbolos + ( ) -.',
            'regex' => ':attribute no puede empezar por = ni @.',
        ], [
            'documento' => 'el documento', 'codigo' => 'el código', 'nombre' => 'el nombre', 'correo' => 'el correo',
            'cohorte' => 'la cohorte', 'estado' => 'el estado', 'fecha_ingreso' => 'la fecha de ingreso',
            'telefono' => 'el teléfono', 'ciudad' => 'la ciudad', 'direccion' => 'la dirección',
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

    /** El primer semestre empieza en febrero y el segundo en agosto. */
    private static function entryDate(string $cohort): string
    {
        return substr($cohort, 0, 4).(str_ends_with($cohort, '-1') ? '-02-03' : '-08-03');
    }
}
