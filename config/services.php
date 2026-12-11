<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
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

    // Bot de avisos. El token va solo en variables de entorno, nunca en el código.
    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'bot_username' => env('TELEGRAM_BOT_USERNAME', 'plsapobla_bot'),
        'chat_id' => env('TELEGRAM_CHAT_ID'),
    ],

    // Supabase Storage (PDF de órdenes de servicio). La clave anónima basta con las políticas del bucket.
    'supabase' => [
        'url' => rtrim((string) env('SUPABASE_URL', ''), '/'),
        'key' => env('SUPABASE_KEY'),
        'bucket_ordenes' => env('SUPABASE_BUCKET_ORDENES', 'ordenes-servicio'),
    ],

    // PIN extra para entrar en Configuraciones y Configuración web (vacío = sin PIN).
    'configuraciones_pin' => env('CONFIGURACIONES_PIN', ''),

];
