<?php

return [

    'driver' => env('SESSION_DRIVER', 'database'),

    'lifetime' => (int) env('SESSION_LIFETIME', 120),

    'expire_on_close' => env('SESSION_EXPIRE_ON_CLOSE', false),

    'encrypt' => env('SESSION_ENCRYPT', false),

    'files' => storage_path('framework/sessions'),

    'connection' => env('SESSION_CONNECTION', 'central'),

    'table' => env('SESSION_TABLE', 'sessions'),

    'store' => env('SESSION_STORE'),

    'lottery' => [2, 100],

    'cookie' => env('SESSION_COOKIE', 'samian_session'),

    'path' => env('SESSION_PATH', '/'),

    /*
    |--------------------------------------------------------------------------
    | Session Cookie Domain
    |--------------------------------------------------------------------------
    |
    | AD-10 (Q2): two profiles on one host must carry independent sessions.
    | This value is intentionally locked to null (host-only). Never read a
    | domain from the environment and never share cookies across subdomains.
    |
    */

    'domain' => null,

    /*
    |--------------------------------------------------------------------------
    | HTTPS Only Cookies
    |--------------------------------------------------------------------------
    |
    | AD-10: production always sends Secure cookies. Local environment may set
    | SESSION_SECURE_COOKIE=false only when serving plain HTTP on localhost.
    |
    */

    'secure' => env('SESSION_SECURE_COOKIE', true),

    'http_only' => true,

    'same_site' => 'lax',

    'partitioned' => false,

    /*
    |----------------------------------------------------------------------
    | Per-session request serialization (ADR-0002, E01-REQ-27)
    |----------------------------------------------------------------------
    |
    | Switching workspaces and financial writes in the same session are
    | serialized: a second concurrent request from the same session waits
    | for the active one to finish (cache lock on the central connection).
    |
    */

    'block' => env('SESSION_BLOCK', true),

    'block_store' => env('SESSION_BLOCK_STORE', 'database'),

    'block_lock_seconds' => 15,

    'block_wait_seconds' => 10,

];
