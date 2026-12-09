<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\Input;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * RF-04: recuperar la contraseña con un enlace enviado por correo, de un solo uso y con caducidad (`config/auth.php`, 60 minutos).
 * La respuesta al pedir el enlace es la misma exista o no la cuenta, para no revelar qué correos están registrados; solo las
 * cuentas activas pueden usar este camino. Los mensajes del broker se reemplazan por los propios porque la app no trae traducciones.
 */
class PasswordRecoveryController extends Controller
{
    private const SENT = 'Si el correo está registrado, le enviamos un enlace para restablecer su contraseña.';

    private const INVALID_LINK = 'El enlace no es válido o ya caducó. Solicite uno nuevo.';

    public function request(): View
    {
        return view('auth.forgot-password');
    }

    public function email(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ], [
            'email.required' => 'Escriba su correo institucional.',
            'email.email' => 'Escriba un correo válido, por ejemplo nombre@unal.edu.co.',
            'email.string' => 'Escriba un correo válido, por ejemplo nombre@unal.edu.co.',
            'email.max' => 'El correo no puede superar :max caracteres.',
        ]);

        $email = Str::lower(trim($data['email']));
        $started = hrtime(true);

        try {
            $status = Password::sendResetLink(['email' => $email, 'active' => true]);
        } catch (Throwable $e) {
            // Si el correo no sale (servidor de correo caído) no se le dice a quien consulta: se registra para quien administre.
            report($e);
            $status = null;
        }

        if ($status === Password::RESET_LINK_SENT && ($user = User::where('email', $email)->first())) {
            $this->log($request, $user, 'contrasena_recuperacion_solicitada');
        }

        $this->waitUntilMinimumTime($started);

        return redirect()->route('password.request')->with('status', self::SENT);
    }

    /**
     * Con una cuenta real, crear el token cuesta ~200 ms (bcrypt); con una inexistente no cuesta nada, y esa diferencia dice qué correos están
     * registrados aunque la respuesta sea idéntica. Se responde siempre después de un tiempo mínimo (`program.recovery_min_ms`).
     */
    private function waitUntilMinimumTime(int $started): void
    {
        $missing = (int) config('program.recovery_min_ms') - (int) ((hrtime(true) - $started) / 1e6);

        if ($missing > 0) {
            usleep($missing * 1000);
        }
    }

    public function resetForm(Request $request, string $token): View
    {
        return view('auth.reset-password', ['token' => $token, 'email' => Input::text($request, 'email')]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
        ], [
            'token.required' => self::INVALID_LINK,
            'token.string' => self::INVALID_LINK,
            'email.required' => self::INVALID_LINK,
            'email.email' => self::INVALID_LINK,
            'email.string' => self::INVALID_LINK,
            'email.max' => self::INVALID_LINK,
            'password.required' => 'Escriba la nueva contraseña.',
            'password.min' => 'La contraseña debe tener al menos :min caracteres.',
            'password.max' => 'La contraseña no puede superar :max caracteres.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
        ]);

        $status = Password::reset(
            ['email' => Str::lower(trim($data['email'])), 'active' => true, 'password' => $data['password'], 'password_confirmation' => $data['password'], 'token' => $data['token']],
            function (User $user, string $password) use ($request) {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                $this->log($request, $user, 'contrasena_restablecida');
                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            // Token, correo y cuenta se tratan igual: no se revela cuál de los tres falló.
            return back()->withInput($request->only('email'))->withErrors(['email' => self::INVALID_LINK]);
        }

        return redirect()->route('login.show')->with('status', 'Su contraseña quedó restablecida. Ingrese con la nueva.');
    }

    /** Quien actúa es la propia persona (aún sin sesión), así que el autor es la cuenta y nunca se guarda la contraseña. */
    private function log(Request $request, User $user, string $action): void
    {
        AuditLog::create([
            'user_id' => $user->id,
            'auditable_type' => $user->getMorphClass(),
            'auditable_id' => $user->id,
            'accion' => $action,
            'valores_anteriores' => [],
            'valores_nuevos' => [],
            'ip' => $request->ip(),
        ]);
    }
}
