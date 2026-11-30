<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    /*
     * API institucional de historia académica (RF-13). `url` es la dirección COMPLETA del servicio: una sola consulta GET devuelve a
     * todos los estudiantes, sin periodo (es la foto de hoy) y con los números como texto:
     *   200 {"data": [{"NOMBRE_LEGAL", "APELLIDO1_LEGAL", "APELLIDO2_LEGAL", "DOCUMENTO", "PAPA", "PROMEDIO_ACTUAL",
     *                  "CUPO_CREDITOS", "PORCENTAJE_AVANCE", "CANTIDAD_MATRICULAS"}, ...]}
     * `token` es opcional: solo se envía (Authorization: Bearer) si se define. Los reintentos son intentos EXTRA ante fallas de
     * conexión o errores 5xx.
     */
    'institutional_api' => [
        'url' => env('INSTITUTIONAL_API_URL'),
        'token' => env('INSTITUTIONAL_API_TOKEN'),
        'timeout' => (int) env('INSTITUTIONAL_API_TIMEOUT', 10),
        'retries' => (int) env('INSTITUTIONAL_API_RETRIES', 2),
        'retry_sleep_ms' => (int) env('INSTITUTIONAL_API_RETRY_SLEEP_MS', 300),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

];
