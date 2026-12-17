<?php

declare(strict_types=1);

return [
    'api_path' => 'api/v1',
    'api_domain' => null,
    'export_path' => 'api.json',
    'info' => [
        'version' => '1.0.0',
        'description' => 'Mercato Multi-Tenant Commerce SaaS & B2B Workspaces REST API (Laravel 12 Modular Monolith + PostgreSQL FORCE RLS + Dual-Layer Stripe).',
    ],
    'ui' => [
        'title' => 'Mercato API Docs',
        'theme' => 'light',
        'hide_try_it' => false,
        'layout' => 'responsive',
    ],
    'servers' => null,
    'middleware' => ['web'],
];
