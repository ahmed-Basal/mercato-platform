<?php

declare(strict_types=1);

use App\Modules\Governance\Domain\AuditRedactor;
use App\Shared\Kernel\Money;

it('rotates refresh tokens and revokes the entire token family when token reuse is detected', function (): void {
    $login = $this->withHeader('x-tenant-slug', 'mercato')
        ->postJson('/api/v1/auth/login', [
            'email' => 'ahmed@mercato.io',
            'password' => 'userpassword123',
        ])->assertOk();

    $refresh1 = (string) $login->json('refreshToken');
    expect($refresh1)->not->toBeEmpty();

    // Legitimate rotation -> issues refresh2 and revokes refresh1
    $rot1 = $this->withHeader('x-tenant-slug', 'mercato')
        ->postJson('/api/v1/auth/refresh', ['refreshToken' => $refresh1])
        ->assertOk();
    $refresh2 = (string) $rot1->json('refreshToken');
    expect($refresh2)->not->toBe($refresh1);

    // Reusing refresh1 (stolen token replay) -> 401 REFRESH_TOKEN_REUSE & revokes entire family including refresh2!
    $this->withHeader('x-tenant-slug', 'mercato')
        ->postJson('/api/v1/auth/refresh', ['refreshToken' => $refresh1])
        ->assertUnauthorized()
        ->assertJsonPath('code', 'REFRESH_TOKEN_REUSE');

    // Now even refresh2 MUST be rejected because the family was revoked
    $this->withHeader('x-tenant-slug', 'mercato')
        ->postJson('/api/v1/auth/refresh', ['refreshToken' => $refresh2])
        ->assertUnauthorized();
});

it('enforces scoped API key route and HTTP method permissions', function (): void {
    $login = $this->withHeader('x-tenant-slug', 'mercato')
        ->postJson('/api/v1/auth/login', [
            'email' => 'admin@mercato.io',
            'password' => 'adminpassword123',
        ])->assertOk();
    $token = (string) $login->json('token');

    $keyRes = $this->withHeader('x-tenant-slug', 'mercato')
        ->withToken($token)
        ->postJson('/api/v1/apikeys', [
            'name' => 'Read-Only Orders Integration',
            'permissions' => [
                ['route' => '/api/v1/orders', 'methods' => ['GET']],
            ],
        ])->assertCreated();
    $rawKey = (string) $keyRes->json('data.rawKey');

    // Allowed: GET /api/v1/orders
    $this->withHeader('x-tenant-slug', 'mercato')
        ->withHeader('X-API-Key', $rawKey)
        ->getJson('/api/v1/orders')
        ->assertOk();

    // Forbidden: GET /api/v1/users (not in API key route scope)
    $this->withHeader('x-tenant-slug', 'mercato')
        ->withHeader('X-API-Key', $rawKey)
        ->getJson('/api/v1/users')
        ->assertForbidden()
        ->assertJsonPath('code', 'API_KEY_FORBIDDEN');
});

it('blocks manager role from owner/admin-only users and audit-logs endpoints', function (): void {
    $mgrLogin = $this->withHeader('x-tenant-slug', 'mercato')
        ->postJson('/api/v1/auth/login', [
            'email' => 'manager@mercato.io',
            'password' => 'managerpassword123',
        ])->assertOk();
    $mgrToken = (string) $mgrLogin->json('token');

    // Manager CAN view dashboard analytics
    $this->withHeader('x-tenant-slug', 'mercato')
        ->withToken($mgrToken)
        ->getJson('/api/v1/dashboard/analytics')
        ->assertOk();

    // Manager is BLOCKED (403) from /users and /audit-logs
    $this->withHeader('x-tenant-slug', 'mercato')
        ->withToken($mgrToken)
        ->getJson('/api/v1/users')
        ->assertForbidden();

    $this->withHeader('x-tenant-slug', 'mercato')
        ->withToken($mgrToken)
        ->getJson('/api/v1/audit-logs')
        ->assertForbidden();
});

it('exposes operational probes (/health, /ready, /metrics) and performs exact Money & AuditRedactor logic', function (): void {
    $this->getJson('/health')->assertOk()->assertJsonPath('status', 'ok');
    $this->getJson('/ready')->assertOk()->assertJsonPath('checks.database', 'up');
    $this->get('/metrics')->assertOk()->assertSee('mercato_process_memory_bytes');

    $price = Money::fromDollars(19.99);
    expect($price->multiply(3)->toDollars())->toBe(59.97);
    expect($price->percentage(10)->toDollars())->toBe(2.0);

    $redacted = AuditRedactor::redact([
        'email' => 'test@mercato.io',
        'password' => 'supersecret',
        'nested' => ['token' => 'jwt_123', 'safe' => 'ok'],
    ]);
    expect($redacted['password'])->toBe('[REDACTED]');
    expect($redacted['nested']['token'])->toBe('[REDACTED]');
    expect($redacted['nested']['safe'])->toBe('ok');
});
