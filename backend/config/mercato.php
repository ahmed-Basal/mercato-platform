<?php

declare(strict_types=1);

return [
    'default_tenant_slug' => env('DEFAULT_TENANT_SLUG', 'mercato'),
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:3000'),
    'allowed_origins' => array_values(array_filter(array_map(
        static fn (string $v): string => trim($v),
        explode(',', (string) env('ALLOWED_ORIGINS', 'http://localhost:3000,http://127.0.0.1:3000'))
    ))),

    'jwt' => [
        'secret' => (string) env('JWT_SECRET', 'mercato_fallback_secret_change_in_production_64_chars'),
        'access_ttl' => (int) env('JWT_ACCESS_TTL', 3600),
        'refresh_ttl' => (int) env('JWT_REFRESH_TTL', 604800),
        'issuer' => env('APP_URL', 'http://127.0.0.1:8000'),
    ],

    'commerce' => [
        'currency' => (string) env('CURRENCY', 'USD'),
        'shipping_fee_cents' => (int) round(((float) env('SHIPPING_FEE', 10)) * 100),
        'free_shipping_threshold_cents' => (int) round(((float) env('FREE_SHIPPING_THRESHOLD', 100)) * 100),
        'tax_rate' => (float) env('TAX_RATE', 0),
        'reservation_ttl_minutes' => (int) env('RESERVATION_TTL_MINUTES', 30),
    ],

    'stripe' => [
        'secret' => env('STRIPE_SECRET') ?: null,
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET') ?: null,
    ],

    'brevo' => [
        'api_key' => env('BREVO_API_KEY') ?: null,
        'sender_email' => env('BREVO_SENDER_EMAIL', env('MAIL_FROM_ADDRESS', 'noreply@mercato.io')),
        'sender_name' => env('BREVO_SENDER_NAME', env('MAIL_FROM_NAME', 'Mercato')),
        'api_url' => env('BREVO_API_URL', 'https://api.brevo.com/v3/smtp/email'),
        'force_in_testing' => false,
    ],

    'metrics' => [
        'token' => env('METRICS_TOKEN') ?: null,
    ],

    'rls_app_user' => env('DB_RLS_APP_USER', 'mercato_app'),
    'rls_app_password' => env('DB_RLS_APP_PASSWORD', 'mercato_app_pass'),
];
