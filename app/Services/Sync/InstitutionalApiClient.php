<?php

namespace App\Services\Sync;

use App\Models\AcademicTerm;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Cliente de la API institucional de historia académica (RF-13). Solo lee: nunca escribe hacia los sistemas institucionales.
 *
 * El servicio real entrega a TODOS los estudiantes con una sola consulta GET a la dirección completa configurada:
 *
 *   {"data": [{"NOMBRE_LEGAL", "APELLIDO1_LEGAL", "APELLIDO2_LEGAL", "DOCUMENTO", "PAPA", "PROMEDIO_ACTUAL",
 *              "CUPO_CREDITOS", "PORCENTAJE_AVANCE", "CANTIDAD_MATRICULAS"}, ...]}
 *
 * El cuerpo no trae el periodo, pero el servicio real SÍ lo lleva en la dirección y devuelve datos distintos por periodo
 * (…/historia_academica/2026_1, …/2026_2). Por eso la dirección configurada puede incluir «{periodo}», que se reemplaza por el del
 * periodo que se va a guardar («2026-1» es «2026_1»); sin ese marcador la dirección se usa tal cual y es la foto de hoy (ver AcademicSync).
 * Reintenta las fallas transitorias (conexión y 5xx); una credencial inválida o una dirección inexistente no se reintentan. El token
 * es opcional: solo se envía si está definido.
 *
 * Para desarrollar sin la API real hay una de pruebas (tools/mock-api). La dirección «mock://historia_academica/{periodo}» la usa DENTRO
 * de la aplicación, sin abrir ningún servidor ni ninguna petición HTTP (solo en local y en pruebas); la misma clase se puede servir aparte
 * con `php -S 127.0.0.1:8002 tools/mock-api/server.php`, que además imprime cada consulta.
 */
class InstitutionalApiClient
{
    public const PERIOD_MARKER = '{periodo}';

    public const MOCK_SCHEME = 'mock://';

    public function isConfigured(): bool
    {
        return filled(config('services.institutional_api.url'));
    }

    /** ¿La dirección lleva «{periodo}»? Solo entonces se puede pedir un periodo en particular. */
    public function usesPeriod(): bool
    {
        return str_contains((string) config('services.institutional_api.url'), self::PERIOD_MARKER);
    }

    /** De dónde vienen los datos, para decirlo en pantalla (sin la ruta ni el token): la API de pruebas o el servidor de la real. */
    public function sourceLabel(): ?string
    {
        $url = (string) config('services.institutional_api.url');

        if (! $this->isConfigured()) {
            return null;
        }

        if (str_starts_with($url, self::MOCK_SCHEME)) {
            return 'API de pruebas incluida en la aplicación (datos inventados)';
        }

        $parts = parse_url($url) ?: [];
        $host = (string) ($parts['host'] ?? $url);

        return in_array($host, ['127.0.0.1', 'localhost'], true)
            ? 'API de pruebas en '.$host.(isset($parts['port']) ? ':'.$parts['port'] : '').' (datos inventados)'
            : $host;
    }

