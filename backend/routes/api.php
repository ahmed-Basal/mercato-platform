<?php

declare(strict_types=1);

use App\Modules\Billing\Interface\Http\BillingController;
use App\Modules\Catalog\Interface\Http\CatalogController;
use App\Modules\Commerce\Interface\Http\CommerceController;
use App\Modules\Governance\Interface\Http\GovernanceController;
use App\Modules\Identity\Interface\Http\IdentityController;
use App\Modules\Organizations\Interface\Http\OrganizationController;
use App\Modules\Tenancy\Interface\Http\TenancyController;
use Illuminate\Support\Facades\Route;

// ─── Operational Probes & Prometheus Observability ───────────────────────────
Route::get('/health', [GovernanceController::class, 'health']);
Route::get('/ready', [GovernanceController::class, 'ready']);
Route::get('/api/v1/health', [GovernanceController::class, 'health']);
Route::get('/api/v1/ready', [GovernanceController::class, 'ready']);
Route::get('/metrics', [GovernanceController::class, 'metrics']);

// ─── Unified Dual-Layer Signed Stripe Webhooks (No Tenant Header Required) ───
Route::post('/webhook-checkout', [CommerceController::class, 'stripeWebhook']);
Route::post('/api/v1/webhooks/stripe', [CommerceController::class, 'stripeWebhook']);

