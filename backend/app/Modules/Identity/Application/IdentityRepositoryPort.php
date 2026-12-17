<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

interface IdentityRepositoryPort
{
    /**
     * @return array<string, mixed>|null
     */
    public function findUserById(string $userId): ?array;

    /**
     * @return array<string, mixed>|null
     */
    public function findUserByEmail(string $email, bool $includeSecrets = false): ?array;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createUser(array $data, ?string $tenantId = null, string $tenantRole = 'customer'): array;

    /**
     * @param  array<string, mixed>  $updates
     * @return array<string, mixed>
     */
    public function updateUser(string $userId, array $updates): array;

    public function deleteUser(string $userId): void;

    /**
     * @return list<array<string, mixed>>
     */
    public function listUsers(?string $search = null): array;

    public function storeRefreshToken(
        string $userId,
        string $tokenHash,
        string $familyId,
        int $ttlSeconds,
        ?string $userAgent,
        ?string $ip,
    ): void;

    /**
     * @return array<string, mixed>|null
     */
    public function findRefreshTokenByHash(string $tokenHash): ?array;

    public function revokeRefreshTokenById(string $id): void;

    public function revokeRefreshTokenFamily(string $familyId): void;

    public function revokeAllUserRefreshTokens(string $userId): void;

    public function getTenantRole(string $tenantId, string $userId): ?string;

    public function ensureTenantCustomerMembership(string $tenantId, string $userId): string;

    /**
     * @return array<string, mixed>|null
     */
    public function findUserByEmailVerifyToken(string $tokenHash): ?array;

    /**
     * @return list<array<string, mixed>>
     */
    public function listAddresses(string $userId): array;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function addAddress(string $userId, array $data): array;

    public function removeAddress(string $userId, string $addressId): void;

    /**
     * @return list<array<string, mixed>>
     */
    public function listApiKeys(string $tenantId, string $userId): array;

    /**
     * @param  list<array{route: string, methods: list<string>}>  $permissions
     * @return array<string, mixed>
     */
    public function createApiKey(
        string $tenantId,
        string $userId,
        string $name,
        string $keyHash,
        string $keyPrefix,
        array $permissions,
        ?string $expiresAt,
    ): array;

    public function revokeApiKey(string $tenantId, string $userId, string $apiKeyId): void;
}
