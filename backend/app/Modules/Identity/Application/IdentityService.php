<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Governance\Contracts\GovernanceModuleApi;
use App\Modules\Identity\Contracts\IdentityModuleApi;
use App\Modules\Identity\Domain\PasswordPolicy;
use App\Shared\Kernel\DomainException;
use App\Shared\Kernel\Slug;
use App\Shared\Platform\Mail\BrevoMailGateway;
use App\Shared\Platform\Security\JwtService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class IdentityService implements IdentityModuleApi
{
    public function __construct(
        private readonly IdentityRepositoryPort $repo,
        private readonly JwtService $jwt,
        private readonly GovernanceModuleApi $governanceApi,
        private readonly BrevoMailGateway $mailer,
    ) {}

    public function findUserById(string $userId): ?array
    {
        $u = $this->repo->findUserById($userId);
        if ($u === null) {
            return null;
        }

        return [
            'id' => (string) $u['id'],
            'name' => (string) $u['name'],
            'email' => (string) $u['email'],
            'role' => (string) $u['role'],
        ];
    }

    public function findUserByEmail(string $email): ?array
    {
        $u = $this->repo->findUserByEmail(strtolower(trim($email)));
        if ($u === null) {
            return null;
        }

        return [
            'id' => (string) $u['id'],
            'name' => (string) $u['name'],
            'email' => (string) $u['email'],
            'role' => (string) $u['role'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{user: array<string, mixed>, token: string, refreshToken: string, tenantRole: string, verifyTokenPreview: ?string}
     */
    public function signup(string $tenantId, array $input, ?string $userAgent = null, ?string $ip = null): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '' || strlen($name) < 2) {
            throw DomainException::badRequest('Name must be at least 2 characters.', 'INVALID_NAME');
        }

        $email = PasswordPolicy::assertValidEmail((string) ($input['email'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        $confirm = isset($input['passwordConfirm'])
            ? (string) $input['passwordConfirm']
            : (isset($input['rePassword']) ? (string) $input['rePassword'] : null);

        PasswordPolicy::assertStrongEnough($password);
        PasswordPolicy::assertPasswordsMatch($password, $confirm);

        if ($this->repo->findUserByEmail($email) !== null) {
            throw DomainException::conflict('An account with this email already exists.', 'EMAIL_EXISTS');
        }

        $rawVerifyToken = $this->jwt->generateOpaqueToken(24);

        $user = $this->repo->createUser([
            'name' => $name,
            'slug' => (new Slug($name . '-' . substr((string) Str::ulid(), -4)))->value,
            'email' => $email,
            'phone' => isset($input['phone']) ? trim((string) $input['phone']) : null,
            'password' => Hash::make($password),
            'role' => 'user',
            'is_email_verified' => false,
            'email_verify_token' => $this->jwt->hashToken($rawVerifyToken),
            'email_verify_expires' => Carbon::now()->addHours(24),
        ], $tenantId, 'customer');

        $tokens = $this->issueTokenPair((string) $user['id'], (string) $user['role'], $tenantId, 'customer', $userAgent, $ip);

        $this->mailer->sendVerificationEmail($email, $name, $rawVerifyToken);

        return [
            'user' => [...$user, 'tenantRole' => 'customer'],
            'token' => $tokens['accessToken'],
            'refreshToken' => $tokens['refreshToken'],
            'tenantRole' => 'customer',
            'verifyTokenPreview' => app()->environment('production') ? null : $rawVerifyToken,
        ];
    }

    /**
     * @return array{user: array<string, mixed>, token: string, refreshToken: string, tenantRole: string}
     */
    public function login(
        string $tenantId,
        string $email,
        string $password,
        ?string $userAgent = null,
        ?string $ip = null,
    ): array {
        $normalizedEmail = PasswordPolicy::assertValidEmail($email);
        $user = $this->repo->findUserByEmail($normalizedEmail, true);

        if ($user === null || ! Hash::check($password, (string) $user['passwordHash'])) {
            throw DomainException::unauthorized('Incorrect email or password.', 'INVALID_CREDENTIALS');
        }

        if (! (bool) $user['active']) {
            throw DomainException::forbidden('Your account is currently deactivated.', 'ACCOUNT_DEACTIVATED');
        }

        $tenantRole = $this->repo->getTenantRole($tenantId, (string) $user['id']);
        if ($tenantRole === null) {
            $tenantRole = $this->repo->ensureTenantCustomerMembership($tenantId, (string) $user['id']);
        }

        $tokens = $this->issueTokenPair((string) $user['id'], (string) $user['role'], $tenantId, $tenantRole, $userAgent, $ip);
        unset($user['passwordHash'], $user['passwordResetCode'], $user['passwordResetExpires'], $user['passwordResetVerified'], $user['passwordResetAttempts']);

        return [
            'user' => [...$user, 'tenantRole' => $tenantRole],
            'token' => $tokens['accessToken'],
            'refreshToken' => $tokens['refreshToken'],
            'tenantRole' => $tenantRole,
        ];
    }

    /**
     * Rotates refresh token cleanly; detects reuse of an already-revoked token and revokes the entire token family!
     *
     * @return array{token: string, refreshToken: string, user: array<string, mixed>, tenantRole: string}
     */
    public function refresh(string $tenantId, string $rawRefreshToken, ?string $userAgent = null, ?string $ip = null): array
    {
        if (trim($rawRefreshToken) === '') {
            throw DomainException::unauthorized('Refresh token is required.', 'REFRESH_TOKEN_MISSING');
        }

        $hash = $this->jwt->hashToken($rawRefreshToken);
        $stored = $this->repo->findRefreshTokenByHash($hash);

        if ($stored === null) {
            throw DomainException::unauthorized('Invalid refresh token.', 'INVALID_REFRESH_TOKEN');
        }

        if ($stored['revokedAt'] !== null) {
            // Token reuse detected -> revoke entire token family immediately!
            $this->repo->revokeRefreshTokenFamily((string) $stored['familyId']);
            throw DomainException::unauthorized('Refresh token reuse detected. All sessions in this family have been revoked.', 'REFRESH_TOKEN_REUSE');
        }

        if (Carbon::parse((string) $stored['expiresAt'])->isPast()) {
            $this->repo->revokeRefreshTokenById((string) $stored['id']);
            throw DomainException::unauthorized('Refresh token has expired.', 'REFRESH_TOKEN_EXPIRED');
        }

        $user = $this->repo->findUserById((string) $stored['userId']);
        if ($user === null || ! (bool) $user['active']) {
            throw DomainException::unauthorized('User not found or inactive.', 'USER_INACTIVE');
        }

        // Revoke used token and issue rotated replacement in the same family
        $this->repo->revokeRefreshTokenById((string) $stored['id']);

        $tenantRole = $this->repo->getTenantRole($tenantId, (string) $user['id']) ?? 'customer';
        $accessToken = $this->jwt->issueAccessToken((string) $user['id'], (string) $user['role'], $tenantId, $tenantRole);
        $nextRefresh = $this->jwt->generateOpaqueToken(40);
        $this->repo->storeRefreshToken(
            userId: (string) $user['id'],
            tokenHash: $this->jwt->hashToken($nextRefresh),
            familyId: (string) $stored['familyId'],
            ttlSeconds: (int) config('mercato.jwt.refresh_ttl', 604800),
            userAgent: $userAgent,
            ip: $ip,
        );

        return [
            'token' => $accessToken,
            'refreshToken' => $nextRefresh,
            'user' => [...$user, 'tenantRole' => $tenantRole],
            'tenantRole' => $tenantRole,
        ];
    }

    public function logout(?string $rawRefreshToken, ?string $userId = null): void
    {
        if ($rawRefreshToken !== null && trim($rawRefreshToken) !== '') {
            $stored = $this->repo->findRefreshTokenByHash($this->jwt->hashToken($rawRefreshToken));
            if ($stored !== null) {
                $this->repo->revokeRefreshTokenFamily((string) $stored['familyId']);

                return;
            }
        }

        if ($userId !== null && $userId !== '') {
            $this->repo->revokeAllUserRefreshTokens($userId);
        }
    }

    public function verifyEmail(string $rawToken): void
    {
        $user = $this->repo->findUserByEmailVerifyToken($this->jwt->hashToken($rawToken));
        if ($user === null) {
            throw DomainException::badRequest('Verification link is invalid or expired.', 'INVALID_VERIFY_TOKEN');
        }

        $this->repo->updateUser((string) $user['id'], [
            'is_email_verified' => true,
            'email_verify_token' => null,
            'email_verify_expires' => null,
        ]);
    }

    public function resendEmailVerification(string $userId): ?string
    {
        $rawToken = $this->jwt->generateOpaqueToken(24);
        $this->repo->updateUser($userId, [
            'email_verify_token' => $this->jwt->hashToken($rawToken),
            'email_verify_expires' => Carbon::now()->addHours(24),
        ]);

        $user = $this->repo->findUserById($userId);
        if ($user !== null) {
            $this->mailer->sendVerificationEmail((string) $user['email'], (string) $user['name'], $rawToken);
        }

        return app()->environment('production') ? null : $rawToken;
    }

    public function forgotPassword(string $email): ?string
    {
        $normalized = PasswordPolicy::assertValidEmail($email);
        $user = $this->repo->findUserByEmail($normalized);
        if ($user === null) {
            // Do not leak account existence
            return null;
        }

        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->repo->updateUser((string) $user['id'], [
            'password_reset_code' => $this->jwt->hashToken($otp),
            'password_reset_expires' => Carbon::now()->addMinutes(15),
            'password_reset_verified' => false,
            'password_reset_attempts' => 0,
        ]);

        $this->mailer->sendPasswordResetOtp((string) $user['email'], (string) $user['name'], $otp);

        return app()->environment('production') ? null : $otp;
    }

    public function verifyResetCode(string $email, string $resetCode): void
    {
        $normalized = PasswordPolicy::assertValidEmail($email);
        $user = $this->repo->findUserByEmail($normalized, true);
        if ($user === null || empty($user['passwordResetCode'])) {
            throw DomainException::badRequest('Reset code is invalid or expired.', 'INVALID_RESET_CODE');
        }

        PasswordPolicy::assertResetAttemptsNotExceeded((int) ($user['passwordResetAttempts'] ?? 0));

        $expiresAt = $user['passwordResetExpires'] ?? null;
        if ($expiresAt === null || Carbon::parse((string) $expiresAt)->isPast()) {
            throw DomainException::badRequest('Reset code has expired.', 'RESET_CODE_EXPIRED');
        }

        if (! hash_equals((string) $user['passwordResetCode'], $this->jwt->hashToken(trim($resetCode)))) {
            $this->repo->updateUser((string) $user['id'], [
                'password_reset_attempts' => ((int) ($user['passwordResetAttempts'] ?? 0)) + 1,
            ]);
            throw DomainException::badRequest('Invalid reset code.', 'INVALID_RESET_CODE');
        }

        $this->repo->updateUser((string) $user['id'], [
            'password_reset_verified' => true,
        ]);
    }

    /**
     * @return array{token: string, refreshToken: string}
     */
    public function resetPassword(string $tenantId, string $email, string $newPassword): array
    {
        $normalized = PasswordPolicy::assertValidEmail($email);
        PasswordPolicy::assertStrongEnough($newPassword);

        $user = $this->repo->findUserByEmail($normalized, true);
        if ($user === null || ! (bool) ($user['passwordResetVerified'] ?? false)) {
            throw DomainException::badRequest('Reset code has not been verified.', 'RESET_NOT_VERIFIED');
        }

        $this->repo->updateUser((string) $user['id'], [
            'password' => Hash::make($newPassword),
            'password_changed_at' => Carbon::now(),
            'password_reset_code' => null,
            'password_reset_expires' => null,
            'password_reset_verified' => null,
            'password_reset_attempts' => 0,
        ]);
        $this->repo->revokeAllUserRefreshTokens((string) $user['id']);

        $tenantRole = $this->repo->getTenantRole($tenantId, (string) $user['id']) ?? 'customer';
        $pair = $this->issueTokenPair((string) $user['id'], (string) $user['role'], $tenantId, $tenantRole);

        return ['token' => $pair['accessToken'], 'refreshToken' => $pair['refreshToken']];
    }

    /**
     * @return array<string, mixed>
     */
    public function getProfile(string $tenantId, string $userId): array
    {
        $user = $this->repo->findUserById($userId);
        if ($user === null) {
            throw DomainException::notFound('User not found.');
        }
        $tenantRole = $this->repo->getTenantRole($tenantId, $userId) ?? 'customer';
        $addresses = $this->repo->listAddresses($userId);

        return [...$user, 'tenantRole' => $tenantRole, 'addresses' => $addresses];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function updateProfile(string $userId, array $input): array
    {
        $updates = [];
        if (isset($input['name']) && trim((string) $input['name']) !== '') {
            $updates['name'] = trim((string) $input['name']);
        }
        if (isset($input['phone'])) {
            $updates['phone'] = trim((string) $input['phone']);
        }
        if (isset($input['profileImg'])) {
            $updates['profile_img'] = (string) $input['profileImg'];
        }

        return $this->repo->updateUser($userId, $updates);
    }

    /**
     * @return array{token: string, refreshToken: string}
     */
    public function changePassword(
        string $tenantId,
        string $userId,
        string $currentPassword,
        string $newPassword,
    ): array {
        $existing = $this->repo->findUserById($userId);
        if ($existing === null) {
            throw DomainException::notFound('User not found.');
        }
        $withSecret = $this->repo->findUserByEmail((string) $existing['email'], true);
        if ($withSecret === null || ! Hash::check($currentPassword, (string) $withSecret['passwordHash'])) {
            throw DomainException::badRequest('Current password is incorrect.', 'INVALID_CURRENT_PASSWORD');
        }

        PasswordPolicy::assertStrongEnough($newPassword);

        $this->repo->updateUser($userId, [
            'password' => Hash::make($newPassword),
            'password_changed_at' => Carbon::now(),
        ]);
        $this->repo->revokeAllUserRefreshTokens($userId);

        $tenantRole = $this->repo->getTenantRole($tenantId, $userId) ?? 'customer';
        $pair = $this->issueTokenPair($userId, (string) $existing['role'], $tenantId, $tenantRole);

        return ['token' => $pair['accessToken'], 'refreshToken' => $pair['refreshToken']];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listUsers(?string $search = null): array
    {
        return $this->repo->listUsers($search);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function adminCreateUser(string $tenantId, string $actorId, string $actorEmail, array $input): array
    {
        $email = PasswordPolicy::assertValidEmail((string) ($input['email'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        PasswordPolicy::assertStrongEnough($password);

        if ($this->repo->findUserByEmail($email) !== null) {
            throw DomainException::conflict('Email already exists.', 'EMAIL_EXISTS');
        }

        $role = in_array((string) ($input['role'] ?? 'user'), ['user', 'manager', 'admin'], true)
            ? (string) ($input['role'] ?? 'user')
            : 'user';
        $tenantRole = match ($role) {
            'admin' => 'admin',
            'manager' => 'manager',
            default => 'customer',
        };

        $user = $this->repo->createUser([
            'name' => trim((string) ($input['name'] ?? 'New User')),
            'slug' => (new Slug(((string) ($input['name'] ?? 'user')) . '-' . substr((string) Str::ulid(), -4)))->value,
            'email' => $email,
            'phone' => $input['phone'] ?? null,
            'password' => Hash::make($password),
            'role' => $role,
            'is_email_verified' => true,
        ], $tenantId, $tenantRole);

        $this->governanceApi->recordAudit(
            tenantId: $tenantId,
            actorId: $actorId,
            actorEmail: $actorEmail,
            action: 'user.created',
            entityType: 'user',
            entityId: (string) $user['id'],
            metadata: ['email' => $email, 'role' => $role],
        );

        return $user;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function adminUpdateUser(string $tenantId, string $actorId, string $actorEmail, string $targetUserId, array $input): array
    {
        $updates = [];
        if (isset($input['name'])) {
            $updates['name'] = trim((string) $input['name']);
        }
        if (isset($input['phone'])) {
            $updates['phone'] = trim((string) $input['phone']);
        }
        if (isset($input['role']) && in_array((string) $input['role'], ['user', 'manager', 'admin'], true)) {
            $updates['role'] = (string) $input['role'];
        }
        if (isset($input['active'])) {
            $updates['active'] = (bool) $input['active'];
        }

        $updated = $this->repo->updateUser($targetUserId, $updates);

        $this->governanceApi->recordAudit(
            tenantId: $tenantId,
            actorId: $actorId,
            actorEmail: $actorEmail,
            action: 'user.updated',
            entityType: 'user',
            entityId: $targetUserId,
            metadata: $updates,
        );

        return $updated;
    }

    public function adminDeleteUser(string $tenantId, string $actorId, string $actorEmail, string $targetUserId): void
    {
        if ($targetUserId === $actorId) {
            throw DomainException::badRequest('You cannot delete your own account.', 'CANNOT_DELETE_SELF');
        }

        $this->repo->deleteUser($targetUserId);

        $this->governanceApi->recordAudit(
            tenantId: $tenantId,
            actorId: $actorId,
            actorEmail: $actorEmail,
            action: 'user.deleted',
            entityType: 'user',
            entityId: $targetUserId,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listAddresses(string $userId): array
    {
        return $this->repo->listAddresses($userId);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function addAddress(string $userId, array $input): array
    {
        return $this->repo->addAddress($userId, $input);
    }

    public function removeAddress(string $userId, string $addressId): void
    {
        $this->repo->removeAddress($userId, $addressId);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listApiKeys(string $tenantId, string $userId): array
    {
        return $this->repo->listApiKeys($tenantId, $userId);
    }

    /**
     * @param  list<array{route: string, methods: list<string>}>  $permissions
     * @return array<string, mixed>
     */
    public function createApiKey(
        string $tenantId,
        string $userId,
        string $name,
        array $permissions,
        ?string $expiresAt = null,
    ): array {
        $rawKey = 'mc_live_' . $this->jwt->generateOpaqueToken(24);
        $prefix = substr($rawKey, 0, 14);
        $created = $this->repo->createApiKey(
            tenantId: $tenantId,
            userId: $userId,
            name: trim($name) !== '' ? trim($name) : 'Scoped API Key',
            keyHash: $this->jwt->hashToken($rawKey),
            keyPrefix: $prefix,
            permissions: $permissions !== [] ? $permissions : [['route' => '/api/v1/products', 'methods' => ['GET']]],
            expiresAt: $expiresAt,
        );

        return [...$created, 'rawKey' => $rawKey];
    }

    public function revokeApiKey(string $tenantId, string $userId, string $apiKeyId): void
    {
        $this->repo->revokeApiKey($tenantId, $userId, $apiKeyId);
    }

    /**
     * @return array{accessToken: string, refreshToken: string}
     */
    private function issueTokenPair(
        string $userId,
        string $role,
        string $tenantId,
        string $tenantRole,
        ?string $userAgent = null,
        ?string $ip = null,
    ): array {
        $accessToken = $this->jwt->issueAccessToken($userId, $role, $tenantId, $tenantRole);
        $refreshToken = $this->jwt->generateOpaqueToken(40);
        $familyId = (string) Str::ulid();

        $this->repo->storeRefreshToken(
            userId: $userId,
            tokenHash: $this->jwt->hashToken($refreshToken),
            familyId: $familyId,
            ttlSeconds: (int) config('mercato.jwt.refresh_ttl', 604800),
            userAgent: $userAgent,
            ip: $ip,
        );

        return ['accessToken' => $accessToken, 'refreshToken' => $refreshToken];
    }
}
