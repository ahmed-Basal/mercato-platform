<?php

declare(strict_types=1);

namespace App\Modules\Billing\Domain;

use App\Shared\Kernel\DomainException;

final class PlanPolicy
{
    public static function resolveIsolationTierForPlan(string $planCode): string
    {
        return $planCode === 'enterprise' ? 'bridge' : 'pool';
    }

    public static function assertValidInterval(string $interval): string
    {
        $normalized = strtolower(trim($interval));
        if (! in_array($normalized, ['monthly', 'yearly'], true)) {
            throw DomainException::badRequest("Billing interval must be 'monthly' or 'yearly'.", 'INVALID_BILLING_INTERVAL');
        }

        return $normalized;
    }

    public static function priceForInterval(int $monthlyCents, int $yearlyCents, string $interval): int
    {
        return $interval === 'yearly' ? $yearlyCents : $monthlyCents;
    }
}
