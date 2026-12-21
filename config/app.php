<?php

return [

    'name' => env('APP_NAME', 'เสมียน'),

    'env' => env('APP_ENV', 'production'),

    'debug' => (bool) env('APP_DEBUG', false),

    'url' => env('APP_URL', 'https://samian.test'),

    'timezone' => 'Asia/Bangkok',

    'locale' => env('APP_LOCALE', 'th'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', '')),
        ),
    ],

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Tenant database storage root
    |--------------------------------------------------------------------------
    |
    | Every TenantAccount owns one SQLite file plus a manifest below this root.
    | Code never accepts a path from a request or an AI agent; the path is
    | derived from a validated UUID and verified against the central registry.
    |
    */

    'tenant_storage_path' => env('TENANT_STORAGE_PATH', storage_path('tenants')),

    /*
    |--------------------------------------------------------------------------
    | Central registry connection
    |--------------------------------------------------------------------------
    |
    | The central registry stores identity, tenant status, and provisioning
    | pointers only. It never stores balances, tax values, documents, or prompts.
    |
    */

    'central_connection' => env('CENTRAL_DB_CONNECTION', 'central'),

];
