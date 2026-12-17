<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure;

use App\Modules\Identity\Application\IdentityRepositoryPort;
use App\Shared\Kernel\DomainException;
use App\Shared\Platform\Database\TenantRlsSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PgIdentityRepository implements IdentityRepositoryPort
{
    public function __construct(
        private readonly TenantRlsSession $rls,
    ) {}

    public function findUserById(string $userId): ?array
    {
        return $this->rls->asControlPlane(static function () use ($userId): ?array {
            $row = DB::table('users')->where('id', $userId)->first();

            return $row !== null ? self::mapUser($row, false) : null;
        });
    }

    public function findUserByEmail(string $email, bool $includeSecrets = false): ?array
    {
        return $this->rls->asControlPlane(static function () use ($email, $includeSecrets): ?array {
            $row = DB::table('users')->whereRaw('LOWER(email) = ?', [strtolower($email)])->first();

            return $row !== null ? self::mapUser($row, $includeSecrets) : null;
        });
    }

    public function createUser(array $data, ?string $tenantId = null, string $tenantRole = 'customer'): array
    {
        return $this->rls->asControlPlane(static function () use ($data, $tenantId, $tenantRole): array {
            $now = Carbon::now();
            $id = (string) Str::ulid();

            DB::table('users')->insert([
                'id' => $id,
                'name' => (string) $data['name'],
                'slug' => $data['slug'] ?? null,
                'email' => (string) $data['email'],
                'phone' => $data['phone'] ?? null,
                'password' => (string) $data['password'],
                'role' => (string) ($data['role'] ?? 'user'),
                'active' => true,
                'is_email_verified' => (bool) ($data['is_email_verified'] ?? false),
                'email_verify_token' => $data['email_verify_token'] ?? null,
                'email_verify_expires' => $data['email_verify_expires'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($tenantId !== null && $tenantId !== '') {
                DB::table('tenant_memberships')->insert([
                    'id' => (string) Str::ulid(),
                    'tenant_id' => $tenantId,
                    'user_id' => $id,
                    'role' => $tenantRole,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $row = DB::table('users')->where('id', $id)->first();
            if ($row === null) {
                throw DomainException::badRequest('Could not create user.');
            }

            return self::mapUser($row, false);
        });
    }

    public function updateUser(string $userId, array $updates): array
    {
        return $this->rls->asControlPlane(static function () use ($userId, $updates): array {
            if ($updates !== []) {
                DB::table('users')->where('id', $userId)->update([
                    ...$updates,
                    'updated_at' => Carbon::now(),
                ]);
            }

            $row = DB::table('users')->where('id', $userId)->first();
            if ($row === null) {
                throw DomainException::notFound('User not found.');
            }

            return self::mapUser($row, false);
        });
    }

    public function deleteUser(string $userId): void
    {
        $this->rls->asControlPlane(static function () use ($userId): void {
            DB::table('users')->where('id', $userId)->delete();
        });
    }

    public function listUsers(?string $search = null): array
    {
        return $this->rls->asControlPlane(static function () use ($search): array {
            $query = DB::table('users')->orderByDesc('created_at');
            if ($search !== null && trim($search) !== '') {
                $term = '%' . strtolower(trim($search)) . '%';
                $query->where(static function ($q) use ($term): void {
                    $q->whereRaw('LOWER(name) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$term]);
                });
            }

            return array_values(array_map(static fn (\stdClass $r): array => self::mapUser($r, false), $query->get()->all()));
        });
    }

    public function storeRefreshToken(
        string $userId,
        string $tokenHash,
        string $familyId,
        int $ttlSeconds,
        ?string $userAgent,
        ?string $ip,
    ): void {
        $this->rls->asControlPlane(static function () use ($userId, $tokenHash, $familyId, $ttlSeconds, $userAgent, $ip): void {
            DB::table('refresh_tokens')->insert([
                'id' => (string) Str::ulid(),
                'token_hash' => $tokenHash,
                'family_id' => $familyId,
                'user_id' => $userId,
                'expires_at' => Carbon::now()->addSeconds($ttlSeconds),
                'user_agent' => $userAgent !== null ? substr($userAgent, 0, 250) : null,
                'ip' => $ip,
                'created_at' => Carbon::now(),
            ]);
        });
    }

    public function findRefreshTokenByHash(string $tokenHash): ?array
    {
        return $this->rls->asControlPlane(static function () use ($tokenHash): ?array {
            $row = DB::table('refresh_tokens')->where('token_hash', $tokenHash)->first();
            if ($row === null) {
                return null;
            }

            return [
                'id' => (string) $row->id,
                'familyId' => (string) $row->family_id,
                'userId' => (string) $row->user_id,
                'expiresAt' => (string) $row->expires_at,
                'revokedAt' => $row->revoked_at !== null ? (string) $row->revoked_at : null,
            ];
        });
    }

    public function revokeRefreshTokenById(string $id): void
    {
        $this->rls->asControlPlane(static function () use ($id): void {
            DB::table('refresh_tokens')->where('id', $id)->update(['revoked_at' => Carbon::now()]);
        });
    }

    public function revokeRefreshTokenFamily(string $familyId): void
    {
        $this->rls->asControlPlane(static function () use ($familyId): void {
            DB::table('refresh_tokens')
                ->where('family_id', $familyId)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => Carbon::now()]);
        });
    }

    public function revokeAllUserRefreshTokens(string $userId): void
    {
        $this->rls->asControlPlane(static function () use ($userId): void {
            DB::table('refresh_tokens')
                ->where('user_id', $userId)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => Carbon::now()]);
        });
    }

    public function getTenantRole(string $tenantId, string $userId): ?string
    {
        return $this->rls->asControlPlane(static function () use ($tenantId, $userId): ?string {
            $row = DB::table('tenant_memberships')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->first();

            return $row !== null ? (string) $row->role : null;
        });
    }

    public function ensureTenantCustomerMembership(string $tenantId, string $userId): string
    {
        return $this->rls->asControlPlane(static function () use ($tenantId, $userId): string {
            $now = Carbon::now();
            DB::table('tenant_memberships')->insertOrIgnore([
                'id' => (string) Str::ulid(),
                'tenant_id' => $tenantId,
                'user_id' => $userId,
                'role' => 'customer',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return 'customer';
        });
    }

    public function findUserByEmailVerifyToken(string $tokenHash): ?array
    {
        return $this->rls->asControlPlane(static function () use ($tokenHash): ?array {
            $row = DB::table('users')
                ->where('email_verify_token', $tokenHash)
                ->where('email_verify_expires', '>', Carbon::now())
                ->first();

            return $row !== null ? self::mapUser($row, false) : null;
        });
    }

    public function listAddresses(string $userId): array
    {
        return $this->rls->asControlPlane(static function () use ($userId): array {
            $rows = DB::table('addresses')->where('user_id', $userId)->orderByDesc('is_default')->get();

            return array_values(array_map(static fn (\stdClass $r): array => [
                'id' => (string) $r->id,
                'alias' => $r->alias,
                'details' => $r->details,
                'phone' => $r->phone,
                'city' => $r->city,
                'postalCode' => $r->postal_code,
                'isDefault' => (bool) $r->is_default,
            ], $rows->all()));
        });
    }

    public function addAddress(string $userId, array $data): array
    {
        return $this->rls->asControlPlane(static function () use ($userId, $data): array {
            $now = Carbon::now();
            $isDefault = (bool) ($data['isDefault'] ?? false);
            if ($isDefault) {
                DB::table('addresses')->where('user_id', $userId)->update(['is_default' => false]);
            }
            $id = (string) Str::ulid();
            DB::table('addresses')->insert([
                'id' => $id,
                'user_id' => $userId,
                'alias' => $data['alias'] ?? 'Home',
                'details' => $data['details'] ?? '',
                'phone' => $data['phone'] ?? '',
                'city' => $data['city'] ?? '',
                'postal_code' => $data['postalCode'] ?? '',
                'is_default' => $isDefault,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return [
                'id' => $id,
                'alias' => $data['alias'] ?? 'Home',
                'details' => $data['details'] ?? '',
                'phone' => $data['phone'] ?? '',
                'city' => $data['city'] ?? '',
                'postalCode' => $data['postalCode'] ?? '',
                'isDefault' => $isDefault,
            ];
        });
    }

    public function removeAddress(string $userId, string $addressId): void
    {
        $this->rls->asControlPlane(static function () use ($userId, $addressId): void {
            DB::table('addresses')->where('user_id', $userId)->where('id', $addressId)->delete();
        });
    }

    public function listApiKeys(string $tenantId, string $userId): array
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId, $userId): array {
            $keys = DB::table('api_keys')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->orderByDesc('created_at')
                ->get();

            $out = [];
            foreach ($keys as $k) {
                $perms = DB::table('api_permissions')->where('api_key_id', $k->id)->get();
                $out[] = [
                    'id' => (string) $k->id,
                    'name' => (string) $k->name,
                    'keyPrefix' => (string) $k->key_prefix,
                    'isActive' => (bool) $k->is_active,
                    'expiresAt' => $k->expires_at,
                    'lastUsedAt' => $k->last_used_at,
                    'createdAt' => $k->created_at,
                    'permissions' => array_map(static fn (\stdClass $p): array => [
                        'route' => (string) $p->route,
                        'methods' => is_string($p->methods) ? (json_decode($p->methods, true) ?? []) : (array) $p->methods,
                    ], $perms->all()),
                ];
            }

            return $out;
        });
    }

    public function createApiKey(
        string $tenantId,
        string $userId,
        string $name,
        string $keyHash,
        string $keyPrefix,
        array $permissions,
        ?string $expiresAt,
    ): array {
        return $this->rls->forTenant($tenantId, static function () use (
            $tenantId,
            $userId,
            $name,
            $keyHash,
            $keyPrefix,
            $permissions,
            $expiresAt
        ): array {
            $now = Carbon::now();
            $id = (string) Str::ulid();
            DB::table('api_keys')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'key_hash' => $keyHash,
                'key_prefix' => $keyPrefix,
                'name' => $name,
                'user_id' => $userId,
                'is_active' => true,
                'expires_at' => $expiresAt !== null ? Carbon::parse($expiresAt) : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($permissions as $perm) {
                DB::table('api_permissions')->insert([
                    'id' => (string) Str::ulid(),
                    'api_key_id' => $id,
                    'route' => (string) $perm['route'],
                    'methods' => json_encode($perm['methods']),
                ]);
            }

            return [
                'id' => $id,
                'name' => $name,
                'keyPrefix' => $keyPrefix,
                'isActive' => true,
                'permissions' => $permissions,
                'expiresAt' => $expiresAt,
            ];
        });
    }

    public function revokeApiKey(string $tenantId, string $userId, string $apiKeyId): void
    {
        $this->rls->forTenant($tenantId, static function () use ($tenantId, $userId, $apiKeyId): void {
            DB::table('api_keys')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->where('id', $apiKeyId)
                ->delete();
        });
    }

    /**
     * @return array<string, mixed>
     */
    private static function mapUser(\stdClass $row, bool $includeSecrets): array
    {
        $base = [
            'id' => (string) $row->id,
            'name' => (string) $row->name,
            'slug' => $row->slug,
            'email' => (string) $row->email,
            'phone' => $row->phone,
            'profileImg' => $row->profile_img,
            'role' => (string) $row->role,
            'active' => (bool) $row->active,
            'isEmailVerified' => (bool) $row->is_email_verified,
            'createdAt' => $row->created_at,
        ];

        if ($includeSecrets) {
            $base['passwordHash'] = (string) $row->password;
            $base['passwordResetCode'] = $row->password_reset_code;
            $base['passwordResetExpires'] = $row->password_reset_expires;
            $base['passwordResetVerified'] = $row->password_reset_verified;
            $base['passwordResetAttempts'] = (int) $row->password_reset_attempts;
        }

        return $base;
    }
}
