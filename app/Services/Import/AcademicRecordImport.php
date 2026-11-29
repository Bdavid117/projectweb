<?php

namespace App\Services\Import;

use App\Models\AcademicRecord;
use App\Models\AcademicTerm;
use App\Models\Student;
use Illuminate\Http\Request;

/** Historia académica: un registro por estudiante y periodo; si ya existe, se reemplazan sus valores. */
class AcademicRecordImport extends ImportType
{
    public function key(): string
    {
        return 'historia';
    }

    public function label(): string
    {
        return 'Historia académica';
    }

    public function columns(): array
    {
        return [
            'codigo' => 'Código de un estudiante ya registrado.',
            'periodo' => 'Periodo académico existente, por ejemplo 2026-2.',
            'papa' => 'PAPA entre 0 y 5, con hasta dos decimales.',
            'promedio_periodo' => 'Opcional: promedio del periodo entre 0 y 5.',
            'creditos_cursados' => 'Créditos aprobados acumulados.',
            'porcentaje_avance' => 'Avance en el plan de estudios, de 0 a 100.',
            'numero_matricula' => 'Opcional: número de matrícula.',
        ];
    }

    public function requiredColumns(): array
    {
        return ['codigo', 'periodo', 'papa', 'creditos_cursados', 'porcentaje_avance'];
    }

    public function example(): array
    {
        return [[
            'codigo' => '2020123', 'periodo' => '2026-2', 'papa' => '4,10', 'promedio_periodo' => '4,00',
            'creditos_cursados' => '115', 'porcentaje_avance' => '72', 'numero_matricula' => '7',
        ]];
    }

    protected function normalize(array $row): array
    {
        return [
            'codigo' => self::text($row['codigo'] ?? null),
            'periodo' => self::text($row['periodo'] ?? null),
            'papa' => self::number($row['papa'] ?? null),
            'promedio_periodo' => self::number($row['promedio_periodo'] ?? null),
            'creditos_cursados' => self::number($row['creditos_cursados'] ?? null),
            'porcentaje_avance' => self::number($row['porcentaje_avance'] ?? null),
            'numero_matricula' => self::number($row['numero_matricula'] ?? null),
        ];
    }

    protected function rules(): array
    {
        return [
            'codigo' => ['required', 'string', 'exists:students,codigo'],
            'periodo' => ['required', 'string', 'exists:academic_terms,codigo'],
            'papa' => ['required', 'numeric', 'between:0,5', 'decimal:0,2'],
            'promedio_periodo' => ['nullable', 'numeric', 'between:0,5', 'decimal:0,2'],
            'creditos_cursados' => ['required', 'integer', 'between:0,999'],
            'porcentaje_avance' => ['required', 'numeric', 'between:0,100', 'decimal:0,2'],
            'numero_matricula' => ['nullable', 'integer', 'between:1,99'],
        ];
    }

    protected function messages(): array
    {
        return [
            'codigo.required' => 'Falta el código.',
            'codigo.exists' => 'No hay ningún estudiante con ese código.',
            'periodo.required' => 'Falta el periodo.',
            'periodo.exists' => 'El periodo no existe; agréguelo antes en Catálogos.',
            'papa.required' => 'Falta el PAPA.',
            'papa.numeric' => 'El PAPA debe ser un número.',
            'papa.between' => 'El PAPA debe estar entre 0 y 5.',
            'papa.decimal' => 'El PAPA admite como máximo dos decimales.',
            'promedio_periodo.numeric' => 'El promedio del periodo debe ser un número.',
            'promedio_periodo.between' => 'El promedio del periodo debe estar entre 0 y 5.',
            'promedio_periodo.decimal' => 'El promedio del periodo admite como máximo dos decimales.',
            'creditos_cursados.required' => 'Faltan los créditos cursados.',
            'creditos_cursados.integer' => 'Los créditos cursados deben ser un número entero.',
            'creditos_cursados.between' => 'Los créditos cursados deben estar entre 0 y 999.',
            'porcentaje_avance.required' => 'Falta el porcentaje de avance.',
            'porcentaje_avance.numeric' => 'El porcentaje de avance debe ser un número.',
            'porcentaje_avance.between' => 'El porcentaje de avance debe estar entre 0 y 100.',
            'porcentaje_avance.decimal' => 'El porcentaje de avance admite como máximo dos decimales.',
            'numero_matricula.integer' => 'El número de matrícula debe ser un número entero.',
            'numero_matricula.between' => 'El número de matrícula debe estar entre 1 y 99.',
        ];
    }

    protected function crossCheck(array $row, array &$seen): array
    {
        $key = $row['codigo'].'|'.$row['periodo'];
        if (isset($seen[$key])) {
            return ["El estudiante {$row['codigo']} ya tiene otra fila para el periodo {$row['periodo']} en el archivo."];
        }
        $seen[$key] = true;

        return [];
    }

    public function persist(array $row, Request $request): void
    {
        AcademicRecord::updateOrCreate([
            'student_id' => Student::where('codigo', $row['codigo'])->value('id'),
            'term_id' => AcademicTerm::where('codigo', $row['periodo'])->value('id'),
        ], [
            'papa' => $row['papa'],
            'promedio_periodo' => $row['promedio_periodo'],
            'creditos_cursados' => (int) $row['creditos_cursados'],
            'porcentaje_avance' => $row['porcentaje_avance'],
            'numero_matricula' => $row['numero_matricula'] === null ? null : (int) $row['numero_matricula'],
        ]);
    }
}
