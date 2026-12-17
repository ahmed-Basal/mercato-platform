<?php

declare(strict_types=1);

namespace App\Shared\Kernel;

final class TenantContext
{
    private ?string $tenantId = null;

    private ?string $tenantSlug = null;

    private string $isolationTier = 'pool';

    private string $planCode = 'free';

    private int $rateLimitRps = 20;

    public function bind(
        string $tenantId,
        string $tenantSlug,
        string $isolationTier = 'pool',
        string $planCode = 'free',
        int $rateLimitRps = 20,
    ): void {
        $this->tenantId = $tenantId;
        $this->tenantSlug = $tenantSlug;
        $this->isolationTier = $isolationTier;
        $this->planCode = $planCode;
        $this->rateLimitRps = max(5, $rateLimitRps);
    }

    public function clear(): void
    {
        $this->tenantId = null;
        $this->tenantSlug = null;
        $this->isolationTier = 'pool';
        $this->planCode = 'free';
        $this->rateLimitRps = 20;
    }

    public function isBound(): bool
    {
        return $this->tenantId !== null && $this->tenantId !== '';
    }

    /**
     * Fail-closed tenant ID accessor.
     */
    public function requireTenantId(): string
    {
        if (! $this->isBound() || $this->tenantId === null) {
            throw DomainException::forbidden(
                'Tenant context is not bound for this request.',
                'TENANT_CONTEXT_MISSING'
            );
        }

        return $this->tenantId;
    }

    public function tenantId(): ?string
    {
        return $this->tenantId;
    }

    public function tenantSlug(): ?string
    {
        return $this->tenantSlug;
    }

    public function isolationTier(): string
    {
        return $this->isolationTier;
    }

    public function planCode(): string
    {
        return $this->planCode;
    }

    public function rateLimitRps(): int
    {
        return $this->rateLimitRps;
    }
}
