<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Application;

interface TenancyRepositoryPort
{
    /**
     * @return list<array<string, mixed>>
     */
    public function listPublicStores(): array;

    /**
     * @return array{
     *   tenant: array<string, mixed>,
     *   plan: array<string, mixed>,
     *   subscription: array<string, mixed>|null,
     *   usage: array{products: int, staff: int, organizations: int, ordersThisMonth: int}
     * }|null
     */
    public function findTenantWithEntitlements(string $tenantId): ?array;

    /**
     * @return array<string, mixed>|null
     */
    public function findTenantBySlug(string $slug): ?array;

    /**
     * @return list<array<string, mixed>>
     */
    public function listUserTenants(string $userId): array;

    public function getMembershipRole(string $tenantId, string $userId): ?string;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createStoreWithOwner(string $userId, array $data, string $planCode): array;

    /**
     * @param  array<string, mixed>  $updates
     * @return array<string, mixed>
     */
    public function updateTenantSettings(string $tenantId, array $updates): array;

    /**
     * @return list<array<string, mixed>>
     */
    public function listStaffMembers(string $tenantId): array;

    /**
     * @return array<string, mixed>
     */
    public function upsertMembership(string $tenantId, string $userId, string $role, ?string $invitedById = null): array;
}
