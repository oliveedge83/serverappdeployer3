<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Web Server Options
    |--------------------------------------------------------------------------
    |
    | Define the available web server stacks that can be provisioned.
    | The key is used for identification in the provisioning process.
    |
    */
    'web_servers' => [
        'openlitespeed' => [
            'name' => 'OpenLiteSpeed',
            'description' => 'High-performance, lightweight HTTP server with caching.',
        ],
        'nginx' => [
            'name' => 'Nginx',
            'description' => 'Robust, high-performance web server and reverse proxy.',
        ],
        'apache2' => [
            'name' => 'Apache',
            'description' => 'Widely-used, stable, and flexible web server.',
        ],
        'mern' => [
            'name' => 'MERN',
            'description' => 'Node.js runtime for MERN stack applications.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Application Registry
    |--------------------------------------------------------------------------
    |
    | A list of one-click applications that can be deployed.
    | `framework` should match the ServerAvatar internal name.
    | `status` can be 'supported' or 'coming_soon'.
    |
    */
    'applications' => [
        'wordpress' => [
            'name' => 'WordPress',
            'framework' => 'wordpress',
            'web_servers' => ['openlitespeed', 'nginx', 'apache2'],
            'database_types' => ['mysql'],
            'php_versions' => ['8.2', '8.1', '8.0'],
            'status' => 'supported',
            'description' => 'The world\'s most popular content management system.',
        ],
        'joomla' => [
            'name' => 'Joomla',
            'framework' => 'joomla',
            'web_servers' => ['openlitespeed', 'nginx', 'apache2'],
            'database_types' => ['mysql'],
            'status' => 'coming_soon',
            'description' => 'A flexible and powerful CMS for complex websites.',
        ],
        'mautic' => [
            'name' => 'Mautic',
            'framework' => 'mautic',
            'web_servers' => ['openlitespeed', 'nginx', 'apache2'],
            'database_types' => ['mysql'],
            'status' => 'supported', // As per spec for Phase 1
            'description' => 'Open-source marketing automation platform.',
        ],
        'prestashop' => [
            'name' => 'PrestaShop',
            'framework' => 'prestashop',
            'web_servers' => ['openlitespeed', 'nginx', 'apache2'],
            'database_types' => ['mysql'],
            'status' => 'coming_soon',
            'description' => 'A feature-rich, open-source e-commerce solution.',
        ],
        'akaunting' => [
            'name' => 'Akaunting',
            'framework' => 'akaunting',
            'web_servers' => ['openlitespeed', 'nginx', 'apache2'],
            'database_types' => ['mysql'],
            'status' => 'coming_soon',
            'description' => 'Free and open-source accounting software.',
        ],
        'craftcms' => [
            'name' => 'Craft CMS',
            'framework' => 'craftcms',
            'web_servers' => ['openlitespeed', 'nginx', 'apache2'],
            'database_types' => ['mysql', 'postgresql'],
            'status' => 'coming_soon',
            'description' => 'A flexible, user-friendly CMS for creating custom digital experiences.',
        ],
        'statamic' => [
            'name' => 'Statamic',
            'framework' => 'statamic',
            'web_servers' => ['openlitespeed', 'nginx', 'apache2'],
            'database_types' => [],
            'status' => 'coming_soon',
            'description' => 'A modern, flat-file CMS built on Laravel.',
        ],
        'nextcloud' => [
            'name' => 'Nextcloud',
            'framework' => 'nextcloud',
            'web_servers' => ['openlitespeed', 'nginx', 'apache2'],
            'database_types' => ['mysql', 'postgresql'],
            'status' => 'coming_soon',
            'description' => 'A suite of client-server software for creating and using file hosting services.',
        ],
        'moodle' => [
            'name' => 'Moodle',
            'framework' => 'moodle',
            'web_servers' => ['openlitespeed', 'nginx', 'apache2'],
            'database_types' => ['mysql', 'postgresql'],
            'status' => 'coming_soon',
            'description' => 'A free and open-source learning management system.',
        ],
        'phpmyadmin' => [
            'name' => 'phpMyAdmin',
            'framework' => 'phpmyadmin',
            'web_servers' => ['openlitespeed', 'nginx', 'apache2'],
            'database_types' => [],
            'status' => 'coming_soon',
            'description' => 'A classic web-based interface for managing MySQL databases.',
        ],
        'n8n' => [
            'name' => 'n8n',
            'framework' => 'n8n',
            'web_servers' => ['mern'],
            'database_types' => [],
            'status' => 'coming_soon',
            'description' => 'Extendable workflow automation tool.',
        ],
        'uptimekuma' => [
            'name' => 'Uptime Kuma',
            'framework' => 'uptimekuma',
            'web_servers' => ['mern'],
            'database_types' => [],
            'status' => 'coming_soon',
            'description' => 'A fancy self-hosted monitoring tool.',
        ],
        'nodered' => [
            'name' => 'Node-RED',
            'framework' => 'nodered',
            'web_servers' => ['mern'],
            'database_types' => [],
            'status' => 'coming_soon',
            'description' => 'Low-code programming for event-driven applications.',
        ],
        'nodebb' => [
            'name' => 'NodeBB',
            'framework' => 'nodebb',
            'web_servers' => ['mern'],
            'database_types' => ['redis', 'mongodb'],
            'status' => 'coming_soon',
            'description' => 'Node.js based forum software for the modern web.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Credential Generation
    |--------------------------------------------------------------------------
    |
    | Define default parameters for automatically generated credentials.
    |
    */
    'credentials' => [
        'default_length' => 12,
        'charset' => 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789',
        'min_password_length' => 8,
        'min_username_length' => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Queue Configuration
    |--------------------------------------------------------------------------
    |
    | Configure the queue connection, timeout, and retry strategy for the
    | long-running provisioning job.
    |
    */
    'queue' => [
        'connection' => env('PROVISIONING_QUEUE_CONNECTION', 'database'),
        'name' => 'provisioning',
        'timeout' => 3600,
        'tries' => 3,
        'backoff' => [300, 600, 1200], // In seconds
    ],
];
