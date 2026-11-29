<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Models\Student;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Perfil de ingreso (RF-09, RF-11): colegio del catálogo, puntaje Saber 11 (0 a 500), puntaje de admisión (0 a 100)
 * y hobby formal opcional. Lo edita el propio estudiante desde /perfil o Coordinación desde la ficha.
 */
class UpdateAdmissionProfileRequest extends FormRequest
{
    public const SABER11_MAX = 500;

    public const ADMISION_MAX = 100;

    public function authorize(): bool
    {
        $user = $this->user();
        $student = $this->route('student');

        return $student instanceof Student
            ? $user->role === Role::Coordinacion
            : $user->role === Role::Estudiante && $user->student !== null;
    }

    protected function prepareForValidation(): void
    {
        // Admite coma decimal («340,5») y deja como null lo que llegue vacío.
        $this->merge(collect(['puntaje_saber11', 'puntaje_admision', 'hobby_formal', 'school_id'])
            ->mapWithKeys(function (string $field) {
                $value = $this->input($field);
                if (is_string($value)) {
                    $value = trim($value);
                    $value = $value === '' ? null : ($field === 'hobby_formal' ? $value : str_replace(',', '.', $value));
                }

                return [$field => $value];
            })->all());
    }

    public function rules(): array
    {
        return [
            'school_id' => ['required', 'integer', 'exists:schools,id'],
            'puntaje_saber11' => ['required', 'numeric', 'between:0,'.self::SABER11_MAX, 'decimal:0,2'],
            'puntaje_admision' => ['required', 'numeric', 'between:0,'.self::ADMISION_MAX, 'decimal:0,2'],
            'hobby_formal' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'school_id.required' => 'Seleccione el colegio de egreso.',
            'school_id.integer' => 'Seleccione un colegio de la lista.',
            'school_id.exists' => 'Seleccione un colegio de la lista.',
            'puntaje_saber11.required' => 'Indique el puntaje global de la prueba Saber 11.',
            'puntaje_saber11.numeric' => 'El puntaje Saber 11 debe ser un número.',
            'puntaje_saber11.between' => 'El puntaje Saber 11 debe estar entre :min y :max.',
            'puntaje_saber11.decimal' => 'El puntaje Saber 11 admite como máximo dos decimales.',
            'puntaje_admision.required' => 'Indique el puntaje del examen de admisión.',
            'puntaje_admision.numeric' => 'El puntaje de admisión debe ser un número.',
            'puntaje_admision.between' => 'El puntaje de admisión debe estar entre :min y :max.',
            'puntaje_admision.decimal' => 'El puntaje de admisión admite como máximo dos decimales.',
            'hobby_formal.max' => 'El hobby no puede superar los :max caracteres.',
        ];
    }
}
