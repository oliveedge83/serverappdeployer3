<?php

return [
    /*
    |--------------------------------------------------------------------------
    | ServerAvatar API Configuration
    |--------------------------------------------------------------------------
    |
    | This file is for storing the configuration for the ServerAvatar API.
    | You can obtain an API token from your ServerAvatar account settings.
    |
    */

    'api_token' => env('SERVERAVATAR_API_TOKEN'),

    'organization_id' => env('SERVERAVATAR_ORG_ID'),

    'base_url' => env('SERVERAVATAR_BASE_URL', 'https://api.serveravatar.com'),

    /*
    |--------------------------------------------------------------------------
    | API Rate Limiting & Backoff
    |--------------------------------------------------------------------------
    |
    | Configure the client-side rate limiter and backoff strategy for API
    | requests to avoid hitting the ServerAvatar API rate limit.
    |
    */

    'rate_limit' => [
        'requests_per_minute' => env('SERVERAVATAR_RATE_LIMIT', 120),
        'backoff_multiplier' => 2,
    ],

    /*
    |--------------------------------------------------------------------------
    | Request Timeouts & Polling
    |--------------------------------------------------------------------------
    |
    | Define the maximum time to wait for long-running operations like server
    | creation and application deployment, and the interval for polling status.
    |
    */

    'timeout' => [
        'server_creation' => 1200, // in seconds
        'app_deployment' => 600,  // in seconds
        'polling_interval' => [
            'server' => 5, // in seconds
            'app' => 10,   // in seconds
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Hetzner Cloud Provider Configuration
    |--------------------------------------------------------------------------
    |
    | If you are using Hetzner as a cloud provider through ServerAvatar,
    | specify your Hetzner provider ID and the available server plans.
    |
    */

    'hetzner' => [
        'provider_id' => env('HETZNER_PROVIDER_ID'),
        'plans' => [
            'cx11' => [
                'name' => 'CX11',
                'ram' => '2 GB',
                'cpu' => '1 vCPU',
                'storage' => '20 GB',
                'price' => '€3.79',
            ],
            'cx21' => [
                'name' => 'CX21',
                'ram' => '4 GB',
                'cpu' => '2 vCPU',
                'storage' => '40 GB',
                'price' => '€6.54',
            ],
            'cx31' => [
                'name' => 'CX31',
                'ram' => '8 GB',
                'cpu' => '2 vCPU',
                'storage' => '80 GB',
                'price' => '€12.84',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Cache TTLs
    |--------------------------------------------------------------------------
    |
    | Define the cache lifetime in seconds for frequently accessed but
    | rarely changing data from the ServerAvatar API.
    |
    */

    'cache' => [
        'regions' => 3600,
        'languages' => 3600,
        'timezones' => 3600,
    ],
];
