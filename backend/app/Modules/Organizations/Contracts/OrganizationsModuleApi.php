<?php

declare(strict_types=1);

namespace App\Modules\Organizations\Contracts;

interface OrganizationsModuleApi
{
    /**
     * Validates B2B organization membership, monthly budget, and personal spending limit,
     * reserves monthly spend atomically, and returns approvalStatus ('not_required'|'pending_approval').
     *
     * @return array{approvalStatus: string, organizationName: string}
     */
    public function authorizeAndChargeOrganizationOrder(
        string $tenantId,
        string $organizationId,
        string $userId,
        int $orderTotalCents,
    ): array;

    public function refundOrganizationSpend(string $tenantId, string $organizationId, int $amountCents): void;
}
