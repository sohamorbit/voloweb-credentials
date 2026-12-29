<?php

use Illuminate\Support\Str;

return [

    // session driver
    'driver' => env('SESSION_DRIVER', 'database'),

    // session lifetime
    'lifetime' => (int) env('SESSION_LIFETIME', 120),

    'expire_on_close' => env('SESSION_EXPIRE_ON_CLOSE', false),

    // session encryption
    'encrypt' => env('SESSION_ENCRYPT', false),

    // session files
    'files' => storage_path('framework/sessions'),

    // database connection
    'connection' => env('SESSION_CONNECTION'),

    // session table
    'table' => env('SESSION_TABLE', 'sessions'),

    // session cache store
    'store' => env('SESSION_STORE'),

    // cleanup probability
    'lottery' => [2, 100],

    // cookie name
    'cookie' => env(
        'SESSION_COOKIE',
        Str::slug((string) env('APP_NAME', 'laravel')).'-session'
    ),

    // cookie path
    'path' => env('SESSION_PATH', '/'),

    // cookie domain
    'domain' => env('SESSION_DOMAIN'),

    // HTTPS only
    'secure' => env('SESSION_SECURE_COOKIE'),

    // HTTP only
    'http_only' => env('SESSION_HTTP_ONLY', true),

    // SameSite policy
    'same_site' => env('SESSION_SAME_SITE', 'lax'),

    // partitioned cookies
    'partitioned' => env('SESSION_PARTITIONED_COOKIE', false),

];
