<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * RF-24: una de las dos apreciaciones finales (`jefe` o `asesor`, según la ruta), con su fecha. Cada formulario usa los
 * nombres de columna (`apreciacion_jefe`, `apreciacion_jefe_fecha`…) para que los errores de uno no salgan en el otro.
 */
class AppraiseInternshipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('appraise', $this->route('practica'));
    }

    public function rules(): array
    {
        $field = $this->field();

        return [
            $field => ['required', 'string', 'min:10', 'max:3000'],
            "{$field}_fecha" => ['required', 'date', 'before_or_equal:today'],
        ];
    }

    public function messages(): array
    {
        $field = $this->field();

        return [
            "{$field}.required" => 'Escriba la apreciación.',
            "{$field}.min" => 'La apreciación debe tener al menos :min caracteres.',
            "{$field}.max" => 'La apreciación no puede superar :max caracteres.',
            "{$field}_fecha.required" => 'Indique la fecha de la apreciación.',
            "{$field}_fecha.date" => 'La fecha de la apreciación no es válida.',
            "{$field}_fecha.before_or_equal" => 'La fecha no puede ser posterior a hoy.',
        ];
    }

    public function field(): string
    {
        return 'apreciacion_'.$this->route('tipo');
    }
}
