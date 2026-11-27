<?php
return [
    'name' => env('APP_NAME', 'Sistema Auxiliares FICCT'),
    'env' => env('APP_ENV', 'production'),
    'debug' => (bool) env('APP_DEBUG', false),
    'url' => env('APP_URL', 'http://localhost:8000'),
    'locale' => env('APP_LOCALE', 'es'),
    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'es'),
    'timezone' => env('APP_TIMEZONE', 'America/La_Paz'),
    'cipher' => 'AES-256-CBC',
    'key' => env('APP_KEY'),
];
