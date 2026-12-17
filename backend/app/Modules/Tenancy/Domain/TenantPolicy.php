<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Domain;

use App\Shared\Kernel\DomainException;

final class TenantPolicy
{
    private const RESERVED_SLUGS = ['admin', 'api', 'auth', 'billing', 'dashboard', 'health', 'metrics', 'ready', 'saas', 'system', 'www'];

    public static function assertValidStoreSlug(string $slug): void
    {
        if (in_array($slug, self::RESERVED_SLUGS, true)) {
            throw DomainException::badRequest("Store slug '{$slug}' is reserved.", 'RESERVED_SLUG');
        }
    }

    public static function assertCanManageTenant(?string $actorRole): void
    {
        if (! in_array($actorRole, ['owner', 'admin'], true)) {
            throw DomainException::forbidden('Only store owners or admins can perform this tenant action.', 'TENANT_ADMIN_REQUIRED');
        }
    }

    public static function assertWithinQuota(string $resource, int $currentUsage, int $limit): void
    {
        if ($currentUsage >= $limit) {
            throw DomainException::forbidden(
                "Plan quota reached for {$resource} ({$currentUsage}/{$limit}). Upgrade your SaaS plan to continue.",
                'PLAN_QUOTA_EXCEEDED',
                ['resource' => $resource, 'current' => $currentUsage, 'limit' => $limit]
            );
        }
    }

    public static function assertFeatureEnabled(string $feature, bool $enabled, string $planName): void
    {
        if (! $enabled) {
            throw DomainException::forbidden(
                "Feature '{$feature}' is not included in your current plan ({$planName}). Upgrade to Growth Pro or Enterprise.",
                'FEATURE_NOT_IN_PLAN',
                ['feature' => $feature, 'plan' => $planName]
            );
        }
    }
}
