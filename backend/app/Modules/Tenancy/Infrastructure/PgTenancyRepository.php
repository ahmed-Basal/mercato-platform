<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Infrastructure;

use App\Modules\Tenancy\Application\TenancyRepositoryPort;
use App\Shared\Kernel\DomainException;
use App\Shared\Platform\Database\TenantRlsSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PgTenancyRepository implements TenancyRepositoryPort
{
    public function __construct(
        private readonly TenantRlsSession $rls,
    ) {}

    public function listPublicStores(): array
    {
        return $this->rls->asControlPlane(static function (): array {
            $rows = DB::table('tenants as t')
                ->leftJoin('subscriptions as s', 's.tenant_id', '=', 't.id')
                ->leftJoin('plans as p', 'p.id', '=', 's.plan_id')
                ->where('t.status', 'active')
                ->orderBy('t.created_at')
                ->select([
                    't.*',
                    'p.code as plan_code',
                    'p.name as plan_name',
                ])
                ->get();

            $result = [];
            foreach ($rows as $row) {
                $productsCount = (int) DB::table('products')->where('tenant_id', $row->id)->count();
                $result[] = [
                    'id' => (string) $row->id,
                    'name' => (string) $row->name,
                    'slug' => (string) $row->slug,
                    'tagline' => $row->tagline,
                    'description' => $row->description,
                    'logoUrl' => $row->logo_url,
                    'primaryColor' => (string) $row->primary_color,
                    'currency' => (string) $row->currency,
                    'isolationTier' => (string) $row->isolation_tier,
                    'status' => (string) $row->status,
                    'planCode' => (string) ($row->plan_code ?? 'free'),
                    'planName' => (string) ($row->plan_name ?? 'Starter Free'),
                    'productsCount' => $productsCount,
                    'storefrontPath' => '/s/' . $row->slug,
                ];
            }

            return $result;
        });
    }

    public function findTenantWithEntitlements(string $tenantId): ?array
    {
        return $this->rls->asControlPlane(static function () use ($tenantId): ?array {
            $tenant = DB::table('tenants')->where('id', $tenantId)->first();
            if ($tenant === null) {
                return null;
            }

            $sub = DB::table('subscriptions')->where('tenant_id', $tenantId)->first();
            $plan = $sub !== null
                ? DB::table('plans')->where('id', $sub->plan_id)->first()
                : DB::table('plans')->where('code', 'free')->first();

            if ($plan === null) {
                throw DomainException::notFound('Default SaaS plan not seeded.', 'PLAN_NOT_FOUND');
            }

            $monthStart = Carbon::now()->startOfMonth();

            $productsCount = (int) DB::table('products')->where('tenant_id', $tenantId)->count();
            $staffCount = (int) DB::table('tenant_memberships')
                ->where('tenant_id', $tenantId)
                ->whereIn('role', ['owner', 'admin', 'manager', 'staff'])
                ->count();
            $orgsCount = (int) DB::table('organizations')->where('tenant_id', $tenantId)->count();
            $ordersThisMonth = (int) DB::table('orders')
                ->where('tenant_id', $tenantId)
                ->where('created_at', '>=', $monthStart)
                ->count();

            $features = is_string($plan->features) ? json_decode($plan->features, true) : ($plan->features ?? []);

            return [
                'tenant' => [
                    'id' => (string) $tenant->id,
                    'name' => (string) $tenant->name,
                    'slug' => (string) $tenant->slug,
                    'tagline' => $tenant->tagline,
                    'description' => $tenant->description,
                    'logoUrl' => $tenant->logo_url,
                    'primaryColor' => (string) $tenant->primary_color,
                    'currency' => (string) $tenant->currency,
                    'customDomain' => $tenant->custom_domain,
                    'isolationTier' => (string) $tenant->isolation_tier,
                    'status' => (string) $tenant->status,
                    'rlsEnforced' => true,
                ],
                'plan' => [
                    'id' => (string) $plan->id,
                    'code' => (string) $plan->code,
                    'name' => (string) $plan->name,
                    'description' => (string) $plan->description,
                    'priceMonthlyCents' => (int) $plan->price_monthly_cents,
                    'priceYearlyCents' => (int) $plan->price_yearly_cents,
                    'quotas' => [
                        'maxProducts' => (int) $plan->max_products,
                        'maxStaff' => (int) $plan->max_staff,
                        'maxOrganizations' => (int) $plan->max_organizations,
                        'maxOrdersPerMonth' => (int) $plan->max_orders_per_month,
                        'rateLimitRps' => (int) $plan->rate_limit_rps,
                    ],
                    'entitlements' => [
                        'customDomainEnabled' => (bool) $plan->custom_domain_enabled,
                        'b2bEnabled' => (bool) $plan->b2b_enabled,
                        'analyticsEnabled' => (bool) $plan->analytics_enabled,
                    ],
                    'features' => is_array($features) ? $features : [],
                ],
                'subscription' => $sub !== null ? [
                    'id' => (string) $sub->id,
                    'status' => (string) $sub->status,
                    'billingInterval' => (string) $sub->billing_interval,
                    'currentPeriodStart' => $sub->current_period_start,
                    'currentPeriodEnd' => $sub->current_period_end,
                    'cancelAtPeriodEnd' => (bool) $sub->cancel_at_period_end,
                    'gracePeriodEndsAt' => $sub->grace_period_ends_at,
                ] : null,
                'usage' => [
                    'products' => $productsCount,
                    'staff' => $staffCount,
                    'organizations' => $orgsCount,
                    'ordersThisMonth' => $ordersThisMonth,
                ],
            ];
        });
    }

    public function findTenantBySlug(string $slug): ?array
    {
        return $this->rls->asControlPlane(static function () use ($slug): ?array {
            $t = DB::table('tenants')->where('slug', $slug)->first();
            if ($t === null) {
                return null;
            }

            return [
                'id' => (string) $t->id,
                'name' => (string) $t->name,
                'slug' => (string) $t->slug,
                'tagline' => $t->tagline,
                'description' => $t->description,
                'logoUrl' => $t->logo_url,
                'primaryColor' => (string) $t->primary_color,
                'currency' => (string) $t->currency,
                'isolationTier' => (string) $t->isolation_tier,
                'status' => (string) $t->status,
            ];
        });
    }

    public function listUserTenants(string $userId): array
    {
        return $this->rls->asControlPlane(static function () use ($userId): array {
            $rows = DB::table('tenant_memberships as m')
                ->join('tenants as t', 't.id', '=', 'm.tenant_id')
                ->leftJoin('subscriptions as s', 's.tenant_id', '=', 't.id')
                ->leftJoin('plans as p', 'p.id', '=', 's.plan_id')
                ->where('m.user_id', $userId)
                ->select(['m.role', 't.*', 'p.code as plan_code', 'p.name as plan_name'])
                ->get();

            return array_values(array_map(static fn (\stdClass $row): array => [
                'role' => (string) $row->role,
                'tenant' => [
                    'id' => (string) $row->id,
                    'name' => (string) $row->name,
                    'slug' => (string) $row->slug,
                    'tagline' => $row->tagline,
                    'primaryColor' => (string) $row->primary_color,
                    'isolationTier' => (string) $row->isolation_tier,
                    'planCode' => (string) ($row->plan_code ?? 'free'),
                    'planName' => (string) ($row->plan_name ?? 'Starter Free'),
                ],
            ], $rows->all()));
        });
    }

    public function getMembershipRole(string $tenantId, string $userId): ?string
    {
        return $this->rls->asControlPlane(static function () use ($tenantId, $userId): ?string {
            $row = DB::table('tenant_memberships')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->first();

            return $row !== null ? (string) $row->role : null;
        });
    }

    public function createStoreWithOwner(string $userId, array $data, string $planCode): array
    {
        return $this->rls->asControlPlane(static function () use ($userId, $data, $planCode): array {
            $plan = DB::table('plans')->where('code', $planCode)->first()
                ?? DB::table('plans')->where('code', 'free')->first();

            if ($plan === null) {
                throw DomainException::notFound('SaaS plan not found.', 'PLAN_NOT_FOUND');
            }

            $now = Carbon::now();
            $tenantId = (string) Str::ulid();
            $isolationTier = $plan->code === 'enterprise' ? 'bridge' : 'pool';

            DB::table('tenants')->insert([
                'id' => $tenantId,
                'name' => (string) $data['name'],
                'slug' => (string) $data['slug'],
                'tagline' => $data['tagline'] ?? null,
                'description' => $data['description'] ?? null,
                'primary_color' => (string) ($data['primaryColor'] ?? '#B44B2A'),
                'currency' => (string) ($data['currency'] ?? 'USD'),
                'isolation_tier' => $isolationTier,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('subscriptions')->insert([
                'id' => (string) Str::ulid(),
                'tenant_id' => $tenantId,
                'plan_id' => $plan->id,
                'status' => 'active',
                'billing_interval' => 'monthly',
                'current_period_start' => $now,
                'current_period_end' => $now->copy()->addDays(30),
                'cancel_at_period_end' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('tenant_memberships')->insert([
                'id' => (string) Str::ulid(),
                'tenant_id' => $tenantId,
                'user_id' => $userId,
                'role' => 'owner',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return [
                'id' => $tenantId,
                'name' => (string) $data['name'],
                'slug' => (string) $data['slug'],
                'tagline' => $data['tagline'] ?? null,
                'description' => $data['description'] ?? null,
                'primaryColor' => (string) ($data['primaryColor'] ?? '#B44B2A'),
                'currency' => (string) ($data['currency'] ?? 'USD'),
                'isolationTier' => $isolationTier,
                'planCode' => (string) $plan->code,
                'status' => 'active',
            ];
        });
    }

    public function updateTenantSettings(string $tenantId, array $updates): array
    {
        return $this->rls->asControlPlane(static function () use ($tenantId, $updates): array {
            $payload = ['updated_at' => Carbon::now()];
            $map = [
                'name' => 'name',
                'tagline' => 'tagline',
                'description' => 'description',
                'logoUrl' => 'logo_url',
                'primaryColor' => 'primary_color',
                'currency' => 'currency',
                'customDomain' => 'custom_domain',
            ];
            foreach ($map as $camel => $col) {
                if (array_key_exists($camel, $updates)) {
                    $payload[$col] = $updates[$camel];
                }
            }

            DB::table('tenants')->where('id', $tenantId)->update($payload);
            $row = DB::table('tenants')->where('id', $tenantId)->first();
            if ($row === null) {
                throw DomainException::notFound('Tenant not found.', 'TENANT_NOT_FOUND');
            }

            return [
                'id' => (string) $row->id,
                'name' => (string) $row->name,
                'slug' => (string) $row->slug,
                'tagline' => $row->tagline,
                'description' => $row->description,
                'logoUrl' => $row->logo_url,
                'primaryColor' => (string) $row->primary_color,
                'currency' => (string) $row->currency,
                'customDomain' => $row->custom_domain,
                'isolationTier' => (string) $row->isolation_tier,
                'status' => (string) $row->status,
            ];
        });
    }

    public function listStaffMembers(string $tenantId): array
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId): array {
            $rows = DB::table('tenant_memberships as m')
                ->join('users as u', 'u.id', '=', 'm.user_id')
                ->where('m.tenant_id', $tenantId)
                ->select(['m.id', 'm.role', 'm.created_at', 'u.id as user_id', 'u.name', 'u.email'])
                ->orderBy('m.created_at')
                ->get();

            return array_values(array_map(static fn (\stdClass $r): array => [
                'id' => (string) $r->id,
                'role' => (string) $r->role,
                'userId' => (string) $r->user_id,
                'name' => (string) $r->name,
                'email' => (string) $r->email,
                'createdAt' => $r->created_at,
            ], $rows->all()));
        });
    }

    public function upsertMembership(string $tenantId, string $userId, string $role, ?string $invitedById = null): array
    {
        return $this->rls->asControlPlane(static function () use ($tenantId, $userId, $role, $invitedById): array {
            $now = Carbon::now();
            $existing = DB::table('tenant_memberships')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->first();

            if ($existing !== null) {
                DB::table('tenant_memberships')->where('id', $existing->id)->update([
                    'role' => $role,
                    'updated_at' => $now,
                ]);
                $id = (string) $existing->id;
            } else {
                $id = (string) Str::ulid();
                DB::table('tenant_memberships')->insert([
                    'id' => $id,
                    'tenant_id' => $tenantId,
                    'user_id' => $userId,
                    'role' => $role,
                    'invited_by_id' => $invitedById,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            return [
                'id' => $id,
                'tenantId' => $tenantId,
                'userId' => $userId,
                'role' => $role,
            ];
        });
    }
}
