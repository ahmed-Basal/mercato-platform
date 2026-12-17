<?php

declare(strict_types=1);

namespace App\Shared\Platform\Http\Middleware;

use App\Shared\Kernel\DomainException;
use App\Shared\Platform\Http\RequestAuth;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireRoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        RequestAuth::user($request); // ensures authenticated
        $tenantRole = RequestAuth::tenantRole($request);

        if ($tenantRole === null || $tenantRole === 'external') {
            throw DomainException::forbidden(
                'You do not have administrative permissions for this storefront tenant.',
                'CROSS_TENANT_FORBIDDEN'
            );
        }

        if (! in_array($tenantRole, $roles, true)) {
            throw DomainException::forbidden(
                'Insufficient tenant role permissions for this action.',
                'ROLE_FORBIDDEN'
            );
        }

        return $next($request);
    }
}
