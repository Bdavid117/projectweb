<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->student !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($this->user()->id)],
            // El correo es la llave de acceso: cambiarlo exige demostrar que quien escribe conoce la contraseña (no basta una sesión abierta).
            'current_password' => [Rule::requiredIf($this->changesEmail(...)), 'nullable', 'string', 'current_password'],
            'telefono' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\s-]+$/'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'ciudad' => ['nullable', 'string', 'max:255'],
        ];
    }

    private function changesEmail(): bool
    {
        $email = $this->input('email');

        return is_string($email) && Str::lower(trim($email)) !== $this->user()->email;
    }

    public function messages(): array
    {
        return [
            'current_password.required' => 'Para cambiar su correo escriba su contraseña actual.',
            'current_password.current_password' => 'La contraseña actual no es correcta.',
            'name.required' => 'Indique su nombre completo.',
            'name.max' => 'El nombre no puede superar los :max caracteres.',
            'email.required' => 'Indique su correo electrónico.',
            'email.email' => 'El correo electrónico no es válido.',
            'email.unique' => 'Ese correo electrónico ya está en uso.',
            'telefono.regex' => 'El teléfono solo puede tener números, espacios y los símbolos + ( ) -.',
            'telefono.max' => 'El teléfono no puede superar los :max caracteres.',
            'direccion.max' => 'La dirección no puede superar los :max caracteres.',
            'ciudad.max' => 'La ciudad no puede superar los :max caracteres.',
        ];
    }
}
