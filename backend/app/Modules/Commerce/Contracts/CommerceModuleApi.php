<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Contracts;

interface CommerceModuleApi
{
    public function restoreOrderInventory(string $tenantId, string $orderId): void;
}
