<?php

namespace App\Support;

use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Support\Facades\Validator;

/**
 * Valores de la historia académica de un periodo (PAPA, promedio, cupo, avance y matrículas) tal como llegan de la API institucional
 * o de la exportación del SIA en Excel: mismas reglas y misma forma de guardarlos en `academic_records`.
 */
final class AcademicValues
{
    /**
     * @param  array{papa?: mixed, promedio_periodo?: mixed, cupo_creditos?: mixed, porcentaje_avance?: mixed, numero_matricula?: mixed}  $data
     */
    public static function validator(array $data): ValidatorContract
    {
        // Los números llegan como texto («3.85») o con coma decimal; vacío es «no vino».
        $data = array_map(self::number(...), $data + array_fill_keys(['papa', 'promedio_periodo', 'cupo_creditos', 'porcentaje_avance', 'numero_matricula'], null));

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

    /**
     * Columnas de `academic_records` a partir de los datos ya validados.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function values(array $data): array
    {
        $advance = round((float) $data['porcentaje_avance'], 2);

        return [
            'papa' => round((float) $data['papa'], 2),
            'promedio_periodo' => isset($data['promedio_periodo']) ? round((float) $data['promedio_periodo'], 2) : null,
            'cupo_creditos' => isset($data['cupo_creditos']) ? (int) $data['cupo_creditos'] : null,
            // Ninguna fuente entrega los créditos cursados: se derivan del avance y del total del plan (config/program.php).
            'creditos_cursados' => (int) round($advance / 100 * (int) config('program.total_credits')),
            'porcentaje_avance' => $advance,
            'numero_matricula' => isset($data['numero_matricula']) ? (int) $data['numero_matricula'] : null,
        ];
    }

    private static function number(mixed $value): mixed
    {
        return is_string($value) ? (($trimmed = trim(str_replace(',', '.', $value))) === '' ? null : $trimmed) : $value;
    }
}
