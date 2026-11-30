<?php

namespace App\Http\Requests;

use App\Models\AdmissionProfile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * RF-09 y RF-11: perfil de ingreso. Sirve a las dos puertas: el estudiante (su propio registro) y Coordinación (el de
 * cualquier estudiante, con `{student}` en la ruta); el middleware `role` ya separó los roles.
 */
class AdmissionProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->route('student') !== null || $this->user()->student !== null;
    }

    /** Quien escribe en español pone coma decimal («340,5»). */
    protected function prepareForValidation(): void
    {
        foreach (['puntaje_saber11', 'puntaje_admision'] as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $this->merge([$field => str_replace(',', '.', trim($value))]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'school_id' => ['nullable', 'integer', Rule::exists('schools', 'id')],
            'puntaje_saber11' => ['nullable', 'numeric', 'between:0,'.AdmissionProfile::SABER11_MAX],
            'puntaje_admision' => ['nullable', 'numeric', 'between:0,'.AdmissionProfile::ADMISSION_MAX],
            'hobby_formal' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function messages(): array
    {
        return [
            'school_id.integer' => 'Seleccione un colegio del catálogo.',
            'school_id.exists' => 'Seleccione un colegio del catálogo.',
            'puntaje_saber11.numeric' => 'El puntaje Saber 11 debe ser un número, por ejemplo 340,5.',
            'puntaje_saber11.between' => 'El puntaje Saber 11 debe estar entre 0 y '.AdmissionProfile::SABER11_MAX.'.',
            'puntaje_admision.numeric' => 'El puntaje de admisión debe ser un número, por ejemplo 78,4.',
            'puntaje_admision.between' => 'El puntaje de admisión debe estar entre 0 y '.AdmissionProfile::ADMISSION_MAX.'.',
            'hobby_formal.max' => 'El hobby no puede superar los :max caracteres.',
        ];
    }
}
