<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * RF-02: Coordinación edita nombre, correo, rol y estado de una cuenta, y puede definir una contraseña nueva.
 * Nadie cambia su propio rol ni se desactiva: así el sistema nunca se queda sin quien administre.
 */
class UpdateUserRequest extends FormRequest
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

        // Una contraseña vacía significa «no cambiarla».
        if ($this->input('password') === '' || $this->input('password') === null) {
            $this->request->remove('password');
        }
    }

    public function rules(): array
    {
        /** @var User $target */
        $target = $this->route('usuario');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($target->id)],
            'role' => ['required', Rule::enum(Role::class)],
            'active' => ['nullable', 'boolean'],
            'password' => ['sometimes', 'string', 'min:8', 'max:72'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            /** @var User $target */
            $target = $this->route('usuario');
            $role = Role::tryFrom((string) $this->input('role'));

            if ($role === Role::Estudiante && $target->role !== Role::Estudiante && ! $target->student()->exists()) {
                $validator->errors()->add('role', 'Esta cuenta no tiene registro de estudiante. Cree una cuenta nueva con el rol Estudiante.');
            }

            if ($target->is($this->user())) {
                if ($role !== null && $role !== $target->role) {
                    $validator->errors()->add('role', 'No puede cambiar su propio rol.');
                }

                if (! $this->boolean('active')) {
                    $validator->errors()->add('active', 'No puede desactivar su propia cuenta.');
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Escriba el nombre completo.',
            'name.max' => 'El nombre no puede superar :max caracteres.',
            'email.required' => 'Escriba el correo institucional.',
            'email.email' => 'Escriba un correo válido, por ejemplo nombre@unal.edu.co.',
            'email.unique' => 'Ya existe otra cuenta con ese correo.',
            'role.required' => 'Seleccione el rol de la cuenta.',
            'role.enum' => 'Seleccione un rol de la lista.',
            'password.min' => 'La contraseña debe tener al menos :min caracteres.',
            'password.max' => 'La contraseña no puede superar :max caracteres.',
        ];
    }
}
