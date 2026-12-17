<?php

declare(strict_types=1);

namespace App\Modules\Governance\Interface\Http;

use App\Modules\Governance\Application\GovernanceService;
use App\Shared\Kernel\DomainException;
use App\Shared\Kernel\TenantContext;
use App\Shared\Platform\Http\RequestAuth;
use App\Shared\Platform\Mail\BrevoMailGateway;
use App\Shared\Platform\Observability\MetricsRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class GovernanceController
{
    public function __construct(
        private readonly GovernanceService $service,
        private readonly TenantContext $tenantContext,
        private readonly MetricsRegistry $metrics,
        private readonly BrevoMailGateway $mailer,
    ) {}

    public function auditLogs(Request $request): JsonResponse
    {
        $action = $request->query('action');
        $limit = (int) $request->query('limit', 100);
        $logs = $this->service->listAuditLogs(
            $this->tenantContext->requireTenantId(),
            is_string($action) ? $action : null,
            $limit,
        );

        return response()->json(['status' => 'success', 'results' => count($logs), 'data' => $logs]);
    }

    public function auditSummary(): JsonResponse
    {
        $summary = $this->service->getAuditSummary($this->tenantContext->requireTenantId());

        return response()->json(['status' => 'success', 'data' => $summary]);
    }

    public function listNotifications(Request $request): JsonResponse
    {
        $items = $this->service->listNotifications(
            $this->tenantContext->requireTenantId(),
            RequestAuth::userId($request),
        );
        $unread = count(array_filter($items, static fn (array $n): bool => ! (bool) $n['isRead']));

        return response()->json([
            'status' => 'success',
            'unreadCount' => $unread,
            'results' => count($items),
            'data' => $items,
        ]);
    }

    public function markNotificationRead(Request $request, string $id): JsonResponse
    {
        $this->service->markNotificationRead(
            $this->tenantContext->requireTenantId(),
            RequestAuth::userId($request),
            $id,
        );

        return response()->json(['status' => 'success', 'message' => 'Notification marked as read.']);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $this->service->markAllNotificationsRead(
            $this->tenantContext->requireTenantId(),
            RequestAuth::userId($request),
        );

        return response()->json(['status' => 'success', 'message' => 'All notifications marked as read.']);
    }

    /**
     * Lightweight Server-Sent Events (SSE) snapshot + heartbeat stream for real-time notifications.
     */
    public function streamNotifications(Request $request): StreamedResponse
    {
        $tenantId = $this->tenantContext->requireTenantId();
        $userId = RequestAuth::userId($request);
        $items = $this->service->listNotifications($tenantId, $userId);

        return response()->stream(static function () use ($items): void {
            echo "event: connected\n";
            echo 'data: ' . json_encode(['status' => 'connected', 'notifications' => $items]) . "\n\n";
            if (ob_get_level() > 0) {
                @ob_flush();
            }
            @flush();
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    public function dashboardAnalytics(): JsonResponse
    {
        $analytics = $this->service->getDashboardAnalytics($this->tenantContext->requireTenantId());

        return response()->json(['status' => 'success', 'data' => $analytics]);
    }

    public function health(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'service' => 'mercato-api',
            'architecture' => 'laravel-12-modular-monolith-saas',
            'emailProvider' => $this->mailer->providerMode(),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function ready(): JsonResponse
    {
        try {
            DB::select('SELECT 1');
            $redisStatus = 'disabled';
            if ((string) config('queue.default') === 'redis' || (string) config('cache.default') === 'redis') {
                try {
                    Redis::connection()->ping();
                    $redisStatus = 'up';
                } catch (Throwable) {
                    $redisStatus = 'down';
                }
            }

            $degraded = $redisStatus === 'down';

            return response()->json([
                'status' => $degraded ? 'degraded' : 'ready',
                'checks' => [
                    'database' => 'up',
                    'driver' => DB::getDriverName(),
                    'redis' => $redisStatus,
                ],
            ], $degraded ? 503 : 200);
        } catch (Throwable) {
            return response()->json([
                'status' => 'not_ready',
                'checks' => ['database' => 'down'],
            ], 503);
        }
    }

    public function metrics(Request $request): Response
    {
        $expectedToken = config('mercato.metrics.token');
        if (is_string($expectedToken) && $expectedToken !== '' && $request->header('x-metrics-token') !== $expectedToken) {
            throw DomainException::unauthorized('Unauthorized metrics access.', 'METRICS_UNAUTHORIZED');
        }

        return response($this->metrics->exportPrometheus(), 200, [
            'Content-Type' => 'text/plain; version=0.0.4; charset=utf-8',
        ]);
    }
}
