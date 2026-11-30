<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * RF-02: una cuenta desactivada pierde la sesión que tuviera abierta en su siguiente petición. El login ya rechaza las
 * cuentas inactivas; esto cubre a quien ya estaba dentro cuando Coordinación la desactivó.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login.show')
                ->withErrors(['email' => 'Su cuenta está desactivada. Comuníquese con Coordinación.']);
        }

        return $next($request);
    }
}
