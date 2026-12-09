<?php

/**
 * Servidor de la API institucional de pruebas. Se arranca con:
 *
 *   php -S 127.0.0.1:8002 tools/mock-api/server.php
 *
 * y se usa con INSTITUTIONAL_API_URL=http://127.0.0.1:8002/historia_academica/{periodo} (cualquier ruta sirve; si termina en un periodo, p. ej.
 * …/2026_1, contesta ese periodo; se puede añadir ?escenario=vacio, etc.).
 * Cada petición que recibe se imprime en esta terminal: si el proyecto sincroniza y aquí no aparece nada, no está llegando.
 *
 *   MOCK_API_DOCUMENTS="1088000001,1088000002"   documentos que devuelve (por defecto, los de la siembra de demostración)
 *   MOCK_API_TOKEN=secreto                       si se define, exige «Authorization: Bearer secreto» (el servicio real no pide token)
 */

require __DIR__.'/MockInstitutionalApi.php';

$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
parse_str((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_QUERY), $query);
$documents = array_values(array_filter(array_map('trim', explode(',', (string) getenv('MOCK_API_DOCUMENTS')))));

if (MockInstitutionalApi::isSlow($query)) {
    sleep(3);
}

$api = new MockInstitutionalApi((string) getenv('MOCK_API_TOKEN'), $documents ?: MockInstitutionalApi::DEFAULT_DOCUMENTS);
$response = $api->handle($_SERVER['REQUEST_METHOD'] ?? 'GET', function_exists('getallheaders') ? getallheaders() : [], $query, $path);

// A la consola del servidor: hora, consulta, respuesta y cuántos estudiantes entregó.
error_log(sprintf(
    '[API de pruebas] %s %s %s%s -> %d%s',
    date('H:i:s'),
    $_SERVER['REQUEST_METHOD'] ?? 'GET',
    $path,
    isset($query['escenario']) ? ' (escenario: '.$query['escenario'].')' : '',
    $response['status'],
    isset($response['body']['data']) ? ' ('.count($response['body']['data']).' estudiantes)' : '',
));

http_response_code($response['status']);
header('Content-Type: application/json; charset=utf-8');
echo json_encode($response['body'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
