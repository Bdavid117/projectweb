<?php

namespace App\Http\Requests;

use App\Models\Thesis;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** RF-20: nuevo estado del trabajo de grado. Si la transición está permitida y para quién, lo decide ThesisWorkflow. */
class ChangeThesisStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('changeStatus', $this->route('trabajo'));
    }

    public function rules(): array
    {
        return [
            'estado' => ['required', Rule::in(array_keys(Thesis::ESTADOS))],
        ];
    }

    public function messages(): array
    {
        return [
            'estado.required' => 'Seleccione el nuevo estado.',
            'estado.in' => 'Seleccione un estado de la lista.',
        ];
    }
}
