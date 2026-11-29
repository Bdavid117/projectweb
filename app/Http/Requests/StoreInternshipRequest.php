<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Models\Internship;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** RF-21: Coordinación registra la práctica con empresa del catálogo (o una nueva), periodo y profesor asesor. */
class StoreInternshipRequest extends FormRequest
{
    private const COMPANY_FIELDS = ['empresa_nombre', 'empresa_nit', 'empresa_sector', 'empresa_tamano', 'empresa_ciudad'];

    public function authorize(): bool
    {
        return $this->user()->can('create', Internship::class);
    }

    /** Si eligió una empresa del catálogo, los campos de empresa nueva no cuentan. */
    protected function prepareForValidation(): void
    {
        if ($this->filled('company_id')) {
            $this->merge(array_fill_keys(self::COMPANY_FIELDS, null));
        }
    }

    public function rules(): array
    {
        return [
            'company_id' => ['nullable', 'integer', Rule::exists('companies', 'id')],
            'empresa_nombre' => ['required_without:company_id', 'nullable', 'string', 'max:255'],
            'empresa_nit' => ['nullable', 'string', 'max:30', Rule::unique('companies', 'nit')],
            'empresa_sector' => ['required_without:company_id', 'nullable', 'string', 'max:120'],
            'empresa_tamano' => ['required_without:company_id', 'nullable', Rule::in(config('program.company_sizes'))],
            'empresa_ciudad' => ['nullable', 'string', 'max:120'],
            'term_id' => ['required', 'integer', Rule::exists('academic_terms', 'id')],
            'asesor_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', Role::Profesor->value)],
            'fecha_inicio' => ['required', 'date'],
            'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
            'jefe_nombre' => ['nullable', 'string', 'max:255'],
            'jefe_cargo' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'company_id.exists' => 'Seleccione una empresa del catálogo.',
            'empresa_nombre.required_without' => 'Seleccione una empresa del catálogo o escriba el nombre de la nueva.',
            'empresa_nombre.max' => 'El nombre de la empresa no puede superar :max caracteres.',
            'empresa_nit.unique' => 'Ya hay una empresa con ese NIT en el catálogo: selecciónela de la lista.',
            'empresa_nit.max' => 'El NIT no puede superar :max caracteres.',
            'empresa_sector.required_without' => 'Indique el sector de la empresa nueva.',
            'empresa_tamano.required_without' => 'Indique el tamaño de la empresa nueva.',
            'empresa_tamano.in' => 'Seleccione un tamaño de la lista.',
            'term_id.required' => 'Seleccione el periodo académico de la práctica.',
            'term_id.exists' => 'Seleccione un periodo de la lista.',
            'asesor_id.required' => 'Seleccione el profesor asesor.',
            'asesor_id.exists' => 'El asesor debe ser un profesor del programa.',
            'fecha_inicio.required' => 'Indique la fecha de inicio.',
            'fecha_inicio.date' => 'La fecha de inicio no es válida.',
            'fecha_fin.date' => 'La fecha de fin no es válida.',
            'fecha_fin.after_or_equal' => 'La fecha de fin no puede ser anterior a la de inicio.',
            'jefe_nombre.max' => 'El nombre del jefe no puede superar :max caracteres.',
            'jefe_cargo.max' => 'El cargo no puede superar :max caracteres.',
        ];
    }
}
