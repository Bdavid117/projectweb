<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

/** Alta y edición de cuentas desde «Usuarios y roles» (RF-02). Solo Coordinación llega aquí (middleware de rol). */
class SaveUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->role === Role::Coordinacion;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => is_string($this->input('name')) ? trim($this->input('name')) : $this->input('name'),
            'email' => is_string($this->input('email')) ? mb_strtolower(trim($this->input('email'))) : $this->input('email'),
            'active' => $this->boolean('active'),
        ]);
    }

    public function rules(): array
    {
        /** @var User|null $editing */
        $editing = $this->route('usuario');

        return [
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($editing?->id)],
            'role' => ['required', 'string', Rule::enum(Role::class)],
            'active' => ['boolean'],
            'password' => [$editing ? 'nullable' : 'required', 'string', 'confirmed', Password::min(8)->letters()->numbers()],
        ];
    }

    /** Coordinación no puede quitarse a sí misma el rol ni desactivarse: dejaría el sistema sin administración. */
    public function after(): array
    {
        return [function (Validator $validator) {
            $editing = $this->route('usuario');

            if (! $editing || $editing->id !== $this->user()->id) {
                return;
            }

            if ($this->input('role') !== Role::Coordinacion->value) {
                $validator->errors()->add('role', 'No puede quitarse a sí mismo el rol de Coordinación.');
            }

            if (! $this->boolean('active')) {
                $validator->errors()->add('active', 'No puede desactivar su propia cuenta.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Indique el nombre completo.',
            'name.min' => 'El nombre debe tener al menos :min caracteres.',
            'name.max' => 'El nombre no puede superar los :max caracteres.',
            'email.required' => 'Indique el correo institucional.',
            'email.email' => 'El correo electrónico no es válido.',
            'email.max' => 'El correo no puede superar los :max caracteres.',
            'email.unique' => 'Ya existe una cuenta con ese correo.',
            'role.required' => 'Seleccione el rol.',
            'role.enum' => 'El rol seleccionado no es válido.',
            'password.required' => 'Indique una contraseña inicial.',
            'password.confirmed' => 'La confirmación no coincide con la contraseña.',
            'password.min' => 'La contraseña debe tener al menos :min caracteres.',
            'password.letters' => 'La contraseña debe incluir al menos una letra.',
            'password.numbers' => 'La contraseña debe incluir al menos un número.',
        ];
    }
}
