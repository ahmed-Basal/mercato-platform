<?php

declare(strict_types=1);

namespace App\Modules\Billing\Application;

interface BillingRepositoryPort
{
    /**
     * @return list<array<string, mixed>>
     */
    public function listActivePlans(): array;

    /**
     * @return array<string, mixed>|null
     */
    public function findPlanByCode(string $code): ?array;

    /**
     * @return array<string, mixed>|null
     */
    public function findSubscriptionByTenantId(string $tenantId): ?array;

    /**
     * @return array<string, mixed>|null
     */
    public function findSubscriptionByStripeId(?string $stripeSubscriptionId, ?string $stripeCustomerId): ?array;

    /**
     * @return array<string, mixed>
     */
    public function activatePlanForTenant(
        string $tenantId,
        string $planId,
        string $planCode,
        string $interval,
        string $isolationTier,
        ?string $stripeCustomerId = null,
        ?string $stripeSubscriptionId = null,
    ): array;

    /**
     * @return array<string, mixed>
     */
    public function markCancelAtPeriodEnd(string $tenantId): array;

    public function markPastDueWithGracePeriod(string $tenantId, int $graceDays = 7): void;

    public function markSubscriptionActiveAndClearGrace(string $tenantId): void;

    public function downgradeToFreeOnCancellation(string $tenantId): void;
}
