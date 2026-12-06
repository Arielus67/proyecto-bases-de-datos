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

    // Pasarela de pago con tarjeta de la página comercial (ONVO Pay, Costa Rica).
    // La llave secreta decide el modo: onvo_test_secret_key_… (pruebas) u onvo_live_secret_key_….
    // PayPal: pago de los planes en dólares (developer.paypal.com → Apps & Credentials → app REST)
    'paypal' => [
        'activo' => (bool) env('PAYPAL_ACTIVO', true),
        'client_id' => env('PAYPAL_CLIENT_ID'),
        'secret' => env('PAYPAL_SECRET'),
        // sandbox (cuentas de prueba) o live (cobra de verdad)
        'modo' => env('PAYPAL_MODO', 'sandbox'),
        // Solo desarrollo: sin credenciales, un pago simulado que se aprueba o rechaza a mano
        'simular' => (bool) env('PAYPAL_SIMULAR', false),
    ],

    'onvo' => [
        // Interruptor general: con false no se ofrece el pago con tarjeta (ni el simulado) aunque haya
        // llaves, y la contratación se coordina por WhatsApp o correo (p. ej. mientras ONVO aprueba la cuenta)
        'activo' => (bool) env('ONVO_ACTIVO', true),
        'secret_key' => env('ONVO_SECRET_KEY'),
        // Llave pública: la usa el formulario de ONVO en el navegador
        'public_key' => env('ONVO_PUBLIC_KEY'),
        'webhook_secret' => env('ONVO_WEBHOOK_SECRET'),
        'url' => env('ONVO_URL', 'https://api.onvopay.com/v1'),
        // Sin llave y fuera de producción: pasarela simulada para probar el flujo completo
        'simular' => (bool) env('ONVO_SIMULAR', false),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
