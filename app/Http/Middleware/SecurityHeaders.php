<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeceras de seguridad en todas las respuestas, también en las páginas de error (va en el grupo global).
 *
 * La CSP es la más estricta que admite el frontend actual:
 *  - script-src lleva un nonce por petición para el único script en línea (el del tema, en x-head) y 'unsafe-eval' porque
 *    Alpine evalúa las expresiones de x-data con new Function; quitarlo exige migrar a @alpinejs/csp.
 *  - style-src admite 'unsafe-inline' por los style= de datos (barras y anillos de progreso) que CLAUDE.md permite.
 *  - Con `npm run dev` se añade el servidor de Vite (y su websocket) para que el HMR siga funcionando.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $headers = $response->headers;
        $headers->set('Content-Security-Policy', $this->policy($nonce));
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        // HSTS solo sobre HTTPS: en http://localhost obligaría al navegador a pedir https a ese host durante un año.
        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function policy(string $nonce): string
    {
        $vite = $this->viteDevServer();

        $directives = [
            'default-src' => ["'self'"],
            'script-src' => ["'self'", "'nonce-{$nonce}'", "'unsafe-eval'", ...$vite],
            'style-src' => ["'self'", "'unsafe-inline'", ...$vite],
            'img-src' => ["'self'", 'data:'],
            'font-src' => ["'self'", 'data:', ...$vite],
            'connect-src' => ["'self'", ...$vite, ...$this->websocket($vite)],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
            'frame-ancestors' => ["'none'"],
        ];

        return collect($directives)->map(fn (array $sources, string $name) => $name.' '.implode(' ', $sources))->implode('; ');
    }

    /** @return list<string> el origen del servidor de Vite si `npm run dev` está corriendo (archivo public/hot). */
    private function viteDevServer(): array
    {
        if (! Vite::isRunningHot()) {
            return [];
        }

        $url = trim((string) @file_get_contents(Vite::hotFile()));
        $parts = parse_url($url);

        if (! isset($parts['scheme'], $parts['host'])) {
            return [];
        }

        $host = str_contains($parts['host'], ':') && ! str_starts_with($parts['host'], '[') ? "[{$parts['host']}]" : $parts['host'];

        return [$parts['scheme'].'://'.$host.(isset($parts['port']) ? ':'.$parts['port'] : '')];
    }

    /** @param  list<string>  $origins @return list<string> */
    private function websocket(array $origins): array
    {
        return array_map(fn (string $origin) => preg_replace('#^http#', 'ws', $origin), $origins);
    }
}