    /** @throws SyncException */
    public function ensureConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new SyncException('not_configured', 'La API institucional no está configurada (defina INSTITUTIONAL_API_URL).');
        }
    }

    /** El periodo como va en la dirección: «2026-2» es «2026_2». */
    public static function periodSlug(AcademicTerm $term): string
    {
        return str_replace('-', '_', $term->codigo);
    }

    /**
     * Filas tal como las entrega la API (sin validar sus campos): una por estudiante.
     *
     * @param  AcademicTerm|null  $term  el periodo que se pide; solo cuenta si la dirección lleva «{periodo}»
     * @return list<array<string, mixed>>
     *
     * @throws SyncException
     */
    public function snapshot(?AcademicTerm $term = null): array
    {
        $this->ensureConfigured();

        $config = config('services.institutional_api');
        $token = (string) ($config['token'] ?? '');
        $url = (string) $config['url'];
        $period = null;

        if ($this->usesPeriod()) {
            if (! $term) {
                throw new SyncException('no_period', 'La dirección de la API pide un periodo ({periodo}) y no se indicó cuál.');
            }

            $period = $term->codigo;
            $url = str_replace(self::PERIOD_MARKER, self::periodSlug($term), $url);
        }

        if (str_starts_with($url, self::MOCK_SCHEME)) {
            [$status, $body] = $this->askTheBuiltInMock($url);
        } else {
            try {
                $request = Http::acceptJson()->timeout((int) $config['timeout'])->retry(
                    (int) $config['retries'] + 1,
                    (int) $config['retry_sleep_ms'],
                    fn ($exception) => $exception instanceof ConnectionException
                        || ($exception instanceof RequestException && ($exception->response->serverError() || $exception->response->status() === 429)),
                    throw: false,
                );

                $response = ($token !== '' ? $request->withToken($token) : $request)->get($url);
            } catch (ConnectionException $e) {
                throw new SyncException('connection', 'No se pudo conectar con la API institucional: '.Str::limit($e->getMessage(), 140).$this->hintForALocalApi($url), $e);
            }

            [$status, $body] = [$response->status(), $response->json()];
        }

        return match (true) {
            $status === 404 => throw new SyncException('not_found', $period
                ? "La API no tiene datos del periodo {$period} (HTTP 404) o su dirección no existe. Revise INSTITUTIONAL_API_URL."
                : 'La dirección de la API institucional no existe (HTTP 404). Revise INSTITUTIONAL_API_URL.'),
            in_array($status, [401, 403], true) => throw new SyncException('unauthorized', "La API institucional rechazó las credenciales (HTTP {$status}). Revise INSTITUTIONAL_API_TOKEN."),
            $status >= 500 || $status === 429 => throw new SyncException('unavailable', "La API institucional no está disponible (HTTP {$status})."),
            $status >= 400 => throw new SyncException('rejected', "La API rechazó la consulta (HTTP {$status})."),
            default => $this->rows($body, $period),
        };
    }

    /**
     * La API de pruebas dentro de la aplicación: mismas respuestas que el servidor de tools/mock-api, sin red. Admite el periodo en la
     * dirección y los escenarios de error («mock://historia_academica/2026_1?escenario=vacio»).
     *
     * @return array{0: int, 1: mixed} estado HTTP y cuerpo
     *
     * @throws SyncException
     */
    private function askTheBuiltInMock(string $url): array
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new SyncException('not_configured', 'La API de pruebas (mock://) solo funciona en desarrollo: defina en INSTITUTIONAL_API_URL la dirección de la API real.');
        }

        require_once base_path('tools/mock-api/MockInstitutionalApi.php');

        $parts = parse_url($url) ?: [];
        parse_str((string) ($parts['query'] ?? ''), $query);
        $answer = (new \MockInstitutionalApi)->handle('GET', [], $query, ($parts['host'] ?? '').($parts['path'] ?? ''));

        return [$answer['status'], $answer['body']];
    }

    /** Si la dirección es la de la API de pruebas en esta máquina y no responde, casi siempre es que no está arrancada. */
    private function hintForALocalApi(string $url): string
    {
        $host = (string) parse_url($url, PHP_URL_HOST);

        return in_array($host, ['127.0.0.1', 'localhost'], true)
            ? ' Si es la API de pruebas, arránquela con «php -S 127.0.0.1:8002 tools/mock-api/server.php» en otra terminal, o use la que viene dentro de la aplicación con INSTITUTIONAL_API_URL=mock://historia_academica/{periodo}.'
            : '';
    }

    /** @return list<array<string, mixed>> */
    private function rows(mixed $body, ?string $period = null): array
    {
        if (! is_array($body) || ! is_array($body['data'] ?? null) || ! array_is_list($body['data'])) {
            throw new SyncException('invalid', 'La respuesta de la API tiene un formato inesperado: se esperaba {"data": [...]}.');
        }

        if ($body['data'] === []) {
            throw new SyncException('empty', $period ? "La API respondió sin datos del periodo {$period}." : 'La API respondió sin estudiantes.');
        }

        return array_map(fn ($row) => is_array($row) ? $row : [], $body['data']);
    }
}
