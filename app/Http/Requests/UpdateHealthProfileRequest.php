<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Perfil psicosocial y de salud (#25). Lo registra solo Coordinación; todos los campos son texto libre opcional. */
class UpdateHealthProfileRequest extends FormRequest
{
    public const FIELDS = ['resultado_oso', 'resultado_salud_mental', 'resultado_salud_fisica', 'observaciones'];

    public const MAX = 5000;

    public function authorize(): bool
    {
        return $this->user()->can('viewHealth', $this->route('student'));
    }

    protected function prepareForValidation(): void
    {
        $this->merge(collect(self::FIELDS)->mapWithKeys(function (string $field) {
            $value = $this->input($field);

            return [$field => is_string($value) && trim($value) !== '' ? trim($value) : null];
        })->all());
    }

    public function rules(): array
    {
        return collect(self::FIELDS)->mapWithKeys(fn (string $field) => [$field => ['nullable', 'string', 'max:'.self::MAX]])->all();
    }

    public function messages(): array
    {
        return [
            '*.string' => 'Escriba el resultado como texto.',
            '*.max' => 'Cada campo admite como máximo :max caracteres.',
        ];
    }
}
