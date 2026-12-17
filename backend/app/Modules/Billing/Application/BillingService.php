<?php

declare(strict_types=1);

namespace App\Modules\Billing\Application;

use App\Modules\Billing\Contracts\BillingModuleApi;
use App\Modules\Billing\Domain\PlanPolicy;
use App\Modules\Governance\Contracts\GovernanceModuleApi;
use App\Modules\Tenancy\Contracts\TenancyModuleApi;
use App\Shared\Kernel\DomainException;
use App\Shared\Platform\Stripe\StripeGateway;

final class BillingService implements BillingModuleApi
{
    public function __construct(
        private readonly BillingRepositoryPort $repo,
        private readonly TenancyModuleApi $tenancyApi,
        private readonly GovernanceModuleApi $governanceApi,
        private readonly StripeGateway $stripe,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function listPlans(): array
    {
        return $this->repo->listActivePlans();
    }

    /**
     * @return array<string, mixed>
     */
    public function getBillingSummary(string $tenantId): array
    {
        $summary = $this->tenancyApi->getTenantWithEntitlements($tenantId);
        $plans = $this->repo->listActivePlans();

        return [
            ...$summary,
            'stripeConfigured' => $this->stripe->isConfigured(),
            'availablePlans' => $plans,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function createSubscriptionCheckout(
        string $tenantId,
        string $actorId,
        string $actorEmail,
        string $planCode,
        string $interval = 'monthly',
    ): array {
        $interval = PlanPolicy::assertValidInterval($interval);
        $plan = $this->repo->findPlanByCode(strtolower(trim($planCode)));
        if ($plan === null) {
            throw DomainException::notFound("Plan '{$planCode}' not found.", 'PLAN_NOT_FOUND');
        }

        $unitAmountCents = PlanPolicy::priceForInterval(
            (int) $plan['priceMonthlyCents'],
            (int) $plan['priceYearlyCents'],
            $interval
        );

        $sub = $this->repo->findSubscriptionByTenantId($tenantId);
        $frontendUrl = rtrim((string) config('mercato.frontend_url', 'http://localhost:3000'), '/');

        // Free plan or sandbox mode (no live Stripe secret): immediately switch entitlements cleanly
        if ($unitAmountCents === 0 || ! $this->stripe->isConfigured()) {
            $isolationTier = PlanPolicy::resolveIsolationTierForPlan((string) $plan['code']);
            $updated = $this->repo->activatePlanForTenant(
                tenantId: $tenantId,
                planId: (string) $plan['id'],
                planCode: (string) $plan['code'],
                interval: $interval,
                isolationTier: $isolationTier,
                stripeCustomerId: $sub !== null ? ($sub['stripeCustomerId'] ?? null) : null,
            );

            $this->governanceApi->recordAudit(
                tenantId: $tenantId,
                actorId: $actorId,
                actorEmail: $actorEmail,
                action: 'billing.plan_changed',
                entityType: 'subscription',
                entityId: (string) $updated['id'],
                metadata: ['planCode' => $plan['code'], 'interval' => $interval, 'mode' => 'sandbox'],
            );

            return [
                'mode' => 'sandbox',
                'url' => "{$frontendUrl}/dashboard/billing?upgraded={$plan['code']}",
                'plan' => $plan,
                'subscription' => $updated,
                'isolationTier' => $isolationTier,
            ];
        }

        $session = $this->stripe->createSubscriptionCheckoutSession(
            customerEmail: $actorEmail,
            stripeCustomerId: $sub !== null ? ($sub['stripeCustomerId'] ?? null) : null,
            planName: (string) $plan['name'],
            unitAmountCents: $unitAmountCents,
            interval: $interval,
            successUrl: "{$frontendUrl}/dashboard/billing?session_id={CHECKOUT_SESSION_ID}",
            cancelUrl: "{$frontendUrl}/dashboard/billing?canceled=true",
            metadata: [
                'tenantId' => $tenantId,
                'planCode' => (string) $plan['code'],
                'billingInterval' => $interval,
            ],
        );

        return [
            'mode' => $session['mode'],
            'sessionId' => $session['sessionId'],
            'url' => $session['url'],
            'plan' => $plan,
        ];
    }

    /**
     * @return array{mode: string, url: string}
     */
    public function createPortalSession(string $tenantId): array
    {
        $sub = $this->repo->findSubscriptionByTenantId($tenantId);
        $frontendUrl = rtrim((string) config('mercato.frontend_url', 'http://localhost:3000'), '/');

        return $this->stripe->createBillingPortalSession(
            $sub !== null ? ($sub['stripeCustomerId'] ?? null) : null,
            "{$frontendUrl}/dashboard/billing"
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function cancelSubscription(string $tenantId, string $actorId, string $actorEmail): array
    {
        $updated = $this->repo->markCancelAtPeriodEnd($tenantId);

        $this->governanceApi->recordAudit(
            tenantId: $tenantId,
            actorId: $actorId,
            actorEmail: $actorEmail,
            action: 'billing.subscription_cancel_scheduled',
            entityType: 'subscription',
            entityId: (string) $updated['id'],
        );

        return $updated;
    }

    public function handleSubscriptionWebhookEvent(string $eventType, array $stripeObject): array
    {
        $metadata = is_array($stripeObject['metadata'] ?? null) ? $stripeObject['metadata'] : [];

        if ($eventType === 'checkout.session.completed' && ($stripeObject['mode'] ?? '') === 'subscription') {
            $tenantId = (string) ($metadata['tenantId'] ?? '');
            $planCode = strtolower((string) ($metadata['planCode'] ?? 'pro'));
            $interval = PlanPolicy::assertValidInterval((string) ($metadata['billingInterval'] ?? 'monthly'));

            if ($tenantId === '') {
                throw DomainException::badRequest('Missing tenantId in Stripe subscription checkout metadata.');
            }

            $plan = $this->repo->findPlanByCode($planCode);
            if ($plan === null) {
                throw DomainException::notFound("Plan '{$planCode}' not found.");
            }

            $isolationTier = PlanPolicy::resolveIsolationTierForPlan($planCode);
            $updated = $this->repo->activatePlanForTenant(
                tenantId: $tenantId,
                planId: (string) $plan['id'],
                planCode: $planCode,
                interval: $interval,
                isolationTier: $isolationTier,
                stripeCustomerId: isset($stripeObject['customer']) ? (string) $stripeObject['customer'] : null,
                stripeSubscriptionId: isset($stripeObject['subscription']) ? (string) $stripeObject['subscription'] : null,
            );

            return [
                'handled' => true,
                'tenantId' => $tenantId,
                'planCode' => $planCode,
                'isolationTier' => $isolationTier,
                'subscriptionId' => $updated['id'],
            ];
        }

        $stripeSubId = isset($stripeObject['subscription'])
            ? (string) $stripeObject['subscription']
            : (isset($stripeObject['id']) && str_starts_with((string) $stripeObject['id'], 'sub_') ? (string) $stripeObject['id'] : null);
        $stripeCustomerId = isset($stripeObject['customer']) ? (string) $stripeObject['customer'] : null;

        $sub = $this->repo->findSubscriptionByStripeId($stripeSubId, $stripeCustomerId);
        if ($sub === null) {
            return ['handled' => false, 'reason' => 'subscription_not_found'];
        }

        $tenantId = (string) $sub['tenantId'];

        if ($eventType === 'invoice.payment_failed') {
            $this->repo->markPastDueWithGracePeriod($tenantId, 7);

            return ['handled' => true, 'tenantId' => $tenantId, 'status' => 'past_due'];
        }

        if ($eventType === 'invoice.paid' || $eventType === 'invoice.payment_succeeded') {
            $this->repo->markSubscriptionActiveAndClearGrace($tenantId);

            return ['handled' => true, 'tenantId' => $tenantId, 'status' => 'active'];
        }

        if ($eventType === 'customer.subscription.deleted') {
            $this->repo->downgradeToFreeOnCancellation($tenantId);

            return ['handled' => true, 'tenantId' => $tenantId, 'status' => 'canceled', 'planCode' => 'free'];
        }

        return ['handled' => true, 'tenantId' => $tenantId, 'eventType' => $eventType];
    }
}
