<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Interface\Http;

use App\Modules\Catalog\Application\CatalogService;
use App\Shared\Kernel\DomainException;
use App\Shared\Kernel\TenantContext;
use App\Shared\Platform\Http\RequestAuth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class CatalogController
{
    public function __construct(
        private readonly CatalogService $service,
        private readonly TenantContext $tenantContext,
    ) {}

    public function listProducts(Request $request): JsonResponse
    {
        $res = $this->service->listProducts($this->tenantContext->requireTenantId(), $request->query());

        return response()->json([
            'status' => 'success',
            'results' => count($res['data']),
            'paginationResult' => $res['pagination'],
            'data' => $res['data'],
        ]);
    }

    public function showProduct(string $id): JsonResponse
    {
        $product = $this->service->getProductOrFail($this->tenantContext->requireTenantId(), $id);

        return response()->json(['status' => 'success', 'data' => $product]);
    }

    public function storeProduct(Request $request): JsonResponse
    {
        $actor = RequestAuth::user($request);
        $product = $this->service->createProduct(
            $this->tenantContext->requireTenantId(),
            $actor['id'],
            $actor['email'],
            $request->all(),
        );

        return response()->json(['status' => 'success', 'data' => $product], 201);
    }

    public function updateProduct(Request $request, string $id): JsonResponse
    {
        $actor = RequestAuth::user($request);
        $product = $this->service->updateProduct(
            $this->tenantContext->requireTenantId(),
            $actor['id'],
            $actor['email'],
            $id,
            $request->all(),
        );

        return response()->json(['status' => 'success', 'data' => $product]);
    }

    public function destroyProduct(Request $request, string $id): JsonResponse
    {
        $actor = RequestAuth::user($request);
        $this->service->deleteProduct(
            $this->tenantContext->requireTenantId(),
            $actor['id'],
            $actor['email'],
            $id,
        );

        return response()->json(['status' => 'success', 'message' => 'Product deleted.']);
    }

    public function listCategories(): JsonResponse
    {
        $items = $this->service->listCategories($this->tenantContext->requireTenantId());

        return response()->json(['status' => 'success', 'results' => count($items), 'data' => $items]);
    }

    public function showCategory(string $id): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->service->getCategoryOrFail($this->tenantContext->requireTenantId(), $id),
        ]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $actor = RequestAuth::user($request);
        $item = $this->service->createCategory(
            $this->tenantContext->requireTenantId(),
            $actor['id'],
            $actor['email'],
            $request->all(),
        );

        return response()->json(['status' => 'success', 'data' => $item], 201);
    }

    public function updateCategory(Request $request, string $id): JsonResponse
    {
        $item = $this->service->updateCategory($this->tenantContext->requireTenantId(), $id, $request->all());

        return response()->json(['status' => 'success', 'data' => $item]);
    }

    public function destroyCategory(string $id): JsonResponse
    {
        $this->service->deleteCategory($this->tenantContext->requireTenantId(), $id);

        return response()->json(['status' => 'success', 'message' => 'Category deleted.']);
    }

    public function listSubCategories(Request $request): JsonResponse
    {
        $catId = $request->query('categoryId') ?? $request->route('categoryId');
        $items = $this->service->listSubCategories(
            $this->tenantContext->requireTenantId(),
            is_string($catId) ? $catId : null,
        );

        return response()->json(['status' => 'success', 'results' => count($items), 'data' => $items]);
    }

    public function storeSubCategory(Request $request): JsonResponse
    {
        $item = $this->service->createSubCategory($this->tenantContext->requireTenantId(), $request->all());

        return response()->json(['status' => 'success', 'data' => $item], 201);
    }

    public function updateSubCategory(Request $request, string $id): JsonResponse
    {
        $item = $this->service->updateSubCategory($this->tenantContext->requireTenantId(), $id, $request->all());

        return response()->json(['status' => 'success', 'data' => $item]);
    }

    public function destroySubCategory(string $id): JsonResponse
    {
        $this->service->deleteSubCategory($this->tenantContext->requireTenantId(), $id);

        return response()->json(['status' => 'success', 'message' => 'Subcategory deleted.']);
    }

    public function listBrands(): JsonResponse
    {
        $items = $this->service->listBrands($this->tenantContext->requireTenantId());

        return response()->json(['status' => 'success', 'results' => count($items), 'data' => $items]);
    }

    public function showBrand(string $id): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->service->getBrandOrFail($this->tenantContext->requireTenantId(), $id),
        ]);
    }

    public function storeBrand(Request $request): JsonResponse
    {
        $actor = RequestAuth::user($request);
        $item = $this->service->createBrand(
            $this->tenantContext->requireTenantId(),
            $actor['id'],
            $actor['email'],
            $request->all(),
        );

        return response()->json(['status' => 'success', 'data' => $item], 201);
    }

    public function updateBrand(Request $request, string $id): JsonResponse
    {
        $item = $this->service->updateBrand($this->tenantContext->requireTenantId(), $id, $request->all());

        return response()->json(['status' => 'success', 'data' => $item]);
    }

    public function destroyBrand(string $id): JsonResponse
    {
        $this->service->deleteBrand($this->tenantContext->requireTenantId(), $id);

        return response()->json(['status' => 'success', 'message' => 'Brand deleted.']);
    }

    public function listReviews(Request $request): JsonResponse
    {
        $productId = $request->query('productId') ?? $request->route('productId');
        $items = $this->service->listReviews(
            $this->tenantContext->requireTenantId(),
            is_string($productId) ? $productId : null,
        );

        return response()->json(['status' => 'success', 'results' => count($items), 'data' => $items]);
    }

    public function storeReview(Request $request): JsonResponse
    {
        $productId = (string) ($request->route('productId') ?? $request->input('productId') ?? $request->input('product') ?? '');
        $review = $this->service->createReview(
            tenantId: $this->tenantContext->requireTenantId(),
            userId: RequestAuth::userId($request),
            productId: $productId,
            ratings: (float) $request->input('ratings', 5),
            title: $request->has('title') ? (string) $request->input('title') : null,
        );

        return response()->json(['status' => 'success', 'data' => $review], 201);
    }

    public function destroyReview(Request $request, string $id): JsonResponse
    {
        $this->service->deleteReview(
            $this->tenantContext->requireTenantId(),
            $id,
            RequestAuth::userId($request),
            RequestAuth::isStoreAdmin($request),
        );

        return response()->json(['status' => 'success', 'message' => 'Review deleted.']);
    }

    public function uploadImage(Request $request): JsonResponse
    {
        $file = $request->file('image') ?? $request->file('file');
        if ($file === null || ! $file->isValid()) {
            throw DomainException::badRequest('A valid image file is required.', 'INVALID_UPLOAD');
        }

        $folder = preg_replace('/[^a-z]/', '', strtolower((string) $request->input('folder', 'products'))) ?: 'products';
        if (! in_array($folder, ['products', 'categories', 'subcategories', 'brands', 'users'], true)) {
            $folder = 'products';
        }

        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'svg'], true)) {
            throw DomainException::badRequest('Unsupported image format.', 'UNSUPPORTED_IMAGE');
        }

        $filename = 'mc-' . Str::ulid() . '.' . $ext;
        $targetDir = public_path("uploads/{$folder}");
        if (! is_dir($targetDir)) {
            mkdir($targetDir, 0775, true);
        }
        $file->move($targetDir, $filename);

        return response()->json([
            'status' => 'success',
            'data' => [
                'path' => "{$folder}/{$filename}",
                'url' => "/uploads/{$folder}/{$filename}",
            ],
        ], 201);
    }
}
