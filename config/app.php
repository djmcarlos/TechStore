<?php

return [
    'name' => env('APP_NAME', 'TechStore'),
    'env' => env('APP_ENV', 'production'),
    'debug' => (bool) env('APP_DEBUG', false),
    'url' => env('APP_URL', 'http://localhost'),
    'timezone' => 'UTC',
    'locale' => 'pt',
    'fallback_locale' => 'en',
    'faker_locale' => 'pt_PT',
    'cipher' => 'AES-256-CBC',
    // chave de desenvolvimento do protótipo (não há dados cifrados); em produção usar php artisan key:generate
    'key' => env('APP_KEY', 'base64:ELNMDzcjOsDUNa0Z9AteAzP42uakxiAxfjFT/VRl9pg='),
    'previous_keys' => [],
    'maintenance' => ['driver' => 'file', 'store' => 'database'],
];
