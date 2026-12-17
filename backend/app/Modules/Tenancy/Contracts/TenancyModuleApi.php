<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Contracts;

interface TenancyModuleApi
{
    /**
     * Returns plan limits and current usage counts for a tenant.
     *
     * @return array{
     *   tenant: array<string, mixed>,
     *   plan: array<string, mixed>,
     *   subscription: array<string, mixed>|null,
     *   usage: array{products: int, staff: int, organizations: int, ordersThisMonth: int}
     * }
     */
    public function getTenantWithEntitlements(string $tenantId): array;

    /**
     * Asserts that the tenant is within the plan quota for the given resource ('products'|'staff'|'organizations'|'orders').
     */
    public function assertQuota(string $tenantId, string $resource): void;

    /**
     * Asserts that a boolean plan feature entitlement (e.g. 'b2bEnabled', 'customDomainEnabled', 'analyticsEnabled') is active.
     */
    public function assertEntitlement(string $tenantId, string $feature): void;

    public function getMembershipRole(string $tenantId, string $userId): ?string;
}
