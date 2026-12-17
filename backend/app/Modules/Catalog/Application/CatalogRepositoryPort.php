<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application;

interface CatalogRepositoryPort
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array{data: list<array<string, mixed>>, pagination: array<string, int>}
     */
    public function listProducts(string $tenantId, array $filters): array;

    /**
     * @return array<string, mixed>|null
     */
    public function findProduct(string $tenantId, string $productId): ?array;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createProduct(string $tenantId, array $data): array;

    /**
     * @param  array<string, mixed>  $updates
     * @return array<string, mixed>
     */
    public function updateProduct(string $tenantId, string $productId, array $updates): array;

    public function deleteProduct(string $tenantId, string $productId): void;

    /**
     * @return list<array<string, mixed>>
     */
    public function listCategories(string $tenantId): array;

    /**
     * @return array<string, mixed>|null
     */
    public function findCategory(string $tenantId, string $id): ?array;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createCategory(string $tenantId, array $data): array;

    /**
     * @param  array<string, mixed>  $updates
     * @return array<string, mixed>
     */
    public function updateCategory(string $tenantId, string $id, array $updates): array;

    public function deleteCategory(string $tenantId, string $id): void;

    /**
     * @return list<array<string, mixed>>
     */
    public function listSubCategories(string $tenantId, ?string $categoryId = null): array;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createSubCategory(string $tenantId, array $data): array;

    /**
     * @param  array<string, mixed>  $updates
     * @return array<string, mixed>
     */
    public function updateSubCategory(string $tenantId, string $id, array $updates): array;

    public function deleteSubCategory(string $tenantId, string $id): void;

    /**
     * @return list<array<string, mixed>>
     */
    public function listBrands(string $tenantId): array;

    /**
     * @return array<string, mixed>|null
     */
    public function findBrand(string $tenantId, string $id): ?array;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createBrand(string $tenantId, array $data): array;

    /**
     * @param  array<string, mixed>  $updates
     * @return array<string, mixed>
     */
    public function updateBrand(string $tenantId, string $id, array $updates): array;

    public function deleteBrand(string $tenantId, string $id): void;

    /**
     * @return list<array<string, mixed>>
     */
    public function listReviews(string $tenantId, ?string $productId = null): array;

    /**
     * @return array<string, mixed>
     */
    public function createReview(string $tenantId, string $userId, string $productId, float $ratings, ?string $title): array;

    public function deleteReview(string $tenantId, string $reviewId, ?string $restrictToUserId = null): ?string;

    public function recalculateProductRating(string $tenantId, string $productId): void;
}
