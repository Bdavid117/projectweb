<?php

namespace App\Services\AcademicHistory;

use App\Models\AcademicRecord;
use App\Models\Student;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Throwable;

/**
 * Cliente de la API institucional de historia académica (RF-13 · #54). Solo lee.
 *
 * Contrato esperado (a confirmar con la universidad; está aislado aquí para cambiarlo en un solo lugar):
 *   GET {HISTORIA_API_URL}/estudiantes/{codigo}/historia-academica
 *   Authorization: Bearer {HISTORIA_API_TOKEN}
 *   200 → {"codigo": "2020123", "periodos": [{"periodo": "2026-2", "papa": 3.8, "promedio_periodo": 4.1,
 *          "cupo_creditos": 20, "creditos_cursados": 120, "porcentaje_avance": 75.0, "numero_matricula": 7}, …]}
 *   404 → el estudiante no existe en el sistema institucional.
 *
 * Nunca lanza excepciones hacia afuera: cada situación (API caída, respuesta vacía, estudiante no encontrado, datos
 * incompletos o error de comunicación) vuelve como un ApiResult que la aplicación informa sin caerse.
 */
class AcademicHistoryClient
{
    public function __construct(private readonly HttpFactory $http)
    {
    }

    public function isConfigured(): bool
    {
        return $this->simulated() || filled(config('services.historia_academica.url'));
    }

    public function simulated(): bool
    {
        return (bool) config('services.historia_academica.simulada');
    }

    public function fetch(Student $student): ApiResult
    {
        if (! $this->isConfigured()) {
            return ApiResult::failure(ApiResult::UNAVAILABLE, 'La API institucional no está configurada (HISTORIA_API_URL en .env).');
        }

        try {
            $response = $this->request()->get('estudiantes/'.rawurlencode($student->codigo).'/historia-academica');
        } catch (ConnectionException) {
            return ApiResult::failure(ApiResult::UNAVAILABLE, 'La API institucional no está disponible en este momento.');
        } catch (Throwable $e) {
            report($e);

            return ApiResult::failure(ApiResult::ERROR, 'Error durante la comunicación con la API institucional.');
        }

        if ($response->status() === 404) {
            return ApiResult::failure(ApiResult::NOT_FOUND, "El estudiante {$student->codigo} no existe en el sistema institucional.");
        }

        if ($response->serverError()) {
            return ApiResult::failure(ApiResult::UNAVAILABLE, 'La API institucional respondió con un error interno ('.$response->status().').');
        }

        if ($response->failed()) {
            return ApiResult::failure(ApiResult::ERROR, 'La API institucional rechazó la consulta ('.$response->status().').');
        }

        $body = $response->json();

        if (! is_array($body) || ! array_key_exists('periodos', $body)) {
            return ApiResult::failure(ApiResult::ERROR, 'La API institucional devolvió una respuesta con un formato inesperado.');
        }

        if (isset($body['codigo']) && (string) $body['codigo'] !== $student->codigo) {
            return ApiResult::failure(ApiResult::ERROR, "La respuesta corresponde a otro estudiante ({$body['codigo']}).");
        }

        if (! is_array($body['periodos']) || $body['periodos'] === []) {
            return ApiResult::failure(ApiResult::EMPTY, "La API no tiene periodos registrados para el estudiante {$student->codigo}.");
        }

        return ApiResult::success(array_values(array_filter($body['periodos'], 'is_array')));
    }

    private function request(): PendingRequest
    {
        $config = config('services.historia_academica');

        $request = $this->http
            ->baseUrl($this->simulated() ? 'https://api-simulada.local/' : rtrim((string) $config['url'], '/').'/')
            ->acceptJson()
            ->when(filled($config['token']), fn (PendingRequest $r) => $r->withToken($config['token']))
            ->timeout(max(1, $config['timeout']))
            // Reintenta solo fallas de conexión y errores 5xx; un 404 es una respuesta válida y no se repite.
            ->retry(max(1, $config['reintentos'] + 1), 300, fn (Throwable $e) => $e instanceof ConnectionException
                || ($e instanceof RequestException && $e->response->serverError()), throw: false);

        if ($this->simulated()) {
            // Simulador local: responde como la API real con lo que ya está guardado, sin salir a la red ni tocar
            // el resto de peticiones HTTP de la aplicación (el stub solo vive en esta petición).
            $request->stub(collect([fn ($req) => $this->simulatedResponse($req->url())]));
        }

        return $request;
    }

    private function simulatedResponse(string $url)
    {
        preg_match('#estudiantes/([^/]+)/historia-academica#', $url, $m);
        $student = Student::where('codigo', rawurldecode($m[1] ?? ''))->first();

        if (! $student) {
            return $this->http->response(['mensaje' => 'Estudiante no encontrado'], 404);
        }

        $periods = AcademicRecord::with('term')->where('student_id', $student->id)->get()
            ->map(fn (AcademicRecord $r) => [
                'periodo' => $r->term->codigo,
                'papa' => (float) $r->papa,
                'promedio_periodo' => $r->promedio_periodo !== null ? (float) $r->promedio_periodo : null,
                'cupo_creditos' => $r->cupo_creditos,
                'creditos_cursados' => $r->creditos_cursados,
                'porcentaje_avance' => (float) $r->porcentaje_avance,
                'numero_matricula' => $r->numero_matricula,
            ])->values()->all();

        return $this->http->response(['codigo' => $student->codigo, 'periodos' => $periods]);
    }
}
