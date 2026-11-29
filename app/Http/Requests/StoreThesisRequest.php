<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Models\Thesis;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** RF-18: alta del trabajo de grado con modalidad, periodo y director (el estado inicial lo pone ThesisWorkflow). */
class StoreThesisRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Thesis::class);
    }

    public function rules(): array
    {
        $profesor = Rule::exists('users', 'id')->where('role', Role::Profesor->value);

        return [
            'modalidad' => ['required', Rule::in(array_keys(Thesis::MODALIDADES))],
            'term_id' => ['required', 'integer', Rule::exists('academic_terms', 'id')],
            'director_id' => ['required', 'integer', $profesor],
            'codirector_id' => ['nullable', 'integer', $profesor, 'different:director_id'],
            'titulo' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'modalidad.required' => 'Seleccione la modalidad del trabajo de grado.',
            'modalidad.in' => 'Seleccione una modalidad de la lista.',
            'term_id.required' => 'Seleccione el periodo académico.',
            'term_id.exists' => 'Seleccione un periodo de la lista.',
            'director_id.required' => 'Seleccione el director.',
            'director_id.exists' => 'El director debe ser un profesor del programa.',
            'codirector_id.exists' => 'El codirector debe ser un profesor del programa.',
            'codirector_id.different' => 'El codirector no puede ser el mismo director.',
            'titulo.max' => 'El título no puede superar :max caracteres.',
        ];
    }
}
