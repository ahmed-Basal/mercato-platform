<?php

declare(strict_types=1);

namespace App\Modules\Governance\Infrastructure;

use App\Modules\Governance\Application\GovernanceRepositoryPort;
use App\Shared\Platform\Database\TenantRlsSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PgGovernanceRepository implements GovernanceRepositoryPort
{
    public function __construct(
        private readonly TenantRlsSession $rls,
    ) {}

    public function insertAuditLog(
        string $tenantId,
        ?string $actorId,
        ?string $actorEmail,
        string $action,
        string $entityType,
        ?string $entityId,
        array $metadata,
    ): void {
        $this->rls->forTenant($tenantId, static function () use ($tenantId, $actorId, $actorEmail, $action, $entityType, $entityId, $metadata): void {
            DB::table('audit_logs')->insert([
                'id' => (string) Str::ulid(),
                'tenant_id' => $tenantId,
                'actor_id' => $actorId,
                'actor_email' => $actorEmail,
                'action' => $action,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'metadata' => json_encode($metadata),
                'created_at' => Carbon::now(),
            ]);
        });
    }

    public function listAuditLogs(string $tenantId, ?string $action = null, int $limit = 100): array
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId, $action, $limit): array {
            $q = DB::table('audit_logs')->where('tenant_id', $tenantId)->orderByDesc('created_at')->limit($limit);
            if ($action !== null && trim($action) !== '') {
                $q->where('action', 'like', '%' . trim($action) . '%');
            }

            return array_values(array_map(static fn (\stdClass $r): array => [
                'id' => (string) $r->id,
                'actorId' => $r->actor_id,
                'actorEmail' => $r->actor_email,
                'action' => (string) $r->action,
                'entityType' => (string) $r->entity_type,
                'entityId' => $r->entity_id,
                'metadata' => is_string($r->metadata) ? json_decode($r->metadata, true) : $r->metadata,
                'createdAt' => $r->created_at,
            ], $q->get()->all()));
        });
    }

    public function getAuditSummary(string $tenantId): array
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId): array {
            $total = (int) DB::table('audit_logs')->where('tenant_id', $tenantId)->count();
            $last24h = (int) DB::table('audit_logs')
                ->where('tenant_id', $tenantId)
                ->where('created_at', '>=', Carbon::now()->subDay())
                ->count();
            $topActions = DB::table('audit_logs')
                ->where('tenant_id', $tenantId)
                ->selectRaw('action, COUNT(*) as count')
                ->groupBy('action')
                ->orderByDesc('count')
                ->limit(10)
                ->get();

            return [
                'totalLogs' => $total,
                'last24Hours' => $last24h,
                'topActions' => array_map(static fn (\stdClass $r): array => [
                    'action' => (string) $r->action,
                    'count' => (int) $r->count,
                ], $topActions->all()),
            ];
        });
    }

    public function insertNotification(
        string $tenantId,
        string $userId,
        string $type,
        string $title,
        string $message,
        ?string $link,
    ): void {
        $this->rls->forTenant($tenantId, static function () use ($tenantId, $userId, $type, $title, $message, $link): void {
            DB::table('notifications')->insert([
                'id' => (string) Str::ulid(),
                'tenant_id' => $tenantId,
                'user_id' => $userId,
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'link' => $link,
                'is_read' => false,
                'created_at' => Carbon::now(),
            ]);
        });
    }

    public function listNotifications(string $tenantId, string $userId, int $limit = 30): array
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId, $userId, $limit): array {
            $rows = DB::table('notifications')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->orderByDesc('created_at')
                ->limit($limit)
                ->get();

            return array_values(array_map(static fn (\stdClass $n): array => [
                'id' => (string) $n->id,
                'type' => (string) $n->type,
                'title' => (string) $n->title,
                'message' => (string) $n->message,
                'link' => $n->link,
                'isRead' => (bool) $n->is_read,
                'createdAt' => $n->created_at,
            ], $rows->all()));
        });
    }

    public function markNotificationRead(string $tenantId, string $userId, string $notificationId): void
    {
        $this->rls->forTenant($tenantId, static function () use ($tenantId, $userId, $notificationId): void {
            DB::table('notifications')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->where('id', $notificationId)
                ->update(['is_read' => true]);
        });
    }

    public function markAllNotificationsRead(string $tenantId, string $userId): void
    {
        $this->rls->forTenant($tenantId, static function () use ($tenantId, $userId): void {
            DB::table('notifications')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->where('is_read', false)
                ->update(['is_read' => true]);
        });
    }

    public function getDashboardAnalytics(string $tenantId): array
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId): array {
            $totalProducts = (int) DB::table('products')->where('tenant_id', $tenantId)->count();
            $lowStockProducts = DB::table('products')
                ->where('tenant_id', $tenantId)
                ->where('quantity', '<=', 5)
                ->orderBy('quantity')
                ->limit(10)
                ->get();
            $totalOrders = (int) DB::table('orders')->where('tenant_id', $tenantId)->count();
            $totalRevenue = (float) DB::table('orders')
                ->where('tenant_id', $tenantId)
                ->whereNotIn('status', ['cancelled', 'refunded'])
                ->sum('total_order_price');
            $pendingApprovals = (int) DB::table('orders')
                ->where('tenant_id', $tenantId)
                ->where('approval_status', 'pending_approval')
                ->count();
            $totalMembers = (int) DB::table('tenant_memberships')->where('tenant_id', $tenantId)->count();
            $totalOrgs = (int) DB::table('organizations')->where('tenant_id', $tenantId)->count();

            $ordersByStatus = DB::table('orders')
                ->where('tenant_id', $tenantId)
                ->selectRaw('status, COUNT(*) as count')
                ->groupBy('status')
                ->get();

            $topProducts = DB::table('products')
                ->where('tenant_id', $tenantId)
                ->orderByDesc('sold')
                ->limit(5)
                ->get();

            $recentOrders = DB::table('orders')
                ->where('tenant_id', $tenantId)
                ->orderByDesc('created_at')
                ->limit(8)
                ->get();

            return [
                'kpis' => [
                    'totalRevenue' => round($totalRevenue, 2),
                    'totalOrders' => $totalOrders,
                    'totalProducts' => $totalProducts,
                    'totalCustomers' => $totalMembers,
                    'totalOrganizations' => $totalOrgs,
                    'pendingB2bApprovals' => $pendingApprovals,
                    'lowStockCount' => $lowStockProducts->count(),
                ],
                'ordersByStatus' => array_map(static fn (\stdClass $r): array => [
                    'status' => (string) $r->status,
                    'count' => (int) $r->count,
                ], $ordersByStatus->all()),
                'topProducts' => array_map(static fn (\stdClass $p): array => [
                    'id' => (string) $p->id,
                    'title' => (string) $p->title,
                    'sold' => (int) $p->sold,
                    'price' => (float) $p->price,
                    'quantity' => (int) $p->quantity,
                ], $topProducts->all()),
                'lowStockProducts' => array_map(static fn (\stdClass $p): array => [
                    'id' => (string) $p->id,
                    'title' => (string) $p->title,
                    'quantity' => (int) $p->quantity,
                ], $lowStockProducts->all()),
                'recentOrders' => array_map(static fn (\stdClass $o): array => [
                    'id' => (string) $o->id,
                    'orderNumber' => (string) $o->order_number,
                    'customerName' => $o->customer_name,
                    'totalOrderPrice' => (float) $o->total_order_price,
                    'status' => (string) $o->status,
                    'approvalStatus' => (string) $o->approval_status,
                    'isPaid' => (bool) $o->is_paid,
                    'createdAt' => $o->created_at,
                ], $recentOrders->all()),
            ];
        });
    }
}
