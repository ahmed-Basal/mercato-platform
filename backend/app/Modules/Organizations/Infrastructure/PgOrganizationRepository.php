<?php

declare(strict_types=1);

namespace App\Modules\Organizations\Infrastructure;

use App\Modules\Organizations\Application\OrganizationRepositoryPort;
use App\Shared\Kernel\DomainException;
use App\Shared\Platform\Database\TenantRlsSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PgOrganizationRepository implements OrganizationRepositoryPort
{
    public function __construct(
        private readonly TenantRlsSession $rls,
    ) {}

    public function listOrganizations(string $tenantId, ?string $onlyForUserId = null): array
    {
        return $this->rls->forTenant($tenantId, function () use ($tenantId, $onlyForUserId): array {
            $query = DB::table('organizations')->where('tenant_id', $tenantId);
            if ($onlyForUserId !== null) {
                $orgIds = DB::table('organization_members')
                    ->where('tenant_id', $tenantId)
                    ->where('user_id', $onlyForUserId)
                    ->pluck('organization_id')
                    ->all();
                $query->whereIn('id', $orgIds);
            }

            $rows = $query->orderByDesc('created_at')->get();
            $out = [];
            foreach ($rows as $row) {
                $out[] = $this->hydrateOrganization($tenantId, $row);
            }

            return $out;
        });
    }

    public function findOrganization(string $tenantId, string $orgId): ?array
    {
        return $this->rls->forTenant($tenantId, function () use ($tenantId, $orgId): ?array {
            $row = DB::table('organizations')
                ->where('tenant_id', $tenantId)
                ->where('id', $orgId)
                ->first();

            return $row !== null ? $this->hydrateOrganization($tenantId, $row) : null;
        });
    }

    public function createOrganization(string $tenantId, array $data): array
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId, $data): array {
            $exists = DB::table('organizations')
                ->where('tenant_id', $tenantId)
                ->where('slug', $data['slug'])
                ->exists();
            if ($exists) {
                throw DomainException::conflict('An organization with this slug already exists in this store.', 'ORG_SLUG_TAKEN');
            }

            $now = Carbon::now();
            $id = (string) Str::ulid();
            DB::table('organizations')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'name' => (string) $data['name'],
                'slug' => (string) $data['slug'],
                'tax_id' => $data['taxId'] ?? null,
                'billing_email' => $data['billingEmail'] ?? null,
                'monthly_budget_cents' => (int) $data['monthlyBudgetCents'],
                'spent_this_month_cents' => 0,
                'approval_threshold_cents' => (int) $data['approvalThresholdCents'],
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return [
                'id' => $id,
                'tenantId' => $tenantId,
                'name' => (string) $data['name'],
                'slug' => (string) $data['slug'],
                'taxId' => $data['taxId'] ?? null,
                'billingEmail' => $data['billingEmail'] ?? null,
                'monthlyBudgetCents' => (int) $data['monthlyBudgetCents'],
                'spentThisMonthCents' => 0,
                'approvalThresholdCents' => (int) $data['approvalThresholdCents'],
                'isActive' => true,
            ];
        });
    }

    public function addMember(
        string $tenantId,
        string $orgId,
        string $userId,
        string $role,
        ?int $spendingLimitCents,
    ): array {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId, $orgId, $userId, $role, $spendingLimitCents): array {
            $existing = DB::table('organization_members')
                ->where('tenant_id', $tenantId)
                ->where('organization_id', $orgId)
                ->where('user_id', $userId)
                ->first();

            if ($existing !== null) {
                DB::table('organization_members')->where('id', $existing->id)->update([
                    'role' => $role,
                    'spending_limit_cents' => $spendingLimitCents,
                ]);
                $id = (string) $existing->id;
            } else {
                $id = (string) Str::ulid();
                DB::table('organization_members')->insert([
                    'id' => $id,
                    'tenant_id' => $tenantId,
                    'organization_id' => $orgId,
                    'user_id' => $userId,
                    'role' => $role,
                    'spending_limit_cents' => $spendingLimitCents,
                    'created_at' => Carbon::now(),
                ]);
            }

            return [
                'id' => $id,
                'organizationId' => $orgId,
                'userId' => $userId,
                'role' => $role,
                'spendingLimitCents' => $spendingLimitCents,
            ];
        });
    }

    public function findMember(string $tenantId, string $orgId, string $userId): ?array
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId, $orgId, $userId): ?array {
            $row = DB::table('organization_members')
                ->where('tenant_id', $tenantId)
                ->where('organization_id', $orgId)
                ->where('user_id', $userId)
                ->first();

            if ($row === null) {
                return null;
            }

            return [
                'id' => (string) $row->id,
                'organizationId' => (string) $row->organization_id,
                'userId' => (string) $row->user_id,
                'role' => (string) $row->role,
                'spendingLimitCents' => $row->spending_limit_cents !== null ? (int) $row->spending_limit_cents : null,
            ];
        });
    }

    public function updateBudget(string $tenantId, string $orgId, int $monthlyBudgetCents, int $approvalThresholdCents): array
    {
        return $this->rls->forTenant($tenantId, function () use ($tenantId, $orgId, $monthlyBudgetCents, $approvalThresholdCents): array {
            DB::table('organizations')
                ->where('tenant_id', $tenantId)
                ->where('id', $orgId)
                ->update([
                    'monthly_budget_cents' => $monthlyBudgetCents,
                    'approval_threshold_cents' => $approvalThresholdCents,
                    'updated_at' => Carbon::now(),
                ]);

            $row = DB::table('organizations')->where('tenant_id', $tenantId)->where('id', $orgId)->first();
            if ($row === null) {
                throw DomainException::notFound('Organization not found.');
            }

            return $this->hydrateOrganization($tenantId, $row);
        });
    }

    public function incrementMonthlySpend(string $tenantId, string $orgId, int $amountCents): void
    {
        $this->rls->forTenant($tenantId, static function () use ($tenantId, $orgId, $amountCents): void {
            DB::table('organizations')
                ->where('tenant_id', $tenantId)
                ->where('id', $orgId)
                ->increment('spent_this_month_cents', $amountCents, ['updated_at' => Carbon::now()]);
        });
    }

    public function decrementMonthlySpend(string $tenantId, string $orgId, int $amountCents): void
    {
        $this->rls->forTenant($tenantId, static function () use ($tenantId, $orgId, $amountCents): void {
            DB::statement(
                'UPDATE organizations SET spent_this_month_cents = GREATEST(0, spent_this_month_cents - ?), updated_at = ? WHERE tenant_id = ? AND id = ?',
                [$amountCents, Carbon::now(), $tenantId, $orgId]
            );
        });
    }

    public function findOrgOrder(string $tenantId, string $orgId, string $orderId): ?array
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId, $orgId, $orderId): ?array {
            $row = DB::table('orders')
                ->where('tenant_id', $tenantId)
                ->where('organization_id', $orgId)
                ->where('id', $orderId)
                ->first();

            if ($row === null) {
                return null;
            }

            return [
                'id' => (string) $row->id,
                'orderNumber' => (string) $row->order_number,
                'userId' => $row->user_id,
                'organizationId' => (string) $row->organization_id,
                'poNumber' => $row->po_number,
                'approvalStatus' => (string) $row->approval_status,
                'status' => (string) $row->status,
                'totalOrderPrice' => (float) $row->total_order_price,
                'totalOrderCents' => (int) $row->total_order_cents,
            ];
        });
    }

    public function updateOrderApprovalDecision(
        string $tenantId,
        string $orderId,
        string $decision,
        string $actorUserId,
    ): array {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId, $orderId, $decision, $actorUserId): array {
            $now = Carbon::now();
            $update = [
                'approval_status' => $decision,
                'approved_by_id' => $actorUserId,
                'approved_at' => $now,
                'updated_at' => $now,
            ];

            if ($decision === 'approved') {
                $update['status'] = 'confirmed';
            } else {
                $update['status'] = 'cancelled';
                $update['cancelled_at'] = $now;
                $update['cancel_reason'] = 'Rejected during B2B organization approval';
            }

            DB::table('orders')
                ->where('tenant_id', $tenantId)
                ->where('id', $orderId)
                ->update($update);

            $row = DB::table('orders')->where('tenant_id', $tenantId)->where('id', $orderId)->first();
            if ($row === null) {
                throw DomainException::notFound('Order not found.');
            }

            return [
                'id' => (string) $row->id,
                'orderNumber' => (string) $row->order_number,
                'poNumber' => $row->po_number,
                'approvalStatus' => (string) $row->approval_status,
                'status' => (string) $row->status,
                'approvedById' => $row->approved_by_id,
                'approvedAt' => $row->approved_at,
                'totalOrderPrice' => (float) $row->total_order_price,
                'totalOrderCents' => (int) $row->total_order_cents,
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function hydrateOrganization(string $tenantId, \stdClass $row): array
    {
        $members = DB::table('organization_members as om')
            ->join('users as u', 'u.id', '=', 'om.user_id')
            ->where('om.tenant_id', $tenantId)
            ->where('om.organization_id', $row->id)
            ->select(['om.*', 'u.name', 'u.email'])
            ->get();

        $orders = DB::table('orders')
            ->where('tenant_id', $tenantId)
            ->where('organization_id', $row->id)
            ->orderByDesc('created_at')
            ->limit(25)
            ->get();

        return [
            'id' => (string) $row->id,
            'tenantId' => (string) $row->tenant_id,
            'name' => (string) $row->name,
            'slug' => (string) $row->slug,
            'taxId' => $row->tax_id,
            'billingEmail' => $row->billing_email,
            'monthlyBudgetCents' => (int) $row->monthly_budget_cents,
            'spentThisMonthCents' => (int) $row->spent_this_month_cents,
            'approvalThresholdCents' => (int) $row->approval_threshold_cents,
            'isActive' => (bool) $row->is_active,
            'members' => array_map(static fn (\stdClass $m): array => [
                'id' => (string) $m->id,
                'userId' => (string) $m->user_id,
                'name' => (string) $m->name,
                'email' => (string) $m->email,
                'role' => (string) $m->role,
                'spendingLimitCents' => $m->spending_limit_cents !== null ? (int) $m->spending_limit_cents : null,
            ], $members->all()),
            'orders' => array_map(static fn (\stdClass $o): array => [
                'id' => (string) $o->id,
                'orderNumber' => (string) $o->order_number,
                'poNumber' => $o->po_number,
                'customerName' => $o->customer_name,
                'customerEmail' => $o->customer_email,
                'approvalStatus' => (string) $o->approval_status,
                'status' => (string) $o->status,
                'totalOrderPrice' => (float) $o->total_order_price,
                'totalOrderCents' => (int) $o->total_order_cents,
                'createdAt' => $o->created_at,
            ], $orders->all()),
            'createdAt' => $row->created_at,
        ];
    }
}
