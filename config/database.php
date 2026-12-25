<?php

return [

    'default' => env('DB_CONNECTION', 'central'),

    'connections' => [

        /*
        |----------------------------------------------------------------------
        | Central registry database
        |----------------------------------------------------------------------
        |
        | Identity, tenant status, and provisioning pointers only. No balances,
        | tax values, documents, prompts, or tenant business data whatsoever.
        |
        */

        'central' => [
            'driver' => 'sqlite',
            'database' => env('CENTRAL_DB_DATABASE', database_path('central.sqlite')),
            'prefix' => '',
            'foreign_key_constraints' => true,
            'busy_timeout' => 5000,
            'journal_mode' => 'WAL',
            'synchronous' => 'NORMAL',
            'transaction_mode' => 'IMMEDIATE',
            // Query errors on the central store (which holds session rows) must not show the bound session values.
            'mask_bindings_in_exception_messages' => true,
        ],

        /*
        |----------------------------------------------------------------------
        | Per-tenant SQLite databases
        |----------------------------------------------------------------------
        |
        | There is deliberately NO shared connection here. Tenant connections
        | are created per request/job after the registry and manifest verify
        | the authenticated session's ownership. Never add a generic "tenant"
        | or "unified" connection that code could point at another owner's
        | file through global config.
        |
        */

    ],

    'migrations' => [
        'table' => 'migrations',
        'update_date_on_publish' => true,
    ],

];
