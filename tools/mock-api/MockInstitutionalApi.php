<?php

/**
 * API institucional de PRUEBAS (RF-13). Solo para desarrollo: imita el servicio real con datos inventados.
 *
 * El servicio real entrega a TODOS los estudiantes con una sola consulta GET, con los números como texto. El cuerpo no trae el
 * periodo, pero el servicio lo lleva en la dirección y da datos distintos por periodo:
 *
 *   GET {cualquier ruta}            la foto de siempre (se usa tal cual)
 *   GET …/historia_academica/2026_1 los datos de ese periodo
 *   200 {"data": [{"NOMBRE_LEGAL", "APELLIDO1_LEGAL", "APELLIDO2_LEGAL", "DOCUMENTO", "PAPA", "PROMEDIO_ACTUAL",
 *                  "CUPO_CREDITOS", "PORCENTAJE_AVANCE", "CANTIDAD_MATRICULAS"}, ...]}
 *
 * Los valores salen del documento (el mismo documento da siempre lo mismo), así que probar dos veces da lo mismo y se puede comprobar
 * que la sincronización es idempotente. Si la dirección termina en un periodo («2026_1»), los valores salen del documento Y del periodo
 * (otro periodo, otros valores) y solo se devuelven los estudiantes que ya habían ingresado: los documentos de la demostración llevan su año
 * de ingreso («10» + 2020 + …); uno sin año de ingreso razonable se devuelve siempre. El token es opcional, como en el servicio real: solo se exige si se arranca con uno.
 *
 * Escenarios de error, añadiendo `?escenario=…` a la URL configurada:
 *   vacio    -> {"data": []}
 *   invalido -> el primer documento con PAPA fuera de rango, el segundo con avance fuera de rango y una fila sin documento
 *   formato  -> JSON sin la clave "data"
 *   500      -> error del servidor
 *   401      -> credenciales rechazadas
 *   lento    -> responde tras 3 segundos
 *
 * No depende de Laravel: se ejecuta con `php -S` (ver server.php) y se prueba desde tests/Feature/MockInstitutionalApiTest.php.
 */
final class MockInstitutionalApi
{
    /** Los documentos de la siembra de demostración del proyecto. */
    public const DEFAULT_DOCUMENTS = ['102019087', '102020123', '102021045', '102021098', '102022011', '102022076', '102023019', '102023044'];

    /**
     * @param  string  $token  si no está vacío, se exige «Authorization: Bearer {token}»
     * @param  list<string>  $documents  documentos que devuelve
     */
    public function __construct(private readonly string $token = '', private readonly array $documents = self::DEFAULT_DOCUMENTS) {}

    /**
     * @param  array<string, string>  $headers  cabeceras de la petición (nombres en cualquier capitalización)
     * @param  array<string, string>  $query  parámetros de la dirección
     * @param  string  $path  ruta de la dirección; si termina en un periodo («…/2026_1») se contesta para ese periodo
     * @return array{status: int, body: array<string, mixed>}
     */
    public function handle(string $method, array $headers = [], array $query = [], string $path = ''): array
    {
        $scenario = (string) ($query['escenario'] ?? '');

        if ($method !== 'GET') {
            return ['status' => 405, 'body' => ['mensaje' => 'Solo se acepta GET.']];
        }

        if ($scenario === '401' || ($this->token !== '' && ! hash_equals('Bearer '.$this->token, $this->header($headers, 'Authorization')))) {
            return ['status' => 401, 'body' => ['mensaje' => 'Credenciales inválidas.']];
        }

        return match ($scenario) {
            '500' => ['status' => 500, 'body' => ['mensaje' => 'Error interno simulado.']],
            'vacio' => ['status' => 200, 'body' => ['data' => []]],
            'formato' => ['status' => 200, 'body' => ['resultado' => 'sin la clave data']],
            'invalido' => ['status' => 200, 'body' => ['data' => $this->invalid()]],
            default => ['status' => 200, 'body' => ['data' => $this->rowsFor(self::period($path))]],
        };
    }

    public static function isSlow(array $query): bool
    {
        return ($query['escenario'] ?? '') === 'lento';
    }

    /** El periodo con que termina la ruta («/historia_academica/2026_1» es [2026, '2026_1']); null si no termina en uno. */
    private static function period(string $path): ?array
    {
        return preg_match('#(?:^|/)((\d{4})_[12])/?$#', $path, $found) === 1 ? [(int) $found[2], $found[1]] : null;
    }

    /**
     * @param  array{0: int, 1: string}|null  $period  [año, «2026_1»]
     * @return list<array<string, int|string>>
     */
    private function rowsFor(?array $period): array
    {
        $documents = $this->documents;

        if ($period !== null) {
            // Solo quienes ya habían ingresado: «10» + año de ingreso + …; sin un año razonable no hay con qué filtrar.
            $documents = array_values(array_filter($documents, function (string $document) use ($period): bool {
                $year = preg_match('/^10(\d{4})/', $document, $found) === 1 ? (int) $found[1] : 0;

                return $year < 2000 || $year > 2100 || $year <= $period[0];
            }));
        }

        return array_map(fn (string $document) => $this->row($document, $period[1] ?? null), $documents);
    }

    /** @return array<string, int|string> una fila con la forma del servicio real */
    private function row(string $document, ?string $period = null): array
    {
        $seed = crc32($period === null ? $document : $document.'|'.$period);

        return [
            'NOMBRE_LEGAL' => 'Prueba',
            'APELLIDO1_LEGAL' => 'Simulado',
            'APELLIDO2_LEGAL' => 'Mock',
            'DOCUMENTO' => $document,
            'PAPA' => number_format(3 + ($seed % 200) / 100, 2, '.', ''),                       // 3,00 a 4,99
            'PROMEDIO_ACTUAL' => number_format(3 + (($seed >> 3) % 201) / 100, 2, '.', ''),      // 3,00 a 5,00
            'CUPO_CREDITOS' => 8 + $seed % 15,                                                   // 8 a 22
            'PORCENTAJE_AVANCE' => number_format(5 + (($seed >> 5) % 9500) / 100, 2, '.', ''),   // 5,00 a 99,99
            'CANTIDAD_MATRICULAS' => (string) (1 + $seed % 12),                                  // 1 a 12
        ];
    }

    /** @return list<array<string, int|string>> */
    private function invalid(): array
    {
        $rows = array_map($this->row(...), array_slice($this->documents, 0, 3));
        $rows[0]['PAPA'] = '7.50';                  // fuera de rango
        $rows[1]['PORCENTAJE_AVANCE'] = '140.00';   // fuera de rango
        $rows[] = ['NOMBRE_LEGAL' => 'Sin', 'APELLIDO1_LEGAL' => 'Documento', 'APELLIDO2_LEGAL' => '', 'DOCUMENTO' => '', 'PAPA' => '3.50'];

        return $rows;
    }

    /** @param  array<string, string>  $headers */
    private function header(array $headers, string $name): string
    {
        foreach ($headers as $key => $value) {
            if (strcasecmp((string) $key, $name) === 0) {
                return (string) $value;
            }
        }

        return '';
    }
}
