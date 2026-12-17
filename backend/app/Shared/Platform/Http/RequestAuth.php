<?php

declare(strict_types=1);

namespace App\Shared\Platform\Http;

use App\Shared\Kernel\DomainException;
use Illuminate\Http\Request;

final class RequestAuth
{
    /**
     * @return array{id: string, name: string, email: string, role: string, active: bool, is_email_verified: bool, phone: ?string, profile_img: ?string}
     */
    public static function user(Request $request): array
    {
        /** @var array{id: string, name: string, email: string, role: string, active: bool, is_email_verified: bool, phone: ?string, profile_img: ?string}|null $user */
        $user = $request->attributes->get('mercato_user');
        if ($user === null) {
            throw DomainException::unauthorized('Authentication required.', 'UNAUTHENTICATED');
        }

        return $user;
    }

    public static function userId(Request $request): string
    {
        return self::user($request)['id'];
    }

    public static function tenantRole(Request $request): ?string
    {
        $role = $request->attributes->get('mercato_tenant_role');

        return is_string($role) ? $role : null;
    }

    public static function isStoreAdmin(Request $request): bool
    {
        $tenantRole = self::tenantRole($request);

        return in_array($tenantRole, ['owner', 'admin', 'manager'], true);
    }

    public static function isStoreOwnerOrAdmin(Request $request): bool
    {
        $tenantRole = self::tenantRole($request);

        return in_array($tenantRole, ['owner', 'admin'], true);
    }
}
