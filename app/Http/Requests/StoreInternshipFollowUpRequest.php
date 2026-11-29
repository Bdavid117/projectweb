<?php

namespace App\Http\Requests;

use App\Models\Internship;
use App\Models\InternshipFollowUp;
use Illuminate\Foundation\Http\FormRequest;

/** RF-23: seguimiento periódico del asesor (alta en /practicas/{practica}/seguimientos, corrección en /seguimientos/{id}). */
class StoreInternshipFollowUpRequest extends FormRequest
{
    public function authorize(): bool
    {
        $followUp = $this->route('seguimiento');

        return $followUp instanceof InternshipFollowUp
            ? $this->user()->can('update', $followUp)
            : $this->user()->can('followUp', $this->internship());
    }

    public function rules(): array
    {
        return [
            'fecha' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$this->internship()->fecha_inicio->format('Y-m-d')],
            'observacion' => ['required', 'string', 'min:10', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'fecha.required' => 'Indique la fecha del seguimiento.',
            'fecha.date' => 'La fecha del seguimiento no es válida.',
            'fecha.before_or_equal' => 'La fecha no puede ser posterior a hoy.',
            'fecha.after_or_equal' => 'La fecha no puede ser anterior al inicio de la práctica.',
            'observacion.required' => 'Escriba la observación del seguimiento.',
            'observacion.min' => 'Describa el seguimiento (mínimo :min caracteres).',
            'observacion.max' => 'La observación no puede superar :max caracteres.',
        ];
    }

    private function internship(): Internship
    {
        $followUp = $this->route('seguimiento');

        return $followUp instanceof InternshipFollowUp ? $followUp->internship : $this->route('practica');
    }
}
