<?php

namespace App\Services\Sync;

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
 * No trae el periodo: es una foto de hoy (ver AcademicSync). Reintenta las fallas transitorias (conexión y 5xx); una credencial
 * inválida o una dirección inexistente no se reintentan. El token es opcional: solo se envía si está definido.
 */
class InstitutionalApiClient
{
    public function isConfigured(): bool
    {
        return filled(config('services.institutional_api.url'));
    }

    /**
     * Filas tal como las entrega la API (sin validar sus campos): una por estudiante.
     *
     * @return list<array<string, mixed>>
     *
     * @throws SyncException
     */
    public function snapshot(): array
    {
        if (! $this->isConfigured()) {
            throw new SyncException('not_configured', 'La API institucional no está configurada (defina INSTITUTIONAL_API_URL).');
        }

        $config = config('services.institutional_api');
        $token = (string) ($config['token'] ?? '');

        try {
            $request = Http::acceptJson()->timeout((int) $config['timeout'])->retry(
                (int) $config['retries'] + 1,
                (int) $config['retry_sleep_ms'],
                fn ($exception) => $exception instanceof ConnectionException
                    || ($exception instanceof RequestException && ($exception->response->serverError() || $exception->response->status() === 429)),
                throw: false,
            );

            $response = ($token !== '' ? $request->withToken($token) : $request)->get((string) $config['url']);
        } catch (ConnectionException $e) {
            throw new SyncException('connection', 'No se pudo conectar con la API institucional: '.Str::limit($e->getMessage(), 140), $e);
        }

        $status = $response->status();

        return match (true) {
            $status === 404 => throw new SyncException('not_found', 'La dirección de la API institucional no existe (HTTP 404). Revise INSTITUTIONAL_API_URL.'),
            in_array($status, [401, 403], true) => throw new SyncException('unauthorized', "La API institucional rechazó las credenciales (HTTP {$status}). Revise INSTITUTIONAL_API_TOKEN."),
            $status >= 500 || $status === 429 => throw new SyncException('unavailable', "La API institucional no está disponible (HTTP {$status})."),
            $response->failed() => throw new SyncException('rejected', "La API rechazó la consulta (HTTP {$status})."),
            default => $this->rows($response->json()),
        };
    }

    /** @return list<array<string, mixed>> */
    private function rows(mixed $body): array
    {
        if (! is_array($body) || ! is_array($body['data'] ?? null) || ! array_is_list($body['data'])) {
            throw new SyncException('invalid', 'La respuesta de la API tiene un formato inesperado: se esperaba {"data": [...]}.');
        }

        if ($body['data'] === []) {
            throw new SyncException('empty', 'La API respondió sin estudiantes.');
        }

        return array_map(fn ($row) => is_array($row) ? $row : [], $body['data']);
    }
}
