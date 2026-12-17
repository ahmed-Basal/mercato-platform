<?php

declare(strict_types=1);

namespace App\Modules\Organizations\Application;

interface OrganizationRepositoryPort
{
    /**
     * @return list<array<string, mixed>>
     */
    public function listOrganizations(string $tenantId, ?string $onlyForUserId = null): array;

    /**
     * @return array<string, mixed>|null
     */
    public function findOrganization(string $tenantId, string $orgId): ?array;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createOrganization(string $tenantId, array $data): array;

    /**
     * @return array<string, mixed>
     */
    public function addMember(
        string $tenantId,
        string $orgId,
        string $userId,
        string $role,
        ?int $spendingLimitCents,
    ): array;

    /**
     * @return array<string, mixed>|null
     */
    public function findMember(string $tenantId, string $orgId, string $userId): ?array;

    /**
     * @return array<string, mixed>
     */
    public function updateBudget(string $tenantId, string $orgId, int $monthlyBudgetCents, int $approvalThresholdCents): array;

    public function incrementMonthlySpend(string $tenantId, string $orgId, int $amountCents): void;

    public function decrementMonthlySpend(string $tenantId, string $orgId, int $amountCents): void;

    /**
     * @return array<string, mixed>|null
     */
    public function findOrgOrder(string $tenantId, string $orgId, string $orderId): ?array;

    /**
     * @return array<string, mixed>
     */
    public function updateOrderApprovalDecision(
        string $tenantId,
        string $orderId,
        string $decision,
        string $actorUserId,
    ): array;
}
