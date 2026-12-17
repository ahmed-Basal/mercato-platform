<?php

declare(strict_types=1);

namespace App\Modules\Governance\Contracts;

interface GovernanceModuleApi
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function recordAudit(
        string $tenantId,
        ?string $actorId,
        ?string $actorEmail,
        string $action,
        string $entityType,
        ?string $entityId = null,
        array $metadata = [],
    ): void;

    public function notifyUser(
        string $tenantId,
        string $userId,
        string $type,
        string $title,
        string $message,
        ?string $link = null,
    ): void;
}
