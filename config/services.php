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

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    // Pasarela de pago con tarjeta de la página comercial (Tilopay, Costa Rica).
    // Credenciales en el panel de Tilopay: Integraciones de plataforma. Pruebas y producción
    // usan el mismo host; el modo de pruebas se activa en ese panel.
    'tilopay' => [
        'api_user' => env('TILOPAY_API_USER'),
        'api_password' => env('TILOPAY_API_PASSWORD'),
        'key' => env('TILOPAY_KEY'),
        'url' => env('TILOPAY_URL', 'https://app.tilopay.com/api/v1'),
        // Sin credenciales y fuera de producción: pasarela simulada para probar el flujo completo
        'simular' => (bool) env('TILOPAY_SIMULAR', false),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
