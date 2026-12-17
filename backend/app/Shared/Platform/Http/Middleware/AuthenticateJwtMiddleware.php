<?php

declare(strict_types=1);

namespace App\Shared\Platform\Http\Middleware;

use App\Shared\Kernel\DomainException;
use App\Shared\Kernel\TenantContext;
use App\Shared\Platform\Database\TenantRlsSession;
use App\Shared\Platform\Security\JwtService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class AuthenticateJwtMiddleware
{
    public function __construct(
        private readonly JwtService $jwt,
        private readonly TenantContext $tenantContext,
        private readonly TenantRlsSession $rlsSession,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $apiKeyHeader = $request->header('x-api-key');
        if (is_string($apiKeyHeader) && trim($apiKeyHeader) !== '') {
            $this->authenticateApiKey($request, trim($apiKeyHeader));

            return $next($request);
        }

        $token = $request->bearerToken();
        if ($token === null || $token === '') {
            // Support SSE EventSource token via query param when Authorization header cannot be set
            $queryToken = $request->query('token');
            if (is_string($queryToken) && $queryToken !== '') {
                $token = $queryToken;
            }
        }

        if ($token === null || $token === '') {
            throw DomainException::unauthorized('Authentication token is required.', 'UNAUTHENTICATED');
        }

        $claims = $this->jwt->verifyAccessToken($token);
        $userId = $claims['sub'];
        $tenantId = $this->tenantContext->requireTenantId();

        [$userRow, $membershipRow] = $this->rlsSession->asControlPlane(static function () use ($userId, $tenantId): array {
            $user = DB::table('users')->where('id', $userId)->first();
            $membership = DB::table('tenant_memberships')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->first();

            return [$user, $membership];
        });

        if ($userRow === null || ! (bool) $userRow->active) {
            throw DomainException::unauthorized('Account does not exist or is inactive.', 'USER_INACTIVE');
        }

        if ($userRow->password_changed_at !== null) {
            $changedTs = Carbon::parse((string) $userRow->password_changed_at)->getTimestamp();
            if ($changedTs > $claims['iat'] + 1) {
                throw DomainException::unauthorized('Password was recently changed. Please sign in again.', 'TOKEN_REVOKED');
            }
        }

        $effectiveTenantRole = $membershipRow !== null ? (string) $membershipRow->role : null;

        // Cross-tenant anti-spoofing: if token is bound to another tenant and user has NO membership in current tenant,
        // store-admin privileges MUST NOT leak across tenants.
        if ($claims['tid'] !== null && $claims['tid'] !== $tenantId && $effectiveTenantRole === null) {
            $effectiveTenantRole = 'external';
        }

        $request->attributes->set('mercato_user', [
            'id' => (string) $userRow->id,
            'name' => (string) $userRow->name,
            'email' => (string) $userRow->email,
            'role' => (string) $userRow->role,
            'active' => (bool) $userRow->active,
            'is_email_verified' => (bool) $userRow->is_email_verified,
            'phone' => $userRow->phone !== null ? (string) $userRow->phone : null,
            'profile_img' => $userRow->profile_img !== null ? (string) $userRow->profile_img : null,
        ]);
        $request->attributes->set('mercato_tenant_role', $effectiveTenantRole);
        $request->attributes->set('mercato_token_tid', $claims['tid']);

        // Re-bind active tenant RLS after control-plane lookup
        $this->rlsSession->bindCurrentTenant($tenantId);

        return $next($request);
    }

    private function authenticateApiKey(Request $request, string $rawKey): void
    {
        $tenantId = $this->tenantContext->requireTenantId();
        $keyHash = $this->jwt->hashToken($rawKey);

        $data = $this->rlsSession->asControlPlane(static function () use ($keyHash, $tenantId): ?array {
            $key = DB::table('api_keys')
                ->where('key_hash', $keyHash)
                ->where('tenant_id', $tenantId)
                ->where('is_active', true)
                ->first();
            if ($key === null) {
                return null;
            }
            $permissions = DB::table('api_permissions')->where('api_key_id', $key->id)->get()->all();
            $user = DB::table('users')->where('id', $key->user_id)->first();
            $membership = DB::table('tenant_memberships')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $key->user_id)
                ->first();

            return ['key' => $key, 'permissions' => $permissions, 'user' => $user, 'membership' => $membership];
        });

        if ($data === null || $data['user'] === null || ! (bool) $data['user']->active) {
            throw DomainException::unauthorized('Invalid or inactive API key for this tenant.', 'INVALID_API_KEY');
        }

        $key = $data['key'];
        if ($key->expires_at !== null && Carbon::parse((string) $key->expires_at)->isPast()) {
            throw DomainException::unauthorized('API key has expired.', 'API_KEY_EXPIRED');
        }

        // Verify route & method permission
        $path = '/' . ltrim($request->path(), '/');
        $method = strtoupper($request->getMethod());
        $allowed = false;
        foreach ($data['permissions'] as $perm) {
            $permRoute = (string) $perm->route;
            /** @var list<string> $permMethods */
            $permMethods = is_string($perm->methods) ? (json_decode($perm->methods, true) ?? []) : (array) $perm->methods;
            $methodMatches = in_array('*', $permMethods, true) || in_array($method, array_map('strtoupper', $permMethods), true);
            $routeMatches = $permRoute === '*' || str_starts_with($path, $permRoute);
            if ($methodMatches && $routeMatches) {
                $allowed = true;
                break;
            }
        }

        if (! $allowed) {
            throw DomainException::forbidden('API key does not have permission for this route or HTTP method.', 'API_KEY_FORBIDDEN');
        }

        $this->rlsSession->asControlPlane(static function () use ($key): void {
            DB::table('api_keys')->where('id', $key->id)->update(['last_used_at' => Carbon::now()]);
        });

        $userRow = $data['user'];
        $membershipRow = $data['membership'];

        $request->attributes->set('mercato_user', [
            'id' => (string) $userRow->id,
            'name' => (string) $userRow->name,
            'email' => (string) $userRow->email,
            'role' => (string) $userRow->role,
            'active' => (bool) $userRow->active,
            'is_email_verified' => (bool) $userRow->is_email_verified,
            'phone' => $userRow->phone !== null ? (string) $userRow->phone : null,
            'profile_img' => $userRow->profile_img !== null ? (string) $userRow->profile_img : null,
        ]);
        $request->attributes->set('mercato_tenant_role', $membershipRow !== null ? (string) $membershipRow->role : null);
        $request->attributes->set('mercato_token_tid', $tenantId);

        $this->rlsSession->bindCurrentTenant($tenantId);
    }
}
