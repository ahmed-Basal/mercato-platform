<?php

declare(strict_types=1);

namespace App\Modules\Billing\Infrastructure;

use App\Modules\Billing\Application\BillingRepositoryPort;
use App\Shared\Kernel\DomainException;
use App\Shared\Platform\Database\TenantRlsSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PgBillingRepository implements BillingRepositoryPort
{
    public function __construct(
        private readonly TenantRlsSession $rls,
    ) {}

    public function listActivePlans(): array
    {
        return $this->rls->asControlPlane(static function (): array {
            $rows = DB::table('plans')
                ->where('is_active', true)
                ->orderBy('price_monthly_cents')
                ->get();

            return array_values(array_map([self::class, 'mapPlan'], $rows->all()));
        });
    }

    public function findPlanByCode(string $code): ?array
    {
        return $this->rls->asControlPlane(static function () use ($code): ?array {
            $row = DB::table('plans')->where('code', $code)->first();

            return $row !== null ? self::mapPlan($row) : null;
        });
    }

    public function findSubscriptionByTenantId(string $tenantId): ?array
    {
        return $this->rls->asControlPlane(static function () use ($tenantId): ?array {
            $row = DB::table('subscriptions')->where('tenant_id', $tenantId)->first();

            return $row !== null ? self::mapSubscription($row) : null;
        });
    }

    public function findSubscriptionByStripeId(?string $stripeSubscriptionId, ?string $stripeCustomerId): ?array
    {
        return $this->rls->asControlPlane(static function () use ($stripeSubscriptionId, $stripeCustomerId): ?array {
            $query = DB::table('subscriptions');
            if ($stripeSubscriptionId !== null && $stripeSubscriptionId !== '') {
                $row = (clone $query)->where('stripe_subscription_id', $stripeSubscriptionId)->first();
                if ($row !== null) {
                    return self::mapSubscription($row);
                }
            }
            if ($stripeCustomerId !== null && $stripeCustomerId !== '') {
                $row = (clone $query)->where('stripe_customer_id', $stripeCustomerId)->first();
                if ($row !== null) {
                    return self::mapSubscription($row);
                }
            }

            return null;
        });
    }

    public function activatePlanForTenant(
        string $tenantId,
        string $planId,
        string $planCode,
        string $interval,
        string $isolationTier,
        ?string $stripeCustomerId = null,
        ?string $stripeSubscriptionId = null,
    ): array {
        return $this->rls->asControlPlane(static function () use (
            $tenantId,
            $planId,
            $interval,
            $isolationTier,
            $stripeCustomerId,
            $stripeSubscriptionId
        ): array {
            $now = Carbon::now();
            $periodEnd = $interval === 'yearly' ? $now->copy()->addYear() : $now->copy()->addMonth();

            $tenantUpdate = [
                'isolation_tier' => $isolationTier,
                'updated_at' => $now,
            ];
            if ($stripeCustomerId !== null && $stripeCustomerId !== '') {
                $tenantUpdate['stripe_customer_id'] = $stripeCustomerId;
            }
            DB::table('tenants')->where('id', $tenantId)->update($tenantUpdate);

            $existing = DB::table('subscriptions')->where('tenant_id', $tenantId)->first();
            $subData = [
                'plan_id' => $planId,
                'status' => 'active',
                'billing_interval' => $interval,
                'current_period_start' => $now,
                'current_period_end' => $periodEnd,
                'cancel_at_period_end' => false,
                'grace_period_ends_at' => null,
                'updated_at' => $now,
            ];
            if ($stripeCustomerId !== null && $stripeCustomerId !== '') {
                $subData['stripe_customer_id'] = $stripeCustomerId;
            }
            if ($stripeSubscriptionId !== null && $stripeSubscriptionId !== '') {
                $subData['stripe_subscription_id'] = $stripeSubscriptionId;
            }

            if ($existing !== null) {
                DB::table('subscriptions')->where('id', $existing->id)->update($subData);
                $subId = (string) $existing->id;
            } else {
                $subId = (string) Str::ulid();
                DB::table('subscriptions')->insert([
                    'id' => $subId,
                    'tenant_id' => $tenantId,
                    ...$subData,
                    'created_at' => $now,
                ]);
            }

            $fresh = DB::table('subscriptions')->where('id', $subId)->first();
            if ($fresh === null) {
                throw DomainException::notFound('Subscription update failed.');
            }

            return self::mapSubscription($fresh);
        });
    }

    public function markCancelAtPeriodEnd(string $tenantId): array
    {
        return $this->rls->asControlPlane(static function () use ($tenantId): array {
            DB::table('subscriptions')
                ->where('tenant_id', $tenantId)
                ->update(['cancel_at_period_end' => true, 'updated_at' => Carbon::now()]);
            $row = DB::table('subscriptions')->where('tenant_id', $tenantId)->first();
            if ($row === null) {
                throw DomainException::notFound('Subscription not found for tenant.');
            }

            return self::mapSubscription($row);
        });
    }

    public function markPastDueWithGracePeriod(string $tenantId, int $graceDays = 7): void
    {
        $this->rls->asControlPlane(static function () use ($tenantId, $graceDays): void {
            DB::table('subscriptions')
                ->where('tenant_id', $tenantId)
                ->update([
                    'status' => 'past_due',
                    'grace_period_ends_at' => Carbon::now()->addDays($graceDays),
                    'updated_at' => Carbon::now(),
                ]);
        });
    }

    public function markSubscriptionActiveAndClearGrace(string $tenantId): void
    {
        $this->rls->asControlPlane(static function () use ($tenantId): void {
            DB::table('subscriptions')
                ->where('tenant_id', $tenantId)
                ->update([
                    'status' => 'active',
                    'grace_period_ends_at' => null,
                    'updated_at' => Carbon::now(),
                ]);
        });
    }

    public function downgradeToFreeOnCancellation(string $tenantId): void
    {
        $this->rls->asControlPlane(static function () use ($tenantId): void {
            $freePlan = DB::table('plans')->where('code', 'free')->first();
            if ($freePlan === null) {
                return;
            }
            $now = Carbon::now();
            DB::table('tenants')->where('id', $tenantId)->update([
                'isolation_tier' => 'pool',
                'updated_at' => $now,
            ]);
            DB::table('subscriptions')->where('tenant_id', $tenantId)->update([
                'plan_id' => $freePlan->id,
                'status' => 'canceled',
                'cancel_at_period_end' => false,
                'grace_period_ends_at' => null,
                'updated_at' => $now,
            ]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private static function mapPlan(\stdClass $row): array
    {
        $features = is_string($row->features) ? json_decode($row->features, true) : ($row->features ?? []);

        return [
            'id' => (string) $row->id,
            'code' => (string) $row->code,
            'name' => (string) $row->name,
            'description' => (string) $row->description,
            'priceMonthlyCents' => (int) $row->price_monthly_cents,
            'priceYearlyCents' => (int) $row->price_yearly_cents,
            'quotas' => [
                'maxProducts' => (int) $row->max_products,
                'maxStaff' => (int) $row->max_staff,
                'maxOrganizations' => (int) $row->max_organizations,
                'maxOrdersPerMonth' => (int) $row->max_orders_per_month,
                'rateLimitRps' => (int) $row->rate_limit_rps,
            ],
            'entitlements' => [
                'customDomainEnabled' => (bool) $row->custom_domain_enabled,
                'b2bEnabled' => (bool) $row->b2b_enabled,
                'analyticsEnabled' => (bool) $row->analytics_enabled,
            ],
            'features' => is_array($features) ? $features : [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function mapSubscription(\stdClass $row): array
    {
        return [
            'id' => (string) $row->id,
            'tenantId' => (string) $row->tenant_id,
            'planId' => (string) $row->plan_id,
            'stripeCustomerId' => $row->stripe_customer_id,
            'stripeSubscriptionId' => $row->stripe_subscription_id,
            'status' => (string) $row->status,
            'billingInterval' => (string) $row->billing_interval,
            'currentPeriodStart' => $row->current_period_start,
            'currentPeriodEnd' => $row->current_period_end,
            'cancelAtPeriodEnd' => (bool) $row->cancel_at_period_end,
            'gracePeriodEndsAt' => $row->grace_period_ends_at,
        ];
    }
}
