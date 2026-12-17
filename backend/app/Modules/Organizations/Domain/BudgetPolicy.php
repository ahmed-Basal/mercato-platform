<?php

declare(strict_types=1);

namespace App\Modules\Organizations\Domain;

use App\Shared\Kernel\DomainException;

final class BudgetPolicy
{
    public static function assertWithinMonthlyBudget(int $spentCents, int $monthlyBudgetCents, int $orderTotalCents): void
    {
        if (($spentCents + $orderTotalCents) > $monthlyBudgetCents) {
            throw DomainException::badRequest(
                'Order exceeds organization monthly spending budget.',
                'ORG_BUDGET_EXCEEDED',
                [
                    'spentCents' => $spentCents,
                    'monthlyBudgetCents' => $monthlyBudgetCents,
                    'orderTotalCents' => $orderTotalCents,
                ]
            );
        }
    }

    public static function assertWithinMemberLimit(?int $memberSpendingLimitCents, int $orderTotalCents): void
    {
        if ($memberSpendingLimitCents !== null && $orderTotalCents > $memberSpendingLimitCents) {
            throw DomainException::badRequest(
                'Order exceeds your personal B2B member spending limit.',
                'MEMBER_LIMIT_EXCEEDED',
                ['limitCents' => $memberSpendingLimitCents, 'orderTotalCents' => $orderTotalCents]
            );
        }
    }

    public static function determineApprovalStatus(string $memberRole, int $approvalThresholdCents, int $orderTotalCents): string
    {
        if (in_array($memberRole, ['org_owner', 'approver'], true)) {
            return 'not_required';
        }

        return $orderTotalCents > $approvalThresholdCents ? 'pending_approval' : 'not_required';
    }

    public static function assertCanApprove(?string $memberRole, bool $isStoreAdmin): void
    {
        if ($isStoreAdmin || in_array($memberRole, ['org_owner', 'approver'], true)) {
            return;
        }

        throw DomainException::forbidden(
            'Only an organization owner, approver, or store admin can decide B2B order approvals.',
            'APPROVAL_FORBIDDEN'
        );
    }
}
