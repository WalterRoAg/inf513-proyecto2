<?php

return [
    'mode' => env('STRIPE_MODE', 'simulated'),
    'key' => env('STRIPE_KEY'),
    'secret' => env('STRIPE_SECRET'),
    'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    'checkout_return_url' => env('STRIPE_CHECKOUT_RETURN_URL', 'http://127.0.0.1:5173/pagos'),
    'currency' => env('STRIPE_CURRENCY', 'bob'),
    'fallback_currency' => env('STRIPE_FALLBACK_CURRENCY', 'usd'),
    'rates' => [
        'usd' => env('STRIPE_TEST_RATE_USD'),
        'configured' => env('STRIPE_TEST_RATE_CONFIGURED'),
    ],
    'minor_exponent' => (int) env('STRIPE_TEST_MINOR_EXPONENT', 2),
];
