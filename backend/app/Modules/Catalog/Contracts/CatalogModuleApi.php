<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Contracts;

interface CatalogModuleApi
{
    /**
     * @return array<string, mixed>|null
     */
    public function findProduct(string $tenantId, string $productId): ?array;

    public function recalculateProductRating(string $tenantId, string $productId): void;
}
