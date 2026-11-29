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

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // API institucional de historia académica (RF-13, RF-17 · #54). Solo lectura: la aplicación nunca escribe en ella.
    // Con HISTORIA_API_SIMULADA=true responde un simulador local (sin red) con los datos ya guardados, para desarrollo y demostración.
    'historia_academica' => [
        'url' => env('HISTORIA_API_URL'),
        'token' => env('HISTORIA_API_TOKEN'),
        'timeout' => (int) env('HISTORIA_API_TIMEOUT', 10),
        'reintentos' => (int) env('HISTORIA_API_REINTENTOS', 2),
        'simulada' => (bool) env('HISTORIA_API_SIMULADA', false),
    ],

];
