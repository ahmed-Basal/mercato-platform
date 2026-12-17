<?php

declare(strict_types=1);

namespace App\Modules\Governance\Application;

use App\Modules\Governance\Contracts\GovernanceModuleApi;
use App\Modules\Governance\Domain\AuditRedactor;

final class GovernanceService implements GovernanceModuleApi
{
    public function __construct(
        private readonly GovernanceRepositoryPort $repo,
    ) {}

    public function recordAudit(
        string $tenantId,
        ?string $actorId,
        ?string $actorEmail,
        string $action,
        string $entityType,
        ?string $entityId = null,
        array $metadata = [],
    ): void {
        $redacted = AuditRedactor::redact($metadata);
        $this->repo->insertAuditLog($tenantId, $actorId, $actorEmail, $action, $entityType, $entityId, $redacted);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listAuditLogs(string $tenantId, ?string $action = null, int $limit = 100): array
    {
        return $this->repo->listAuditLogs($tenantId, $action, min(200, max(1, $limit)));
    }

    /**
     * @return array<string, mixed>
     */
    public function getAuditSummary(string $tenantId): array
    {
        return $this->repo->getAuditSummary($tenantId);
    }

    public function notifyUser(
        string $tenantId,
        string $userId,
        string $type,
        string $title,
        string $message,
        ?string $link = null,
    ): void {
        $this->repo->insertNotification($tenantId, $userId, $type, $title, $message, $link);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listNotifications(string $tenantId, string $userId): array
    {
        return $this->repo->listNotifications($tenantId, $userId);
    }

    public function markNotificationRead(string $tenantId, string $userId, string $id): void
    {
        $this->repo->markNotificationRead($tenantId, $userId, $id);
    }

    public function markAllNotificationsRead(string $tenantId, string $userId): void
    {
        $this->repo->markAllNotificationsRead($tenantId, $userId);
    }

    /**
     * @return array<string, mixed>
     */
    public function getDashboardAnalytics(string $tenantId): array
    {
        return $this->repo->getDashboardAnalytics($tenantId);
    }
}
