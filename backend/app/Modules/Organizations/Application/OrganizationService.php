<?php

declare(strict_types=1);

namespace App\Modules\Organizations\Application;

use App\Modules\Commerce\Contracts\CommerceModuleApi;
use App\Modules\Governance\Contracts\GovernanceModuleApi;
use App\Modules\Identity\Contracts\IdentityModuleApi;
use App\Modules\Organizations\Contracts\OrganizationsModuleApi;
use App\Modules\Organizations\Domain\BudgetPolicy;
use App\Modules\Tenancy\Contracts\TenancyModuleApi;
use App\Shared\Kernel\DomainException;
use App\Shared\Kernel\Money;
use App\Shared\Kernel\Slug;

final class OrganizationService implements OrganizationsModuleApi
{
    public function __construct(
        private readonly OrganizationRepositoryPort $repo,
        private readonly TenancyModuleApi $tenancyApi,
        private readonly IdentityModuleApi $identityApi,
        private readonly CommerceModuleApi $commerceApi,
        private readonly GovernanceModuleApi $governanceApi,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function listOrganizations(string $tenantId, string $userId, bool $isStoreAdmin): array
    {
        return $this->repo->listOrganizations($tenantId, $isStoreAdmin ? null : $userId);
    }

    /**
     * @return array<string, mixed>
     */
    public function getOrganization(string $tenantId, string $orgId, string $userId, bool $isStoreAdmin): array
    {
        $org = $this->repo->findOrganization($tenantId, $orgId);
        if ($org === null) {
            throw DomainException::notFound('B2B organization not found.', 'ORG_NOT_FOUND');
        }

        if (! $isStoreAdmin && $this->repo->findMember($tenantId, $orgId, $userId) === null) {
            throw DomainException::forbidden('You do not belong to this organization.', 'ORG_FORBIDDEN');
        }

        return $org;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function createOrganization(string $tenantId, string $actorId, string $actorEmail, array $input): array
    {
        $this->tenancyApi->assertEntitlement($tenantId, 'b2bEnabled');
        $this->tenancyApi->assertQuota($tenantId, 'organizations');

        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '' || strlen($name) < 2) {
            throw DomainException::badRequest('Organization name must be at least 2 characters.', 'INVALID_ORG_NAME');
        }

        $slug = (new Slug((string) ($input['slug'] ?? $name)))->value;
        $monthlyBudgetCents = isset($input['monthlyBudgetCents'])
            ? (int) $input['monthlyBudgetCents']
            : Money::fromDollars((float) ($input['monthlyBudget'] ?? 10000))->cents;

        $approvalThresholdCents = isset($input['approvalThresholdCents'])
            ? (int) $input['approvalThresholdCents']
            : Money::fromDollars((float) ($input['approvalThreshold'] ?? 1000))->cents;

        $org = $this->repo->createOrganization($tenantId, [
            'name' => $name,
            'slug' => $slug,
            'taxId' => isset($input['taxId']) ? trim((string) $input['taxId']) : null,
            'billingEmail' => isset($input['billingEmail']) ? strtolower(trim((string) $input['billingEmail'])) : null,
            'monthlyBudgetCents' => $monthlyBudgetCents,
            'approvalThresholdCents' => $approvalThresholdCents,
        ]);

        // Creator becomes org_owner automatically
        $this->repo->addMember($tenantId, (string) $org['id'], $actorId, 'org_owner', null);

        $this->governanceApi->recordAudit(
            tenantId: $tenantId,
            actorId: $actorId,
            actorEmail: $actorEmail,
            action: 'organization.created',
            entityType: 'organization',
            entityId: (string) $org['id'],
            metadata: ['name' => $name, 'monthlyBudgetCents' => $monthlyBudgetCents],
        );

        return $this->repo->findOrganization($tenantId, (string) $org['id']) ?? $org;
    }

    /**
     * @return array<string, mixed>
     */
    public function addMember(
        string $tenantId,
        string $orgId,
        string $actorId,
        bool $isStoreAdmin,
        string $email,
        string $role = 'buyer',
        ?float $spendingLimitDollars = null,
    ): array {
        $org = $this->repo->findOrganization($tenantId, $orgId);
        if ($org === null) {
            throw DomainException::notFound('B2B organization not found.', 'ORG_NOT_FOUND');
        }

        $actorMember = $this->repo->findMember($tenantId, $orgId, $actorId);
        if (! $isStoreAdmin && ($actorMember === null || $actorMember['role'] !== 'org_owner')) {
            throw DomainException::forbidden('Only store admins or organization owners can add members.', 'ORG_ADMIN_REQUIRED');
        }

        if (! in_array($role, ['org_owner', 'approver', 'buyer'], true)) {
            throw DomainException::badRequest('Invalid organization role.', 'INVALID_ORG_ROLE');
        }

        $user = $this->identityApi->findUserByEmail(strtolower(trim($email)));
        if ($user === null) {
            throw DomainException::notFound("User '{$email}' was not found.", 'USER_NOT_FOUND');
        }

        $limitCents = $spendingLimitDollars !== null ? Money::fromDollars($spendingLimitDollars)->cents : null;

        return $this->repo->addMember($tenantId, $orgId, $user['id'], $role, $limitCents);
    }

    /**
     * @return array<string, mixed>
     */
    public function updateBudget(
        string $tenantId,
        string $orgId,
        string $actorId,
        bool $isStoreAdmin,
        float $monthlyBudgetDollars,
        float $approvalThresholdDollars,
    ): array {
        $org = $this->repo->findOrganization($tenantId, $orgId);
        if ($org === null) {
            throw DomainException::notFound('B2B organization not found.', 'ORG_NOT_FOUND');
        }

        $actorMember = $this->repo->findMember($tenantId, $orgId, $actorId);
        if (! $isStoreAdmin && ($actorMember === null || $actorMember['role'] !== 'org_owner')) {
            throw DomainException::forbidden('Only store admins or organization owners can update budgets.');
        }

        return $this->repo->updateBudget(
            $tenantId,
            $orgId,
            Money::fromDollars($monthlyBudgetDollars)->cents,
            Money::fromDollars($approvalThresholdDollars)->cents,
        );
    }

    public function authorizeAndChargeOrganizationOrder(
        string $tenantId,
        string $organizationId,
        string $userId,
        int $orderTotalCents,
    ): array {
        $this->tenancyApi->assertEntitlement($tenantId, 'b2bEnabled');

        $org = $this->repo->findOrganization($tenantId, $organizationId);
        if ($org === null || ! (bool) $org['isActive']) {
            throw DomainException::notFound('Active B2B organization not found.', 'ORG_NOT_FOUND');
        }

        $member = $this->repo->findMember($tenantId, $organizationId, $userId);
        if ($member === null) {
            throw DomainException::forbidden('You are not a member of this B2B organization.', 'ORG_NOT_MEMBER');
        }

        BudgetPolicy::assertWithinMonthlyBudget(
            (int) $org['spentThisMonthCents'],
            (int) $org['monthlyBudgetCents'],
            $orderTotalCents
        );

        $memberLimit = isset($member['spendingLimitCents'])
            ? (int) $member['spendingLimitCents']
            : null;
        BudgetPolicy::assertWithinMemberLimit($memberLimit, $orderTotalCents);

        $approvalStatus = BudgetPolicy::determineApprovalStatus(
            (string) $member['role'],
            (int) $org['approvalThresholdCents'],
            $orderTotalCents
        );

        $this->repo->incrementMonthlySpend($tenantId, $organizationId, $orderTotalCents);

        return [
            'approvalStatus' => $approvalStatus,
            'organizationName' => (string) $org['name'],
        ];
    }

    public function refundOrganizationSpend(string $tenantId, string $organizationId, int $amountCents): void
    {
        $this->repo->decrementMonthlySpend($tenantId, $organizationId, $amountCents);
    }

    /**
     * @return array<string, mixed>
     */
    public function decideOrderApproval(
        string $tenantId,
        string $orgId,
        string $orderId,
        string $actorUserId,
        string $actorEmail,
        bool $actorIsStoreAdmin,
        string $decision,
    ): array {
        $normalized = strtolower(trim($decision));
        if (! in_array($normalized, ['approved', 'rejected'], true)) {
            throw DomainException::badRequest("Decision must be 'approved' or 'rejected'.", 'INVALID_DECISION');
        }

        $actorMember = $this->repo->findMember($tenantId, $orgId, $actorUserId);
        BudgetPolicy::assertCanApprove(
            $actorMember !== null ? (string) $actorMember['role'] : null,
            $actorIsStoreAdmin
        );

        $order = $this->repo->findOrgOrder($tenantId, $orgId, $orderId);
        if ($order === null) {
            throw DomainException::notFound('Organization purchase order not found.', 'ORDER_NOT_FOUND');
        }

        if ((string) $order['approvalStatus'] !== 'pending_approval') {
            throw DomainException::badRequest('Order is not awaiting approval.', 'ORDER_NOT_PENDING_APPROVAL');
        }

        $updated = $this->repo->updateOrderApprovalDecision($tenantId, $orderId, $normalized, $actorUserId);

        if ($normalized === 'rejected') {
            $this->commerceApi->restoreOrderInventory($tenantId, $orderId);
            $this->repo->decrementMonthlySpend($tenantId, $orgId, (int) $order['totalOrderCents']);
        }

        if (! empty($order['userId'])) {
            $this->governanceApi->notifyUser(
                tenantId: $tenantId,
                userId: (string) $order['userId'],
                type: $normalized === 'approved' ? 'b2b_order_approved' : 'b2b_order_rejected',
                title: $normalized === 'approved' ? 'B2B Purchase Order Approved' : 'B2B Purchase Order Rejected',
                message: "PO {$order['poNumber']} ({$order['orderNumber']}) was {$normalized}.",
                link: "/orders/{$orderId}",
            );
        }

        $this->governanceApi->recordAudit(
            tenantId: $tenantId,
            actorId: $actorUserId,
            actorEmail: $actorEmail,
            action: "b2b_order.{$normalized}",
            entityType: 'order',
            entityId: $orderId,
            metadata: ['organizationId' => $orgId, 'poNumber' => $order['poNumber']],
        );

        return $updated;
    }
}
