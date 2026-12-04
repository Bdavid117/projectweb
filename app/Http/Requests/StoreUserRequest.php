<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Support\Document;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** RF-02: Coordinación crea una cuenta; si el rol es estudiante también se crea su registro de estudiante. */
class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->role === Role::Coordinacion;
    }

    protected function prepareForValidation(): void
    {
        $email = $this->input('email');

        if (is_string($email)) {
            $this->merge(['email' => Str::lower(trim($email))]);
        }

        // El mismo documento que usan las cargas y la API: así «1.088.000.001» no entra como un estudiante distinto de 1088000001.
        $document = $this->input('documento');

        if (is_string($document) && trim($document) !== '') {
            $this->merge(['documento' => Document::normalize($document) ?: $document]);
        }
    }

    public function rules(): array
    {
        $isStudent = $this->input('role') === Role::Estudiante->value;

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'role' => ['required', Rule::enum(Role::class)],
            'password' => ['required', 'string', 'min:8', 'max:72'],
            'active' => ['nullable', 'boolean'],
            'codigo' => [Rule::requiredIf($isStudent), 'nullable', 'string', 'max:30', Rule::unique('students', 'codigo')],
            'documento' => [Rule::requiredIf($isStudent), 'nullable', 'string', 'max:30', Rule::unique('students', 'documento')],
            'cohorte' => [Rule::requiredIf($isStudent), 'nullable', 'string', 'regex:/^\d{4}-[12]$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Escriba el nombre completo.',
            'name.max' => 'El nombre no puede superar :max caracteres.',
            'email.required' => 'Escriba el correo institucional.',
            'email.email' => 'Escriba un correo válido, por ejemplo nombre@unal.edu.co.',
            'email.unique' => 'Ya existe una cuenta con ese correo.',
            'role.required' => 'Seleccione el rol de la cuenta.',
            'role.enum' => 'Seleccione un rol de la lista.',
            'password.required' => 'Escriba una contraseña inicial.',
            'password.min' => 'La contraseña debe tener al menos :min caracteres.',
            'password.max' => 'La contraseña no puede superar :max caracteres.',
            'codigo.required' => 'Escriba el código del estudiante.',
            'codigo.unique' => 'Ya hay un estudiante con ese código.',
            'documento.required' => 'Escriba el documento del estudiante.',
            'documento.unique' => 'Ya hay un estudiante con ese documento.',
            'cohorte.required' => 'Escriba la cohorte del estudiante, por ejemplo 2026-1.',
            'cohorte.regex' => 'La cohorte tiene el formato AAAA-1 o AAAA-2, por ejemplo 2026-1.',
        ];
    }
}
