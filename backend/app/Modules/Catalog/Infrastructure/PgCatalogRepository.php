<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Infrastructure;

use App\Modules\Catalog\Application\CatalogRepositoryPort;
use App\Shared\Kernel\DomainException;
use App\Shared\Platform\Database\TenantRlsSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PgCatalogRepository implements CatalogRepositoryPort
{
    public function __construct(
        private readonly TenantRlsSession $rls,
    ) {}

    public function listProducts(string $tenantId, array $filters): array
    {
        return $this->rls->forTenant($tenantId, function () use ($tenantId, $filters): array {
            $page = max(1, (int) ($filters['page'] ?? 1));
            $limit = min(50, max(1, (int) ($filters['limit'] ?? 12)));

            $query = DB::table('products')->where('tenant_id', $tenantId);

            if (! empty($filters['keyword'])) {
                $term = '%' . strtolower(trim((string) $filters['keyword'])) . '%';
                $query->where(static function ($q) use ($term): void {
                    $q->whereRaw('LOWER(title) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(description) LIKE ?', [$term]);
                });
            }
            if (! empty($filters['category'])) {
                $query->where('category_id', (string) $filters['category']);
            }
            if (! empty($filters['subCategory'])) {
                $query->where('sub_category_id', (string) $filters['subCategory']);
            }
            if (! empty($filters['brand'])) {
                $query->where('brand_id', (string) $filters['brand']);
            }
            if (isset($filters['minPrice']) && is_numeric($filters['minPrice'])) {
                $query->where('price', '>=', (float) $filters['minPrice']);
            }
            if (isset($filters['maxPrice']) && is_numeric($filters['maxPrice'])) {
                $query->where('price', '<=', (float) $filters['maxPrice']);
            }

            $total = (int) (clone $query)->count();

            $sort = (string) ($filters['sort'] ?? '-createdAt');
            match ($sort) {
                'price' => $query->orderBy('price', 'asc'),
                '-price' => $query->orderBy('price', 'desc'),
                '-sold' => $query->orderBy('sold', 'desc'),
                '-ratingsAverage' => $query->orderByDesc('ratings_average'),
                'title' => $query->orderBy('title', 'asc'),
                default => $query->orderByDesc('created_at'),
            };

            $rows = $query->offset(($page - 1) * $limit)->limit($limit)->get();
            $data = array_values(array_map(fn (\stdClass $r): array => $this->hydrateProduct($tenantId, $r), $rows->all()));

            return [
                'data' => $data,
                'pagination' => [
                    'currentPage' => $page,
                    'limit' => $limit,
                    'total' => $total,
                    'numberOfPages' => max(1, (int) ceil($total / $limit)),
                ],
            ];
        });
    }

    public function findProduct(string $tenantId, string $productId): ?array
    {
        return $this->rls->forTenant($tenantId, function () use ($tenantId, $productId): ?array {
            $row = DB::table('products')
                ->where('tenant_id', $tenantId)
                ->where(static function ($q) use ($productId): void {
                    $q->where('id', $productId)->orWhere('slug', $productId);
                })
                ->first();

            return $row !== null ? $this->hydrateProduct($tenantId, $row, true) : null;
        });
    }

    public function createProduct(string $tenantId, array $data): array
    {
        return $this->rls->forTenant($tenantId, function () use ($tenantId, $data): array {
            $now = Carbon::now();
            $id = (string) Str::ulid();

            DB::table('products')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'title' => (string) $data['title'],
                'slug' => (string) $data['slug'],
                'description' => (string) $data['description'],
                'quantity' => (int) $data['quantity'],
                'sold' => 0,
                'price' => (float) $data['price'],
                'price_after_discount' => $data['priceAfterDiscount'],
                'colors' => json_encode($data['colors'] ?? []),
                'image_cover' => (string) $data['imageCover'],
                'images' => json_encode($data['images'] !== [] ? $data['images'] : [$data['imageCover']]),
                'category_id' => $data['categoryId'],
                'sub_category_id' => $data['subCategoryId'],
                'brand_id' => $data['brandId'],
                'ratings_average' => 0,
                'ratings_quantity' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if (is_array($data['variants'] ?? null)) {
                foreach ($data['variants'] as $v) {
                    if (! is_array($v) || empty($v['sku'])) {
                        continue;
                    }
                    DB::table('product_variants')->insert([
                        'id' => (string) Str::ulid(),
                        'tenant_id' => $tenantId,
                        'product_id' => $id,
                        'sku' => (string) $v['sku'],
                        'color' => $v['color'] ?? null,
                        'size' => $v['size'] ?? null,
                        'storage' => $v['storage'] ?? null,
                        'price' => isset($v['price']) ? (float) $v['price'] : null,
                        'quantity' => (int) ($v['quantity'] ?? 0),
                        'image' => $v['image'] ?? null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }

            $row = DB::table('products')->where('tenant_id', $tenantId)->where('id', $id)->first();
            if ($row === null) {
                throw DomainException::badRequest('Could not load created product.');
            }

            return $this->hydrateProduct($tenantId, $row, true);
        });
    }

    public function updateProduct(string $tenantId, string $productId, array $updates): array
    {
        return $this->rls->forTenant($tenantId, function () use ($tenantId, $productId, $updates): array {
            $payload = ['updated_at' => Carbon::now()];
            $map = [
                'title' => 'title',
                'slug' => 'slug',
                'description' => 'description',
                'quantity' => 'quantity',
                'price' => 'price',
                'priceAfterDiscount' => 'price_after_discount',
                'imageCover' => 'image_cover',
                'categoryId' => 'category_id',
                'subCategoryId' => 'sub_category_id',
                'brandId' => 'brand_id',
            ];
            foreach ($map as $camel => $col) {
                if (array_key_exists($camel, $updates)) {
                    $payload[$col] = $updates[$camel];
                }
            }
            if (array_key_exists('colors', $updates) && is_array($updates['colors'])) {
                $payload['colors'] = json_encode(array_values($updates['colors']));
            }
            if (array_key_exists('images', $updates) && is_array($updates['images'])) {
                $payload['images'] = json_encode(array_values($updates['images']));
            }

            DB::table('products')->where('tenant_id', $tenantId)->where('id', $productId)->update($payload);
            $row = DB::table('products')->where('tenant_id', $tenantId)->where('id', $productId)->first();
            if ($row === null) {
                throw DomainException::notFound('Product not found.');
            }

            return $this->hydrateProduct($tenantId, $row, true);
        });
    }

    public function deleteProduct(string $tenantId, string $productId): void
    {
        $this->rls->forTenant($tenantId, static function () use ($tenantId, $productId): void {
            DB::table('products')->where('tenant_id', $tenantId)->where('id', $productId)->delete();
        });
    }

    public function listCategories(string $tenantId): array
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId): array {
            $rows = DB::table('categories')->where('tenant_id', $tenantId)->orderBy('name')->get();

            return array_values(array_map(static function (\stdClass $r) use ($tenantId): array {
                $count = (int) DB::table('products')->where('tenant_id', $tenantId)->where('category_id', $r->id)->count();

                return [
                    'id' => (string) $r->id,
                    'name' => (string) $r->name,
                    'slug' => $r->slug,
                    'image' => $r->image,
                    'productsCount' => $count,
                    'createdAt' => $r->created_at,
                ];
            }, $rows->all()));
        });
    }

    public function findCategory(string $tenantId, string $id): ?array
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId, $id): ?array {
            $r = DB::table('categories')
                ->where('tenant_id', $tenantId)
                ->where(static fn ($q) => $q->where('id', $id)->orWhere('slug', $id))
                ->first();
            if ($r === null) {
                return null;
            }
            $subs = DB::table('subcategories')->where('tenant_id', $tenantId)->where('category_id', $r->id)->get();

            return [
                'id' => (string) $r->id,
                'name' => (string) $r->name,
                'slug' => $r->slug,
                'image' => $r->image,
                'subcategories' => array_map(static fn (\stdClass $s): array => [
                    'id' => (string) $s->id,
                    'name' => (string) $s->name,
                    'slug' => $s->slug,
                    'description' => $s->description,
                    'image' => $s->image,
                    'categoryId' => (string) $s->category_id,
                ], $subs->all()),
            ];
        });
    }

    public function createCategory(string $tenantId, array $data): array
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId, $data): array {
            $now = Carbon::now();
            $id = (string) Str::ulid();
            DB::table('categories')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'name' => (string) $data['name'],
                'slug' => (string) $data['slug'],
                'image' => $data['image'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return ['id' => $id, 'name' => (string) $data['name'], 'slug' => (string) $data['slug'], 'image' => $data['image'] ?? null];
        });
    }

    public function updateCategory(string $tenantId, string $id, array $updates): array
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId, $id, $updates): array {
            $payload = ['updated_at' => Carbon::now()];
            foreach (['name', 'slug', 'image'] as $field) {
                if (array_key_exists($field, $updates)) {
                    $payload[$field] = $updates[$field];
                }
            }
            DB::table('categories')->where('tenant_id', $tenantId)->where('id', $id)->update($payload);
            $r = DB::table('categories')->where('tenant_id', $tenantId)->where('id', $id)->first();
            if ($r === null) {
                throw DomainException::notFound('Category not found.');
            }

            return ['id' => (string) $r->id, 'name' => (string) $r->name, 'slug' => $r->slug, 'image' => $r->image];
        });
    }

    public function deleteCategory(string $tenantId, string $id): void
    {
        $this->rls->forTenant($tenantId, static function () use ($tenantId, $id): void {
            DB::table('categories')->where('tenant_id', $tenantId)->where('id', $id)->delete();
        });
    }

    public function listSubCategories(string $tenantId, ?string $categoryId = null): array
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId, $categoryId): array {
            $query = DB::table('subcategories as s')
                ->leftJoin('categories as c', 'c.id', '=', 's.category_id')
                ->where('s.tenant_id', $tenantId)
                ->select(['s.*', 'c.name as category_name'])
                ->orderBy('s.name');

            if ($categoryId !== null && $categoryId !== '') {
                $query->where('s.category_id', $categoryId);
            }

            return array_values(array_map(static fn (\stdClass $s): array => [
                'id' => (string) $s->id,
                'name' => (string) $s->name,
                'slug' => $s->slug,
                'description' => $s->description,
                'image' => $s->image,
                'categoryId' => (string) $s->category_id,
                'categoryName' => $s->category_name,
            ], $query->get()->all()));
        });
    }

    public function createSubCategory(string $tenantId, array $data): array
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId, $data): array {
            $now = Carbon::now();
            $id = (string) Str::ulid();
            DB::table('subcategories')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'name' => (string) $data['name'],
                'slug' => (string) $data['slug'],
                'description' => $data['description'] ?? null,
                'image' => $data['image'] ?? null,
                'category_id' => (string) $data['categoryId'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return [
                'id' => $id,
                'name' => (string) $data['name'],
                'slug' => (string) $data['slug'],
                'description' => $data['description'] ?? null,
                'image' => $data['image'] ?? null,
                'categoryId' => (string) $data['categoryId'],
            ];
        });
    }

    public function updateSubCategory(string $tenantId, string $id, array $updates): array
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId, $id, $updates): array {
            $payload = ['updated_at' => Carbon::now()];
            $map = ['name' => 'name', 'slug' => 'slug', 'description' => 'description', 'image' => 'image', 'categoryId' => 'category_id'];
            foreach ($map as $k => $col) {
                if (array_key_exists($k, $updates)) {
                    $payload[$col] = $updates[$k];
                }
            }
            DB::table('subcategories')->where('tenant_id', $tenantId)->where('id', $id)->update($payload);
            $s = DB::table('subcategories')->where('tenant_id', $tenantId)->where('id', $id)->first();
            if ($s === null) {
                throw DomainException::notFound('Subcategory not found.');
            }

            return [
                'id' => (string) $s->id,
                'name' => (string) $s->name,
                'slug' => $s->slug,
                'description' => $s->description,
                'image' => $s->image,
                'categoryId' => (string) $s->category_id,
            ];
        });
    }

    public function deleteSubCategory(string $tenantId, string $id): void
    {
        $this->rls->forTenant($tenantId, static function () use ($tenantId, $id): void {
            DB::table('subcategories')->where('tenant_id', $tenantId)->where('id', $id)->delete();
        });
    }

    public function listBrands(string $tenantId): array
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId): array {
            $rows = DB::table('brands')->where('tenant_id', $tenantId)->orderBy('name')->get();

            return array_values(array_map(static function (\stdClass $b) use ($tenantId): array {
                $count = (int) DB::table('products')->where('tenant_id', $tenantId)->where('brand_id', $b->id)->count();

                return [
                    'id' => (string) $b->id,
                    'name' => (string) $b->name,
                    'slug' => $b->slug,
                    'image' => $b->image,
                    'productsCount' => $count,
                ];
            }, $rows->all()));
        });
    }

    public function findBrand(string $tenantId, string $id): ?array
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId, $id): ?array {
            $b = DB::table('brands')
                ->where('tenant_id', $tenantId)
                ->where(static fn ($q) => $q->where('id', $id)->orWhere('slug', $id))
                ->first();
            if ($b === null) {
                return null;
            }

            return ['id' => (string) $b->id, 'name' => (string) $b->name, 'slug' => $b->slug, 'image' => $b->image];
        });
    }

    public function createBrand(string $tenantId, array $data): array
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId, $data): array {
            $now = Carbon::now();
            $id = (string) Str::ulid();
            DB::table('brands')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'name' => (string) $data['name'],
                'slug' => (string) $data['slug'],
                'image' => $data['image'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return ['id' => $id, 'name' => (string) $data['name'], 'slug' => (string) $data['slug'], 'image' => $data['image'] ?? null];
        });
    }

    public function updateBrand(string $tenantId, string $id, array $updates): array
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId, $id, $updates): array {
            $payload = ['updated_at' => Carbon::now()];
            foreach (['name', 'slug', 'image'] as $field) {
                if (array_key_exists($field, $updates)) {
                    $payload[$field] = $updates[$field];
                }
            }
            DB::table('brands')->where('tenant_id', $tenantId)->where('id', $id)->update($payload);
            $b = DB::table('brands')->where('tenant_id', $tenantId)->where('id', $id)->first();
            if ($b === null) {
                throw DomainException::notFound('Brand not found.');
            }

            return ['id' => (string) $b->id, 'name' => (string) $b->name, 'slug' => $b->slug, 'image' => $b->image];
        });
    }

    public function deleteBrand(string $tenantId, string $id): void
    {
        $this->rls->forTenant($tenantId, static function () use ($tenantId, $id): void {
            DB::table('brands')->where('tenant_id', $tenantId)->where('id', $id)->delete();
        });
    }

    public function listReviews(string $tenantId, ?string $productId = null): array
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId, $productId): array {
            $q = DB::table('reviews as r')
                ->join('users as u', 'u.id', '=', 'r.user_id')
                ->join('products as p', 'p.id', '=', 'r.product_id')
                ->where('r.tenant_id', $tenantId)
                ->select(['r.*', 'u.name as user_name', 'u.email as user_email', 'p.title as product_title'])
                ->orderByDesc('r.created_at');

            if ($productId !== null && $productId !== '') {
                $q->where('r.product_id', $productId);
            }

            return array_values(array_map(static fn (\stdClass $r): array => [
                'id' => (string) $r->id,
                'title' => $r->title,
                'ratings' => (float) $r->ratings,
                'isVerifiedPurchase' => (bool) $r->is_verified_purchase,
                'productId' => (string) $r->product_id,
                'productTitle' => (string) $r->product_title,
                'user' => ['id' => (string) $r->user_id, 'name' => (string) $r->user_name, 'email' => (string) $r->user_email],
                'createdAt' => $r->created_at,
            ], $q->get()->all()));
        });
    }

    public function createReview(string $tenantId, string $userId, string $productId, float $ratings, ?string $title): array
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId, $userId, $productId, $ratings, $title): array {
            $exists = DB::table('reviews')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->where('product_id', $productId)
                ->exists();
            if ($exists) {
                throw DomainException::conflict('You have already reviewed this product.', 'REVIEW_EXISTS');
            }

            $verified = DB::table('order_items as oi')
                ->join('orders as o', 'o.id', '=', 'oi.order_id')
                ->where('o.tenant_id', $tenantId)
                ->where('o.user_id', $userId)
                ->where('oi.product_id', $productId)
                ->whereNotIn('o.status', ['cancelled', 'refunded'])
                ->exists();

            $now = Carbon::now();
            $id = (string) Str::ulid();
            DB::table('reviews')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'user_id' => $userId,
                'product_id' => $productId,
                'ratings' => $ratings,
                'title' => $title,
                'is_verified_purchase' => $verified,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return [
                'id' => $id,
                'productId' => $productId,
                'userId' => $userId,
                'ratings' => $ratings,
                'title' => $title,
                'isVerifiedPurchase' => $verified,
                'createdAt' => $now->toIso8601String(),
            ];
        });
    }

    public function deleteReview(string $tenantId, string $reviewId, ?string $restrictToUserId = null): ?string
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId, $reviewId, $restrictToUserId): ?string {
            $q = DB::table('reviews')->where('tenant_id', $tenantId)->where('id', $reviewId);
            if ($restrictToUserId !== null) {
                $q->where('user_id', $restrictToUserId);
            }
            $row = $q->first();
            if ($row === null) {
                return null;
            }
            $productId = (string) $row->product_id;
            DB::table('reviews')->where('tenant_id', $tenantId)->where('id', $reviewId)->delete();

            return $productId;
        });
    }

    public function recalculateProductRating(string $tenantId, string $productId): void
    {
        $this->rls->forTenant($tenantId, static function () use ($tenantId, $productId): void {
            $stats = DB::table('reviews')
                ->where('tenant_id', $tenantId)
                ->where('product_id', $productId)
                ->selectRaw('COUNT(*) as cnt, COALESCE(AVG(ratings), 0) as avg_rating')
                ->first();

            DB::table('products')
                ->where('tenant_id', $tenantId)
                ->where('id', $productId)
                ->update([
                    'ratings_quantity' => (int) ($stats->cnt ?? 0),
                    'ratings_average' => round((float) ($stats->avg_rating ?? 0), 2),
                    'updated_at' => Carbon::now(),
                ]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function hydrateProduct(string $tenantId, \stdClass $row, bool $includeReviews = false): array
    {
        $category = $row->category_id !== null
            ? DB::table('categories')->where('tenant_id', $tenantId)->where('id', $row->category_id)->first()
            : null;
        $subCategory = $row->sub_category_id !== null
            ? DB::table('subcategories')->where('tenant_id', $tenantId)->where('id', $row->sub_category_id)->first()
            : null;
        $brand = $row->brand_id !== null
            ? DB::table('brands')->where('tenant_id', $tenantId)->where('id', $row->brand_id)->first()
            : null;
        $variants = DB::table('product_variants')
            ->where('tenant_id', $tenantId)
            ->where('product_id', $row->id)
            ->get();

        $colors = is_string($row->colors) ? json_decode($row->colors, true) : ($row->colors ?? []);
        $images = is_string($row->images) ? json_decode($row->images, true) : ($row->images ?? []);

        $result = [
            'id' => (string) $row->id,
            'tenantId' => (string) $row->tenant_id,
            'title' => (string) $row->title,
            'slug' => (string) $row->slug,
            'description' => (string) $row->description,
            'quantity' => (int) $row->quantity,
            'sold' => (int) $row->sold,
            'price' => (float) $row->price,
            'priceAfterDiscount' => $row->price_after_discount !== null ? (float) $row->price_after_discount : null,
            'colors' => is_array($colors) ? $colors : [],
            'imageCover' => (string) $row->image_cover,
            'images' => is_array($images) ? $images : [],
            'ratingsAverage' => $row->ratings_average !== null ? (float) $row->ratings_average : 0.0,
            'ratingsQuantity' => (int) $row->ratings_quantity,
            'categoryId' => $row->category_id,
            'category' => $category !== null ? ['id' => (string) $category->id, 'name' => (string) $category->name, 'slug' => $category->slug] : null,
            'subCategoryId' => $row->sub_category_id,
            'subCategory' => $subCategory !== null ? ['id' => (string) $subCategory->id, 'name' => (string) $subCategory->name, 'slug' => $subCategory->slug] : null,
            'brandId' => $row->brand_id,
            'brand' => $brand !== null ? ['id' => (string) $brand->id, 'name' => (string) $brand->name, 'slug' => $brand->slug, 'image' => $brand->image] : null,
            'variants' => array_map(static fn (\stdClass $v): array => [
                'id' => (string) $v->id,
                'sku' => (string) $v->sku,
                'color' => $v->color,
                'size' => $v->size,
                'storage' => $v->storage,
                'price' => $v->price !== null ? (float) $v->price : null,
                'quantity' => (int) $v->quantity,
                'image' => $v->image,
            ], $variants->all()),
            'createdAt' => $row->created_at,
        ];

        if ($includeReviews) {
            $result['reviews'] = $this->listReviews($tenantId, (string) $row->id);
        }

        return $result;
    }
}
