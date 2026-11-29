<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/**
 * Recuperación de contraseña (#46) con el broker de Laravel: enlace con token de un solo uso que caduca
 * (config/auth.php → passwords.users.expire), respuesta genérica para no revelar qué correos existen,
 * límite de intentos por ruta y registro del restablecimiento en la bitácora.
 */
class PasswordResetController extends Controller
{
    public const GENERIC_STATUS = 'Si el correo pertenece a una cuenta activa, en unos minutos recibirá un enlace para restablecer la contraseña.';

    public function request(): View
    {
        return view('auth.forgot-password');
    }

    public function email(Request $request): RedirectResponse
    {
        $request->validate(
            ['email' => ['required', 'string', 'email', 'max:255']],
            ['email.required' => 'Indique su correo institucional.', 'email.email' => 'El correo electrónico no es válido.']
        );

        $email = Str::lower(trim((string) $request->input('email')));

        // Solo las cuentas activas reciben el enlace; la respuesta es la misma exista o no la cuenta.
        if (User::where('email', $email)->where('active', true)->exists()) {
            Password::broker()->sendResetLink(['email' => $email]);
        }

        return back()->with('status', self::GENERIC_STATUS);
    }

    public function edit(Request $request, string $token): View
    {
        return view('auth.reset-password', ['token' => $token, 'email' => (string) $request->query('email', '')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
        ], [
            'email.required' => 'Indique su correo institucional.',
            'email.email' => 'El correo electrónico no es válido.',
            'password.required' => 'Indique la nueva contraseña.',
            'password.confirmed' => 'La confirmación no coincide con la contraseña.',
            'password.min' => 'La contraseña debe tener al menos :min caracteres.',
            'password.letters' => 'La contraseña debe incluir al menos una letra.',
            'password.numbers' => 'La contraseña debe incluir al menos un número.',
        ]);

        $status = Password::broker()->reset(
            [
                'email' => Str::lower(trim((string) $request->input('email'))),
                'password' => (string) $request->input('password'),
                'password_confirmation' => (string) $request->input('password_confirmation'),
                'token' => (string) $request->input('token'),
            ],
            function (User $user, string $password) use ($request) {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();

                AuditLog::create([
                    'user_id' => $user->id,
                    'auditable_type' => $user->getMorphClass(),
                    'auditable_id' => $user->id,
                    'accion' => 'auth.contrasena_restablecida',
                    'valores_anteriores' => [],
                    'valores_nuevos' => [],
                    'ip' => $request->ip(),
                ]);

                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'El enlace no es válido o ya caducó. Solicite uno nuevo.']);
        }

        return redirect()->route('login.show')->with('status', 'Su contraseña se restableció. Ya puede iniciar sesión.');
    }
}
