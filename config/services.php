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
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Open-Meteo no necesita API key (uso no comercial). Ver app/Services/OpenMeteoService.php
    'open_meteo' => [
        'cache_minutos' => 15,
    ],

    // Acceso con Google (Socialite). La URL de retorno debe estar registrada en Google Cloud Console.
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT', '/auth/google/callback'),
    ],

    // Asistente Yaku: Gemini con rotacion de claves (si una se queda sin cuota se usa la siguiente).
    'gemini' => [
        'modelo' => env('GEMINI_MODEL', 'gemini-3.6-flash'),
        'keys' => array_values(array_filter([
            env('GEMINI_API_KEY'), env('GEMINI_API_KEY_2'), env('GEMINI_API_KEY_3'),
            env('GEMINI_API_KEY_4'), env('GEMINI_API_KEY_5'),
        ])),
    ],

];
