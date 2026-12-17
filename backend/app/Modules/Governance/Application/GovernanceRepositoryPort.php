<?php

declare(strict_types=1);

namespace App\Modules\Governance\Application;

interface GovernanceRepositoryPort
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function insertAuditLog(
        string $tenantId,
        ?string $actorId,
        ?string $actorEmail,
        string $action,
        string $entityType,
        ?string $entityId,
        array $metadata,
    ): void;

    /**
     * @return list<array<string, mixed>>
     */
    public function listAuditLogs(string $tenantId, ?string $action = null, int $limit = 100): array;

    /**
     * @return array<string, mixed>
     */
    public function getAuditSummary(string $tenantId): array;

    public function insertNotification(
        string $tenantId,
        string $userId,
        string $type,
        string $title,
        string $message,
        ?string $link,
    ): void;

    /**
     * @return list<array<string, mixed>>
     */
    public function listNotifications(string $tenantId, string $userId, int $limit = 30): array;

    public function markNotificationRead(string $tenantId, string $userId, string $notificationId): void;

    public function markAllNotificationsRead(string $tenantId, string $userId): void;

    /**
     * @return array<string, mixed>
     */
    public function getDashboardAnalytics(string $tenantId): array;
}
