<?php

namespace App\Services\Import;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Un tipo de carga desde Excel (#27): qué columnas lleva la plantilla, cómo se valida cada fila y cómo se guarda.
 * Las columnas se reconocen por el encabezado de la fila 1 (sin tildes ni mayúsculas: «Código» = «codigo»).
 */
abstract class ImportType
{
    abstract public function key(): string;

    abstract public function label(): string;

    /** @return array<string, string> columna => descripción para la plantilla y la pantalla de carga */
    abstract public function columns(): array;

    /** @return list<string> columnas obligatorias en el encabezado */
    abstract public function requiredColumns(): array;

    /** @return list<array<string, string>> filas de ejemplo de la plantilla */
    abstract public function example(): array;

    abstract protected function rules(): array;

    abstract protected function messages(): array;

    /** Normaliza los valores de una fila antes de validarla (espacios, coma decimal, fechas de Excel). */
    abstract protected function normalize(array $row): array;

    /**
     * Comprobaciones que dependen de la base de datos o de las filas anteriores del mismo archivo.
     *
     * @param  array<string, true>  $seen  claves ya vistas en el archivo, para detectar duplicados
     * @return list<string>
     */
    abstract protected function crossCheck(array $row, array &$seen): array;

    /** Guarda una fila válida. Se llama dentro de una transacción. */
    abstract public function persist(array $row, Request $request): void;

    /**
     * @param  array<string, true>  $seen
     * @return array{data: array, errors: list<string>}
     */
    public function check(array $row, array &$seen): array
    {
        $data = $this->normalize($row);
        $validator = Validator::make($data, $this->rules(), $this->messages());

        if ($validator->fails()) {
            return ['data' => $data, 'errors' => $validator->errors()->all()];
        }

        return ['data' => $data, 'errors' => $this->crossCheck($data, $seen)];
    }

    protected static function text(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim(is_float($value) && floor($value) === $value ? (string) (int) $value : (string) $value);

        return $value === '' ? null : $value;
    }

    /** «3,45» → «3.45»; deja tal cual lo que no es texto numérico para que la validación lo rechace. */
    protected static function number(mixed $value): ?string
    {
        $value = self::text($value);

        return $value === null ? null : str_replace(',', '.', $value);
    }
}
