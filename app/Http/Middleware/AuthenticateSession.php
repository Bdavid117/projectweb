<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession as BaseAuthenticateSession;

/**
 * Cierra la sesión que ya no corresponde a la contraseña de la cuenta (la contraseña cambió desde otro lugar). El del framework redirige a
 * una ruta llamada «login», que en este proyecto se llama «login.show»: sin esto la sesión invalidada terminaba en un error 500.
 */
class AuthenticateSession extends BaseAuthenticateSession
{
    protected function redirectTo(Request $request): ?string
    {
        return $request->expectsJson() ? null : route('login.show');
    }
}
