<?php

namespace App\Services\Import;

use App\Enums\Role;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Estudiantes: crea la cuenta y el registro del estudiante, o actualiza los datos si el código ya existe.
 * Las cuentas nuevas no tienen contraseña conocida: el estudiante la define con «¿Olvidó su contraseña?».
 */
class StudentImport extends ImportType
{
    public const STATES = ['activo', 'en_riesgo', 'intercambio', 'egresado'];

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
            'codigo' => 'Código del estudiante (solo números).',
            'documento' => 'Documento de identidad.',
            'nombre' => 'Apellidos y nombres, como en el sistema institucional.',
            'correo' => 'Correo institucional; con él inicia sesión.',
            'cohorte' => 'Año y semestre de ingreso, por ejemplo 2024-1.',
            'estado' => 'Opcional: activo, en_riesgo, intercambio o egresado. Por defecto, activo.',
            'fecha_ingreso' => 'Opcional: fecha de ingreso (dd/mm/aaaa).',
        ];
    }

    public function requiredColumns(): array
    {
        return ['codigo', 'documento', 'nombre', 'correo', 'cohorte'];
    }

    public function example(): array
    {
        return [[
            'codigo' => '2024101', 'documento' => '1053800123', 'nombre' => 'Arango López, María José',
            'correo' => 'mjarango@unal.edu.co', 'cohorte' => '2024-1', 'estado' => 'activo', 'fecha_ingreso' => '05/02/2024',
        ]];
    }

    protected function normalize(array $row): array
    {
        $estado = self::text($row['estado'] ?? null);

        return [
            'codigo' => self::text($row['codigo'] ?? null),
            'documento' => self::text($row['documento'] ?? null),
            'nombre' => self::text($row['nombre'] ?? null),
            'correo' => ($email = self::text($row['correo'] ?? null)) === null ? null : Str::lower($email),
            'cohorte' => self::text($row['cohorte'] ?? null),
            'estado' => $estado === null ? 'activo' : Str::of($estado)->lower()->replace([' ', '-'], '_')->toString(),
            'fecha_ingreso' => self::date($row['fecha_ingreso'] ?? null),
        ];
    }

    protected function rules(): array
    {
        return [
            'codigo' => ['required', 'regex:/^\d{5,12}$/'],
            'documento' => ['required', 'regex:/^[0-9A-Za-z]{5,20}$/'],
            'nombre' => ['required', 'string', 'max:255'],
            'correo' => ['required', 'email', 'max:255'],
            'cohorte' => ['required', 'regex:/^\d{4}-[12]$/'],
            'estado' => ['required', 'in:'.implode(',', self::STATES)],
            'fecha_ingreso' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    protected function messages(): array
    {
        return [
            'codigo.required' => 'Falta el código.',
            'codigo.regex' => 'El código debe tener entre 5 y 12 dígitos.',
            'documento.required' => 'Falta el documento.',
            'documento.regex' => 'El documento debe tener entre 5 y 20 letras o números, sin puntos ni espacios.',
            'nombre.required' => 'Falta el nombre.',
            'nombre.max' => 'El nombre supera los 255 caracteres.',
            'correo.required' => 'Falta el correo.',
            'correo.email' => 'El correo no es válido.',
            'correo.max' => 'El correo supera los 255 caracteres.',
            'cohorte.required' => 'Falta la cohorte.',
            'cohorte.regex' => 'La cohorte debe tener la forma 2024-1 o 2024-2.',
            'estado.in' => 'El estado debe ser activo, en_riesgo, intercambio o egresado.',
            'fecha_ingreso.date_format' => 'La fecha de ingreso debe tener la forma dd/mm/aaaa.',
        ];
    }

    protected function crossCheck(array $row, array &$seen): array
    {
        $errors = [];

        foreach (['codigo' => 'El código', 'documento' => 'El documento', 'correo' => 'El correo'] as $field => $name) {
            $key = $field.':'.Str::lower($row[$field]);
            if (isset($seen[$key])) {
                $errors[] = "{$name} {$row[$field]} está repetido en el archivo.";
            }
            $seen[$key] = true;
        }

        $existing = Student::where('codigo', $row['codigo'])->first();

        if (Student::where('documento', $row['documento'])->where('codigo', '!=', $row['codigo'])->exists()) {
            $errors[] = "El documento {$row['documento']} ya pertenece a otro estudiante.";
        }

        $owner = User::whereRaw('lower(email) = ?', [$row['correo']])->first();
        if ($owner && ($existing === null || $owner->id !== $existing->user_id)) {
            $errors[] = "El correo {$row['correo']} ya pertenece a otra cuenta.";
        }

        return $errors;
    }

    public function persist(array $row, Request $request): void
    {
        $student = Student::where('codigo', $row['codigo'])->first();
        $user = $student?->user;

        if ($user) {
            $user->update(['name' => $row['nombre'], 'email' => $row['correo']]);
        } else {
            $user = User::create([
                'name' => $row['nombre'],
                'email' => $row['correo'],
                'role' => Role::Estudiante,
                'active' => true,
                'password' => Str::random(40),
            ]);
        }

        Student::updateOrCreate(['codigo' => $row['codigo']], array_filter([
            'user_id' => $user->id,
            'documento' => $row['documento'],
            'cohorte' => $row['cohorte'],
            'estado' => $row['estado'],
            'fecha_ingreso' => $row['fecha_ingreso'],
        ], fn ($value) => $value !== null));
    }

    /** Acepta la fecha como número de serie de Excel, dd/mm/aaaa o aaaa-mm-dd; si no la entiende, la deja para que falle. */
    private static function date(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            return ExcelDate::excelToDateTimeObject($value)->format('Y-m-d');
        }

        $value = self::text($value);
        if ($value === null) {
            return null;
        }

        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $value, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }

        return $value;
    }
}
