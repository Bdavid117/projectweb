<?php

namespace App\Http\Requests;

use App\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;

/** RF-10: resultados psicosociales, de salud mental y de salud física. Solo Coordinación los registra. */
class HealthProfileRequest extends FormRequest
{
    public const MAX = 5000;

    public const FIELDS = ['resultado_oso', 'resultado_salud_mental', 'resultado_salud_fisica', 'observaciones'];

    public function authorize(): bool
    {
        return $this->user()->role === Role::Coordinacion;
    }

    public function rules(): array
    {
        return array_fill_keys(self::FIELDS, ['nullable', 'string', 'max:'.self::MAX]);
    }

    public function messages(): array
    {
        return [
            'resultado_oso.max' => 'Los resultados psicosociales no pueden superar los :max caracteres.',
            'resultado_oso.string' => 'Los resultados psicosociales deben ser texto.',
            'resultado_salud_mental.max' => 'Los resultados de salud mental no pueden superar los :max caracteres.',
            'resultado_salud_mental.string' => 'Los resultados de salud mental deben ser texto.',
            'resultado_salud_fisica.max' => 'Los resultados de salud física no pueden superar los :max caracteres.',
            'resultado_salud_fisica.string' => 'Los resultados de salud física deben ser texto.',
            'observaciones.max' => 'Las observaciones no pueden superar los :max caracteres.',
            'observaciones.string' => 'Las observaciones deben ser texto.',
        ];
    }
}
