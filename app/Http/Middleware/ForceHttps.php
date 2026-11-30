<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * RNF-02: con `app.force_https` (por defecto, solo en producción) toda petición HTTP se redirige a HTTPS. El redirect usa el
 * host de APP_URL y no el de la cabecera Host, que un cliente puede falsificar para mandar a la persona a otro dominio.
 * Los GET y HEAD van con 301; el resto con 308, que conserva el método y el cuerpo.
 */
class ForceHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('app.force_https') || $request->isSecure()) {
            return $next($request);
        }

        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: $request->getHost();
        $status = in_array($request->method(), ['GET', 'HEAD'], true) ? 301 : 308;

        return redirect()->to('https://'.$host.$request->getRequestUri(), $status);
    }
}
