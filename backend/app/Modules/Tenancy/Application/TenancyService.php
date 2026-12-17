<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Application;

use App\Modules\Governance\Contracts\GovernanceModuleApi;
use App\Modules\Identity\Contracts\IdentityModuleApi;
use App\Modules\Tenancy\Contracts\TenancyModuleApi;
use App\Modules\Tenancy\Domain\TenantPolicy;
use App\Shared\Kernel\DomainException;
use App\Shared\Kernel\Slug;
use App\Shared\Platform\Security\JwtService;

final class TenancyService implements TenancyModuleApi
{
    public function __construct(
        private readonly TenancyRepositoryPort $repo,
        private readonly JwtService $jwt,
        private readonly IdentityModuleApi $identityApi,
        private readonly GovernanceModuleApi $governanceApi,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function listPublicStores(): array
    {
        return $this->repo->listPublicStores();
    }

    /**
     * @return array{
     *   tenant: array<string, mixed>,
     *   plan: array<string, mixed>,
     *   subscription: array<string, mixed>|null,
     *   usage: array{products: int, staff: int, organizations: int, ordersThisMonth: int}
     * }
     */
    public function getTenantWithEntitlements(string $tenantId): array
    {
        $summary = $this->repo->findTenantWithEntitlements($tenantId);
        if ($summary === null) {
            throw DomainException::notFound('Storefront tenant not found.', 'TENANT_NOT_FOUND');
        }

        return $summary;
    }

    public function assertQuota(string $tenantId, string $resource): void
    {
        $summary = $this->getTenantWithEntitlements($tenantId);
        $quotas = $summary['plan']['quotas'];
        $usage = $summary['usage'];

        match ($resource) {
            'products' => TenantPolicy::assertWithinQuota('products', $usage['products'], (int) $quotas['maxProducts']),
            'staff' => TenantPolicy::assertWithinQuota('staff', $usage['staff'], (int) $quotas['maxStaff']),
            'organizations' => TenantPolicy::assertWithinQuota('organizations', $usage['organizations'], (int) $quotas['maxOrganizations']),
            'orders' => TenantPolicy::assertWithinQuota('orders', $usage['ordersThisMonth'], (int) $quotas['maxOrdersPerMonth']),
            default => null,
        };
    }

    public function assertEntitlement(string $tenantId, string $feature): void
    {
        $summary = $this->getTenantWithEntitlements($tenantId);
        $entitlements = $summary['plan']['entitlements'];
        $enabled = (bool) ($entitlements[$feature] ?? false);
        TenantPolicy::assertFeatureEnabled($feature, $enabled, (string) $summary['plan']['name']);
    }

    public function getMembershipRole(string $tenantId, string $userId): ?string
    {
        return $this->repo->getMembershipRole($tenantId, $userId);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listMyTenants(string $userId): array
    {
        return $this->repo->listUserTenants($userId);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{tenant: array<string, mixed>, role: string, token: string}
     */
    public function onboardStore(string $userId, string $userEmail, string $userGlobalRole, array $input): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '' || strlen($name) < 2) {
            throw DomainException::badRequest('Store name must be at least 2 characters.', 'INVALID_STORE_NAME');
        }

        $rawSlug = (string) ($input['slug'] ?? $name);
        $slug = (new Slug($rawSlug))->value;
        TenantPolicy::assertValidStoreSlug($slug);

        if ($this->repo->findTenantBySlug($slug) !== null) {
            throw DomainException::conflict("Storefront slug '{$slug}' is already taken.", 'SLUG_TAKEN');
        }

        $planCode = in_array((string) ($input['planCode'] ?? 'free'), ['free', 'pro', 'enterprise'], true)
            ? (string) ($input['planCode'] ?? 'free')
            : 'free';

        $tenant = $this->repo->createStoreWithOwner($userId, [
            'name' => $name,
            'slug' => $slug,
            'tagline' => isset($input['tagline']) ? trim((string) $input['tagline']) : null,
            'description' => isset($input['description']) ? trim((string) $input['description']) : null,
            'primaryColor' => (string) ($input['primaryColor'] ?? '#B44B2A'),
            'currency' => strtoupper((string) ($input['currency'] ?? 'USD')),
        ], $planCode);

        $token = $this->jwt->issueAccessToken(
            userId: $userId,
            role: $userGlobalRole,
            tenantId: (string) $tenant['id'],
            tenantRole: 'owner',
        );

        $this->governanceApi->recordAudit(
            tenantId: (string) $tenant['id'],
            actorId: $userId,
            actorEmail: $userEmail,
            action: 'tenant.onboarded',
            entityType: 'tenant',
            entityId: (string) $tenant['id'],
            metadata: ['slug' => $slug, 'planCode' => $planCode],
        );

        return [
            'tenant' => $tenant,
            'role' => 'owner',
            'token' => $token,
        ];
    }

    /**
     * @return array{tenant: array<string, mixed>, role: string, token: string}
     */
    public function switchTenant(string $userId, string $userGlobalRole, string $targetSlug): array
    {
        $slug = strtolower(trim($targetSlug));
        $tenant = $this->repo->findTenantBySlug($slug);
        if ($tenant === null) {
            throw DomainException::notFound("Storefront '{$slug}' not found.", 'TENANT_NOT_FOUND');
        }

        $role = $this->repo->getMembershipRole((string) $tenant['id'], $userId) ?? 'customer';
        if ($role === 'customer') {
            $this->repo->upsertMembership((string) $tenant['id'], $userId, 'customer');
        }

        $token = $this->jwt->issueAccessToken(
            userId: $userId,
            role: $userGlobalRole,
            tenantId: (string) $tenant['id'],
            tenantRole: $role,
        );

        return [
            'tenant' => $tenant,
            'role' => $role,
            'token' => $token,
        ];
    }

    /**
     * @param  array<string, mixed>  $updates
     * @return array<string, mixed>
     */
    public function updateTenantSettings(string $tenantId, ?string $actorRole, array $updates): array
    {
        TenantPolicy::assertCanManageTenant($actorRole);

        if (isset($updates['customDomain']) && trim((string) $updates['customDomain']) !== '') {
            $this->assertEntitlement($tenantId, 'customDomainEnabled');
        }

        return $this->repo->updateTenantSettings($tenantId, $updates);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listStaffMembers(string $tenantId): array
    {
        return $this->repo->listStaffMembers($tenantId);
    }

    /**
     * @return array<string, mixed>
     */
    public function inviteStaffMember(
        string $tenantId,
        string $actorUserId,
        string $actorEmail,
        ?string $actorRole,
        string $email,
        string $role = 'staff',
    ): array {
        TenantPolicy::assertCanManageTenant($actorRole);
        $this->assertQuota($tenantId, 'staff');

        $targetUser = $this->identityApi->findUserByEmail(strtolower(trim($email)));
        if ($targetUser === null) {
            throw DomainException::notFound("No user found with email '{$email}'.", 'USER_NOT_FOUND');
        }

        $allowedRoles = ['admin', 'manager', 'staff', 'customer'];
        if (! in_array($role, $allowedRoles, true)) {
            throw DomainException::badRequest('Invalid tenant role.', 'INVALID_ROLE');
        }

        $membership = $this->repo->upsertMembership($tenantId, $targetUser['id'], $role, $actorUserId);

        $this->governanceApi->recordAudit(
            tenantId: $tenantId,
            actorId: $actorUserId,
            actorEmail: $actorEmail,
            action: 'tenant.staff_invited',
            entityType: 'tenant_membership',
            entityId: (string) $membership['id'],
            metadata: ['targetEmail' => $email, 'role' => $role],
        );

        return $membership;
    }
}