// ─── Helper to register all Tenant-Scoped v1 Routes ──────────────────────────
$registerTenantScopedRoutes = static function (): void {
    // 1. Tenancy Module
    Route::prefix('tenants')->group(function (): void {
        Route::get('/public', [TenancyController::class, 'listPublic']);
        Route::get('/current', [TenancyController::class, 'current']);

        Route::middleware('jwt')->group(function (): void {
            Route::get('/mine', [TenancyController::class, 'mine']);
            Route::post('/', [TenancyController::class, 'onboard']);
            Route::post('/switch', [TenancyController::class, 'switchTenant']);
            Route::patch('/current', [TenancyController::class, 'updateCurrent']);
            Route::get('/current/members', [TenancyController::class, 'listMembers']);
            Route::post('/current/members', [TenancyController::class, 'inviteMember']);
        });
    });

    // 2. Billing Module (SaaS Plans, Stripe Subscriptions, Quotas, Billing Portal)
    Route::prefix('billing')->group(function (): void {
        Route::get('/plans', [BillingController::class, 'plans']);

        Route::middleware(['jwt', 'role:owner,admin,manager'])->group(function (): void {
            Route::get('/summary', [BillingController::class, 'summary']);
            Route::post('/checkout', [BillingController::class, 'checkout']);
            Route::post('/portal', [BillingController::class, 'portal']);
            Route::post('/cancel', [BillingController::class, 'cancel']);
        });
    });

    // 3. Organizations Module (B2B Workspaces, Monthly Budgets, PO Approvals)
    Route::prefix('organizations')->middleware('jwt')->group(function (): void {
        Route::get('/', [OrganizationController::class, 'index']);
        Route::get('/{orgId}', [OrganizationController::class, 'show']);
        Route::post('/', [OrganizationController::class, 'store'])->middleware('role:owner,admin,manager');
        Route::post('/{orgId}/members', [OrganizationController::class, 'addMember']);
        Route::patch('/{orgId}/budget', [OrganizationController::class, 'updateBudget']);
        Route::post('/{orgId}/orders/{orderId}/decision', [OrganizationController::class, 'decideOrder']);
    });

    // 4. Identity Module (Auth, JWT Rotation, OTP Reset, Profile, Addresses, Users, API Keys)
    Route::prefix('auth')->group(function (): void {
        Route::post('/signup', [IdentityController::class, 'signup']);
        Route::post('/login', [IdentityController::class, 'login']);
        Route::post('/refresh', [IdentityController::class, 'refresh']);
        Route::post('/logout', [IdentityController::class, 'logout']);
        Route::get('/verify-email/{token}', [IdentityController::class, 'verifyEmail']);
        Route::post('/forgotPassword', [IdentityController::class, 'forgotPassword']);
        Route::post('/verifyResetCode', [IdentityController::class, 'verifyResetCode']);
        Route::put('/resetPassword', [IdentityController::class, 'resetPassword']);

        Route::middleware('jwt')->group(function (): void {
            Route::post('/resend-verification', [IdentityController::class, 'resendVerification']);
        });
    });

    Route::prefix('users')->middleware('jwt')->group(function (): void {
        Route::get('/getMe', [IdentityController::class, 'me']);
        Route::put('/updateMe', [IdentityController::class, 'updateMe']);
        Route::put('/changeMyPassword', [IdentityController::class, 'changeMyPassword']);

        // Store Owner / Super Admin only (Managers blocked from /users)
        Route::middleware('role:owner,admin')->group(function (): void {
            Route::get('/', [IdentityController::class, 'listUsers']);
            Route::post('/', [IdentityController::class, 'createUser']);
            Route::put('/{id}', [IdentityController::class, 'updateUser']);
            Route::delete('/{id}', [IdentityController::class, 'deleteUser']);
        });
    });

    Route::prefix('addresses')->middleware('jwt')->group(function (): void {
        Route::get('/', [IdentityController::class, 'listAddresses']);
        Route::post('/', [IdentityController::class, 'addAddress']);
        Route::delete('/{id}', [IdentityController::class, 'removeAddress']);
    });

    Route::prefix('apikeys')->middleware('jwt')->group(function (): void {
        Route::get('/', [IdentityController::class, 'listApiKeys']);
        Route::post('/', [IdentityController::class, 'createApiKey']);
        Route::delete('/{id}', [IdentityController::class, 'revokeApiKey']);
    });

    // 5. Catalog Module (Products, Categories, Subcategories, Brands, Reviews, Upload)
    Route::prefix('products')->group(function (): void {
        Route::get('/', [CatalogController::class, 'listProducts']);
        Route::get('/{id}', [CatalogController::class, 'showProduct']);
        Route::get('/{productId}/reviews', [CatalogController::class, 'listReviews']);
        Route::post('/{productId}/reviews', [CatalogController::class, 'storeReview'])->middleware('jwt');

        Route::middleware(['jwt', 'role:owner,admin,manager'])->group(function (): void {
            Route::post('/', [CatalogController::class, 'storeProduct']);
            Route::put('/{id}', [CatalogController::class, 'updateProduct']);
            Route::delete('/{id}', [CatalogController::class, 'destroyProduct']);
        });
    });

    Route::prefix('categories')->group(function (): void {
        Route::get('/', [CatalogController::class, 'listCategories']);
        Route::get('/{id}', [CatalogController::class, 'showCategory']);
        Route::get('/{categoryId}/subcategories', [CatalogController::class, 'listSubCategories']);

        Route::middleware(['jwt', 'role:owner,admin,manager'])->group(function (): void {
            Route::post('/', [CatalogController::class, 'storeCategory']);
            Route::put('/{id}', [CatalogController::class, 'updateCategory']);
            Route::delete('/{id}', [CatalogController::class, 'destroyCategory']);
        });
    });

    Route::prefix('subcategories')->group(function (): void {
        Route::get('/', [CatalogController::class, 'listSubCategories']);

        Route::middleware(['jwt', 'role:owner,admin,manager'])->group(function (): void {
            Route::post('/', [CatalogController::class, 'storeSubCategory']);
            Route::put('/{id}', [CatalogController::class, 'updateSubCategory']);
            Route::delete('/{id}', [CatalogController::class, 'destroySubCategory']);
        });
    });

    Route::prefix('brands')->group(function (): void {
        Route::get('/', [CatalogController::class, 'listBrands']);
        Route::get('/{id}', [CatalogController::class, 'showBrand']);

        Route::middleware(['jwt', 'role:owner,admin,manager'])->group(function (): void {
            Route::post('/', [CatalogController::class, 'storeBrand']);
            Route::put('/{id}', [CatalogController::class, 'updateBrand']);
            Route::delete('/{id}', [CatalogController::class, 'destroyBrand']);
        });
    });

    Route::prefix('reviews')->group(function (): void {
        Route::get('/', [CatalogController::class, 'listReviews']);
        Route::middleware('jwt')->group(function (): void {
            Route::post('/', [CatalogController::class, 'storeReview']);
            Route::delete('/{id}', [CatalogController::class, 'destroyReview']);
        });
    });

    Route::post('/upload', [CatalogController::class, 'uploadImage'])->middleware('jwt');

    // 6. Commerce Module (Cart, Coupons, Wishlist, Orders, Checkout, Refunds, Reservations)
    Route::prefix('cart')->middleware('jwt')->group(function (): void {
        Route::get('/', [CommerceController::class, 'getCart']);
        Route::post('/', [CommerceController::class, 'addToCart']);
        Route::put('/applyCoupon', [CommerceController::class, 'applyCoupon']);
        Route::post('/previewCoupon', [CommerceController::class, 'previewCoupon']);
        Route::put('/{itemId}', [CommerceController::class, 'updateCartItem']);
        Route::delete('/{itemId}', [CommerceController::class, 'removeCartItem']);
        Route::delete('/', [CommerceController::class, 'clearCart']);
    });

    Route::prefix('coupons')->middleware(['jwt', 'role:owner,admin,manager'])->group(function (): void {
        Route::get('/', [CommerceController::class, 'listCoupons']);
        Route::post('/', [CommerceController::class, 'storeCoupon']);
        Route::put('/{id}', [CommerceController::class, 'updateCoupon']);
        Route::delete('/{id}', [CommerceController::class, 'destroyCoupon']);
    });

    Route::prefix('wishlist')->middleware('jwt')->group(function (): void {
        Route::get('/', [CommerceController::class, 'listWishlist']);
        Route::post('/', [CommerceController::class, 'addToWishlist']);
        Route::delete('/{productId}', [CommerceController::class, 'removeFromWishlist']);
    });

    Route::prefix('orders')->middleware('jwt')->group(function (): void {
        Route::get('/', [CommerceController::class, 'listOrders']);
        Route::get('/{id}', [CommerceController::class, 'showOrder']);
        Route::post('/checkout-session/{cartId}', [CommerceController::class, 'createCheckoutSession']);
        Route::post('/{cartId}', [CommerceController::class, 'createOrder']);
        Route::put('/{id}/cancel', [CommerceController::class, 'cancelOrder']);

        Route::middleware('role:owner,admin,manager')->group(function (): void {
            Route::put('/{id}/status', [CommerceController::class, 'updateOrderStatus']);
            Route::put('/{id}/pay', [CommerceController::class, 'updateOrderStatus']);
            Route::put('/{id}/deliver', [CommerceController::class, 'updateOrderStatus']);
            Route::post('/{id}/refund', [CommerceController::class, 'refundOrder']);
        });
    });

    Route::prefix('commerce')->middleware(['jwt', 'role:owner,admin,manager'])->group(function (): void {
        Route::post('/reservations/release-expired', [CommerceController::class, 'releaseExpired']);
    });

    // 7. Governance Module (Audit Logs, Notifications + SSE, Dashboard Analytics)
    Route::prefix('notifications')->middleware('jwt')->group(function (): void {
        Route::get('/', [GovernanceController::class, 'listNotifications']);
        Route::get('/stream', [GovernanceController::class, 'streamNotifications']);
        Route::put('/read-all', [GovernanceController::class, 'markAllRead']);
        Route::put('/{id}/read', [GovernanceController::class, 'markNotificationRead']);
    });

    Route::prefix('dashboard')->middleware(['jwt', 'role:owner,admin,manager'])->group(function (): void {
        Route::get('/analytics', [GovernanceController::class, 'dashboardAnalytics']);
    });

    Route::prefix('audit-logs')->middleware(['jwt', 'role:owner,admin'])->group(function (): void {
        Route::get('/', [GovernanceController::class, 'auditLogs']);
    });

    Route::prefix('governance')->middleware(['jwt', 'role:owner,admin,manager'])->group(function (): void {
        Route::get('/summary', [GovernanceController::class, 'auditSummary']);
    });
};

// Mount both direct `/api/v1/*` (with X-Tenant-Slug or default) AND storefront-prefixed `/api/v1/s/{tenantSlug}/*`
Route::prefix('api/v1/s/{tenantSlug}')->middleware('tenant')->group($registerTenantScopedRoutes);
Route::prefix('api/v1')->middleware('tenant')->group($registerTenantScopedRoutes);
