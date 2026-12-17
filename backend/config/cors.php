<?php

declare(strict_types=1);

return [
    'paths' => ['api/*', 'health', 'ready', 'metrics', 'webhook-checkout'],
    'allowed_methods' => ['*'],
    'allowed_origins' => array_values(array_filter(array_map(
        static fn (string $v): string => trim($v),
        explode(',', (string) env('ALLOWED_ORIGINS', 'http://localhost:3000,http://127.0.0.1:3000'))
    ))),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => ['X-Tenant-Slug', 'X-Tenant-Plan', 'X-Isolation-Tier'],
    'max_age' => 0,
    'supports_credentials' => true,
];
