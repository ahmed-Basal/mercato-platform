<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application;

use App\Modules\Catalog\Contracts\CatalogModuleApi;
use App\Modules\Catalog\Domain\PricingPolicy;
use App\Modules\Governance\Contracts\GovernanceModuleApi;
use App\Modules\Tenancy\Contracts\TenancyModuleApi;
use App\Shared\Kernel\DomainException;
use App\Shared\Kernel\Slug;

final class CatalogService implements CatalogModuleApi
{
    public function __construct(
        private readonly CatalogRepositoryPort $repo,
        private readonly TenancyModuleApi $tenancyApi,
        private readonly GovernanceModuleApi $governanceApi,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array{data: list<array<string, mixed>>, pagination: array<string, int>}
     */
    public function listProducts(string $tenantId, array $filters = []): array
    {
        return $this->repo->listProducts($tenantId, $filters);
    }

    public function findProduct(string $tenantId, string $productId): ?array
    {
        return $this->repo->findProduct($tenantId, $productId);
    }

    /**
     * @return array<string, mixed>
     */
    public function getProductOrFail(string $tenantId, string $productId): array
    {
        $product = $this->repo->findProduct($tenantId, $productId);
        if ($product === null) {
            throw DomainException::notFound('Product not found in this storefront.', 'PRODUCT_NOT_FOUND');
        }

        return $product;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function createProduct(string $tenantId, string $actorId, string $actorEmail, array $input): array
    {
        $this->tenancyApi->assertQuota($tenantId, 'products');

        $title = trim((string) ($input['title'] ?? ''));
        if ($title === '' || strlen($title) < 2) {
            throw DomainException::badRequest('Product title is required.', 'INVALID_PRODUCT');
        }

        $price = (float) ($input['price'] ?? 0);
        $discount = isset($input['priceAfterDiscount']) && $input['priceAfterDiscount'] !== ''
            ? (float) $input['priceAfterDiscount']
            : null;
        PricingPolicy::assertValidPrices($price, $discount);

        $slug = (new Slug((string) ($input['slug'] ?? $title)))->value;

        $product = $this->repo->createProduct($tenantId, [
            'title' => $title,
            'slug' => $slug,
            'description' => trim((string) ($input['description'] ?? 'Editorial catalog item.')),
            'quantity' => max(0, (int) ($input['quantity'] ?? 10)),
            'price' => $price,
            'priceAfterDiscount' => $discount,
            'colors' => is_array($input['colors'] ?? null) ? array_values($input['colors']) : [],
            'imageCover' => (string) ($input['imageCover'] ?? 'products/mc-macbook-air-m2.jpg'),
            'images' => is_array($input['images'] ?? null) ? array_values($input['images']) : [],
            'categoryId' => ! empty($input['categoryId']) ? (string) $input['categoryId'] : (! empty($input['category']) ? (string) $input['category'] : null),
            'subCategoryId' => ! empty($input['subCategoryId']) ? (string) $input['subCategoryId'] : null,
            'brandId' => ! empty($input['brandId']) ? (string) $input['brandId'] : (! empty($input['brand']) ? (string) $input['brand'] : null),
            'variants' => is_array($input['variants'] ?? null) ? $input['variants'] : [],
        ]);

        $this->governanceApi->recordAudit(
            tenantId: $tenantId,
            actorId: $actorId,
            actorEmail: $actorEmail,
            action: 'product.created',
            entityType: 'product',
            entityId: (string) $product['id'],
            metadata: ['title' => $title, 'price' => $price],
        );

        return $product;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function updateProduct(string $tenantId, string $actorId, string $actorEmail, string $productId, array $input): array
    {
        $existing = $this->getProductOrFail($tenantId, $productId);
        $price = isset($input['price']) ? (float) $input['price'] : (float) $existing['price'];
        $discount = array_key_exists('priceAfterDiscount', $input)
            ? ($input['priceAfterDiscount'] !== null && $input['priceAfterDiscount'] !== '' ? (float) $input['priceAfterDiscount'] : null)
            : ($existing['priceAfterDiscount'] !== null ? (float) $existing['priceAfterDiscount'] : null);
        PricingPolicy::assertValidPrices($price, $discount);

        $updated = $this->repo->updateProduct($tenantId, $productId, $input);

        $this->governanceApi->recordAudit(
            tenantId: $tenantId,
            actorId: $actorId,
            actorEmail: $actorEmail,
            action: 'product.updated',
            entityType: 'product',
            entityId: $productId,
            metadata: ['title' => $updated['title']],
        );

        return $updated;
    }

    public function deleteProduct(string $tenantId, string $actorId, string $actorEmail, string $productId): void
    {
        $this->getProductOrFail($tenantId, $productId);
        $this->repo->deleteProduct($tenantId, $productId);

        $this->governanceApi->recordAudit(
            tenantId: $tenantId,
            actorId: $actorId,
            actorEmail: $actorEmail,
            action: 'product.deleted',
            entityType: 'product',
            entityId: $productId,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listCategories(string $tenantId): array
    {
        return $this->repo->listCategories($tenantId);
    }

    /**
     * @return array<string, mixed>
     */
    public function getCategoryOrFail(string $tenantId, string $id): array
    {
        $cat = $this->repo->findCategory($tenantId, $id);
        if ($cat === null) {
            throw DomainException::notFound('Category not found.', 'CATEGORY_NOT_FOUND');
        }

        return $cat;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function createCategory(string $tenantId, string $actorId, string $actorEmail, array $input): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '') {
            throw DomainException::badRequest('Category name is required.');
        }

        $created = $this->repo->createCategory($tenantId, [
            'name' => $name,
            'slug' => (new Slug((string) ($input['slug'] ?? $name)))->value,
            'image' => $input['image'] ?? null,
        ]);

        $this->governanceApi->recordAudit($tenantId, $actorId, $actorEmail, 'category.created', 'category', (string) $created['id'], ['name' => $name]);

        return $created;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function updateCategory(string $tenantId, string $id, array $input): array
    {
        return $this->repo->updateCategory($tenantId, $id, $input);
    }

    public function deleteCategory(string $tenantId, string $id): void
    {
        $this->repo->deleteCategory($tenantId, $id);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listSubCategories(string $tenantId, ?string $categoryId = null): array
    {
        return $this->repo->listSubCategories($tenantId, $categoryId);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function createSubCategory(string $tenantId, array $input): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        $categoryId = (string) ($input['categoryId'] ?? $input['category'] ?? '');
        if ($name === '' || $categoryId === '') {
            throw DomainException::badRequest('Subcategory name and categoryId are required.');
        }

        return $this->repo->createSubCategory($tenantId, [
            'name' => $name,
            'slug' => (new Slug((string) ($input['slug'] ?? $name)))->value,
            'description' => $input['description'] ?? null,
            'image' => $input['image'] ?? null,
            'categoryId' => $categoryId,
        ]);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function updateSubCategory(string $tenantId, string $id, array $input): array
    {
        return $this->repo->updateSubCategory($tenantId, $id, $input);
    }

    public function deleteSubCategory(string $tenantId, string $id): void
    {
        $this->repo->deleteSubCategory($tenantId, $id);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listBrands(string $tenantId): array
    {
        return $this->repo->listBrands($tenantId);
    }

    /**
     * @return array<string, mixed>
     */
    public function getBrandOrFail(string $tenantId, string $id): array
    {
        $brand = $this->repo->findBrand($tenantId, $id);
        if ($brand === null) {
            throw DomainException::notFound('Brand not found.', 'BRAND_NOT_FOUND');
        }

        return $brand;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function createBrand(string $tenantId, string $actorId, string $actorEmail, array $input): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '') {
            throw DomainException::badRequest('Brand name is required.');
        }

        $created = $this->repo->createBrand($tenantId, [
            'name' => $name,
            'slug' => (new Slug((string) ($input['slug'] ?? $name)))->value,
            'image' => $input['image'] ?? null,
        ]);

        $this->governanceApi->recordAudit($tenantId, $actorId, $actorEmail, 'brand.created', 'brand', (string) $created['id'], ['name' => $name]);

        return $created;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function updateBrand(string $tenantId, string $id, array $input): array
    {
        return $this->repo->updateBrand($tenantId, $id, $input);
    }

    public function deleteBrand(string $tenantId, string $id): void
    {
        $this->repo->deleteBrand($tenantId, $id);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listReviews(string $tenantId, ?string $productId = null): array
    {
        return $this->repo->listReviews($tenantId, $productId);
    }

    /**
     * @return array<string, mixed>
     */
    public function createReview(string $tenantId, string $userId, string $productId, float $ratings, ?string $title): array
    {
        PricingPolicy::assertValidRating($ratings);
        $this->getProductOrFail($tenantId, $productId);

        $review = $this->repo->createReview($tenantId, $userId, $productId, $ratings, $title);
        $this->repo->recalculateProductRating($tenantId, $productId);

        return $review;
    }

    public function deleteReview(string $tenantId, string $reviewId, string $actorId, bool $isStoreAdmin): void
    {
        $productId = $this->repo->deleteReview($tenantId, $reviewId, $isStoreAdmin ? null : $actorId);
        if ($productId === null) {
            throw DomainException::notFound('Review not found or not owned by you.', 'REVIEW_NOT_FOUND');
        }
        $this->repo->recalculateProductRating($tenantId, $productId);
    }

    public function recalculateProductRating(string $tenantId, string $productId): void
    {
        $this->repo->recalculateProductRating($tenantId, $productId);
    }
}
