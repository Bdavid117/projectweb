<?php

namespace App\Services\Import;

use App\Models\SaberProResult;
use App\Models\Student;
use App\Support\Audit;
use App\Support\Document;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * RF-12: resultados de Saber Pro. Cada fila se asocia al estudiante por documento y conserva la fecha de presentación; la
 * llave es (estudiante, fecha), así que volver a cargar el mismo archivo actualiza y no duplica.
 */
class SaberProImport implements ImportType
{
    /** (documento|fecha) ya vistos en este archivo => fila donde aparecieron. */
    private array $seen = [];

    /** @var array<string, int>|null id de cada estudiante por documento canónico; se carga una vez por archivo */
    private ?array $students = null;

    public function key(): string
    {
        return 'saber-pro';
    }

    public function label(): string
    {
        return 'Resultados Saber Pro';
    }

    public function columns(): array
    {
        $columns = [
            'documento' => ['required' => true, 'example' => '1088999001', 'help' => 'Documento del estudiante; debe existir.', 'aliases' => ['cedula', 'numero_documento', 'documento_de_identidad']],
            'fecha_presentacion' => ['required' => true, 'example' => '2026-05-17', 'help' => 'AAAA-MM-DD; no puede ser futura.', 'aliases' => ['fecha_de_presentacion', 'fecha']],
            'puntaje_global' => ['required' => true, 'example' => '165', 'help' => 'De 0 a '.SaberProResult::MAX_SCORE.'.', 'aliases' => ['puntaje', 'global']],
        ];

        foreach (SaberProResult::MODULES as $key => $label) {
            $columns[$key] = ['required' => false, 'example' => '160', 'help' => $label.', de 0 a '.SaberProResult::MAX_SCORE.'. Opcional.'];
        }

        return $columns;
    }

    public function finish(Request $request): array
    {
        return [];
    }

    public function import(array $row, int $line, Request $request): string
    {
        $row = $row + array_fill_keys(array_keys($this->columns()), null);
        $row['documento'] = isset($row['documento']) ? (Document::normalize($row['documento']) ?: null) : null;
        $row['fecha_presentacion'] = isset($row['fecha_presentacion']) ? (StudentImport::parseDate($row['fecha_presentacion']) ?? $row['fecha_presentacion']) : null;
        foreach (array_keys($row) as $key) {
            if (is_string($row[$key]) && $key !== 'documento' && $key !== 'fecha_presentacion') {
                $row[$key] = str_replace(',', '.', $row[$key]);
            }
        }

        $rules = [
            'documento' => ['required', 'string', 'max:30'],
            'fecha_presentacion' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'puntaje_global' => ['required', 'numeric', 'between:0,'.SaberProResult::MAX_SCORE],
        ];
        foreach (SaberProResult::MODULES as $key => $label) {
            $rules[$key] = ['nullable', 'numeric', 'between:0,'.SaberProResult::MAX_SCORE];
        }

        $validator = Validator::make($row, $rules, [
            'required' => 'Falta :attribute.',
            'date_format' => 'La fecha de presentación debe tener el formato AAAA-MM-DD.',
            'before_or_equal' => 'La fecha de presentación no puede ser futura.',
            'numeric' => ':attribute debe ser un número.',
            'between' => ':attribute debe estar entre 0 y '.SaberProResult::MAX_SCORE.'.',
        ], ['documento' => 'el documento', 'fecha_presentacion' => 'la fecha de presentación', 'puntaje_global' => 'el puntaje global']
            + array_map(fn (string $label) => 'el puntaje de '.mb_strtolower($label), SaberProResult::MODULES));

        if ($validator->fails()) {
            throw RowRejected::fromValidator($validator);
        }

        $key = $row['documento'].'|'.$row['fecha_presentacion'];
        if (isset($this->seen[$key])) {
            throw new RowRejected("El documento {$row['documento']} ya aparece con esa fecha en la fila {$this->seen[$key]} de este archivo.");
        }
        $this->seen[$key] = $line;

        $this->students ??= Document::studentIndex();
        $student = ($id = $this->students[$row['documento']] ?? null) ? Student::find($id) : null;
        if (! $student) {
            throw new RowRejected("No existe un estudiante con el documento {$row['documento']}.");
        }

        $modules = array_filter(array_intersect_key($row, SaberProResult::MODULES), fn ($value) => $value !== null);
        $modules = array_map(fn ($value) => round((float) $value, 2), $modules);
        $values = ['puntaje_global' => $row['puntaje_global'], 'resultados_json' => $modules];

        $existing = SaberProResult::where('student_id', $student->id)->whereDate('fecha_presentacion', $row['fecha_presentacion'])->first();

        if ($existing) {
            Audit::update($request, $existing, $values, 'saber_pro_actualizado');

            return 'actualizada';
        }

        $result = SaberProResult::create(['student_id' => $student->id, 'fecha_presentacion' => $row['fecha_presentacion']] + $values);
        Audit::log($request, $result, 'saber_pro_registrado', [], [
            'documento' => $student->documento, 'fecha_presentacion' => $row['fecha_presentacion'], 'puntaje_global' => $row['puntaje_global'],
        ]);

        return 'insertada';
    }
}
