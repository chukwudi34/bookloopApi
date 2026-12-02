<?php

$frontendUrl = rtrim((string) env('FRONTEND_URL', 'http://localhost:3000'), '/');

return [

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_filter([
        $frontendUrl,
        'http://localhost:3000',
        'http://127.0.0.1:3000',
        env('FRONTEND_URL_ALT'),
    ])),

    // Any localhost port is allowed in local development so the web app can be
    // previewed from dev, preview and test servers. Production stays explicit.
    'allowed_origins_patterns' => env('APP_ENV', 'production') === 'local'
        ? ['#^http://(localhost|127\.0\.0\.1)(:\d+)?$#']
        : [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,

];
