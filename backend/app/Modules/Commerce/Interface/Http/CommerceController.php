<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Interface\Http;

use App\Modules\Commerce\Application\CommerceService;
use App\Shared\Kernel\TenantContext;
use App\Shared\Platform\Http\RequestAuth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CommerceController
{
    public function __construct(
        private readonly CommerceService $service,
        private readonly TenantContext $tenantContext,
    ) {}

    public function getCart(Request $request): JsonResponse
    {
        $cart = $this->service->getMyCart($this->tenantContext->requireTenantId(), RequestAuth::userId($request));

        return response()->json(['status' => 'success', 'numOfCartItems' => $cart['numOfCartItems'], 'data' => $cart]);
    }

    public function addToCart(Request $request): JsonResponse
    {
        $cart = $this->service->addToCart(
            tenantId: $this->tenantContext->requireTenantId(),
            userId: RequestAuth::userId($request),
            productId: (string) $request->input('productId', ''),
            quantity: (int) $request->input('quantity', 1),
            color: $request->has('color') && $request->input('color') !== '' ? (string) $request->input('color') : null,
            variantId: $request->has('variantId') && $request->input('variantId') !== '' ? (string) $request->input('variantId') : null,
        );

        return response()->json(['status' => 'success', 'numOfCartItems' => $cart['numOfCartItems'], 'data' => $cart]);
    }

    public function updateCartItem(Request $request, string $itemId): JsonResponse
    {
        $cart = $this->service->updateCartItem(
            $this->tenantContext->requireTenantId(),
            RequestAuth::userId($request),
            $itemId,
            (int) $request->input('quantity', 1),
        );

        return response()->json(['status' => 'success', 'numOfCartItems' => $cart['numOfCartItems'], 'data' => $cart]);
    }

    public function removeCartItem(Request $request, string $itemId): JsonResponse
    {
        $cart = $this->service->removeCartItem(
            $this->tenantContext->requireTenantId(),
            RequestAuth::userId($request),
            $itemId,
        );

        return response()->json(['status' => 'success', 'numOfCartItems' => $cart['numOfCartItems'], 'data' => $cart]);
    }

    public function clearCart(Request $request): JsonResponse
    {
        $this->service->clearCart($this->tenantContext->requireTenantId(), RequestAuth::userId($request));

        return response()->json(['status' => 'success', 'message' => 'Cart cleared.']);
    }

    public function applyCoupon(Request $request): JsonResponse
    {
        $cart = $this->service->applyCouponToCart(
            $this->tenantContext->requireTenantId(),
            RequestAuth::userId($request),
            (string) ($request->input('coupon') ?? $request->input('name') ?? ''),
        );

        return response()->json(['status' => 'success', 'data' => $cart]);
    }

    public function previewCoupon(Request $request): JsonResponse
    {
        $preview = $this->service->validateCouponPreview(
            $this->tenantContext->requireTenantId(),
            RequestAuth::userId($request),
            (string) ($request->input('coupon') ?? $request->input('name') ?? ''),
            (float) $request->input('amount', 0),
        );

        return response()->json(['status' => 'success', 'data' => $preview]);
    }

    public function listCoupons(): JsonResponse
    {
        $items = $this->service->listCoupons($this->tenantContext->requireTenantId());

        return response()->json(['status' => 'success', 'results' => count($items), 'data' => $items]);
    }

    public function storeCoupon(Request $request): JsonResponse
    {
        $item = $this->service->createCoupon($this->tenantContext->requireTenantId(), $request->all());

        return response()->json(['status' => 'success', 'data' => $item], 201);
    }

    public function updateCoupon(Request $request, string $id): JsonResponse
    {
        $item = $this->service->updateCoupon($this->tenantContext->requireTenantId(), $id, $request->all());

        return response()->json(['status' => 'success', 'data' => $item]);
    }

    public function destroyCoupon(string $id): JsonResponse
    {
        $this->service->deleteCoupon($this->tenantContext->requireTenantId(), $id);

        return response()->json(['status' => 'success', 'message' => 'Coupon deleted.']);
    }

    public function listWishlist(Request $request): JsonResponse
    {
        $items = $this->service->listWishlist($this->tenantContext->requireTenantId(), RequestAuth::userId($request));

        return response()->json(['status' => 'success', 'results' => count($items), 'data' => $items]);
    }

    public function addToWishlist(Request $request): JsonResponse
    {
        $items = $this->service->addToWishlist(
            $this->tenantContext->requireTenantId(),
            RequestAuth::userId($request),
            (string) $request->input('productId', ''),
        );

        return response()->json(['status' => 'success', 'results' => count($items), 'data' => $items]);
    }

    public function removeFromWishlist(Request $request, string $productId): JsonResponse
    {
        $items = $this->service->removeFromWishlist(
            $this->tenantContext->requireTenantId(),
            RequestAuth::userId($request),
            $productId,
        );

        return response()->json(['status' => 'success', 'results' => count($items), 'data' => $items]);
    }

    public function listOrders(Request $request): JsonResponse
    {
        $orders = $this->service->listOrders(
            $this->tenantContext->requireTenantId(),
            RequestAuth::userId($request),
            RequestAuth::isStoreAdmin($request),
        );

        return response()->json(['status' => 'success', 'results' => count($orders), 'data' => $orders]);
    }

    public function showOrder(Request $request, string $id): JsonResponse
    {
        $order = $this->service->getOrder(
            $this->tenantContext->requireTenantId(),
            $id,
            RequestAuth::userId($request),
            RequestAuth::isStoreAdmin($request),
        );

        return response()->json(['status' => 'success', 'data' => $order]);
    }

    public function createOrder(Request $request, string $cartId): JsonResponse
    {
        $user = RequestAuth::user($request);
        $order = $this->service->createCashOrB2bOrder(
            tenantId: $this->tenantContext->requireTenantId(),
            cartId: $cartId,
            userId: $user['id'],
            userName: $user['name'],
            userEmail: $user['email'],
            input: $request->all(),
        );

        return response()->json(['status' => 'success', 'data' => $order], 201);
    }

    public function createCheckoutSession(Request $request, string $cartId): JsonResponse
    {
        $user = RequestAuth::user($request);
        /** @var array<string, mixed> $shipping */
        $shipping = is_array($request->input('shippingAddress')) ? $request->input('shippingAddress') : [];

        $res = $this->service->createStripeCheckoutSession(
            tenantId: $this->tenantContext->requireTenantId(),
            cartId: $cartId,
            userId: $user['id'],
            userEmail: $user['email'],
            shippingAddress: $shipping,
        );

        return response()->json(['status' => 'success', ...$res]);
    }

    public function updateOrderStatus(Request $request, string $id): JsonResponse
    {
        $user = RequestAuth::user($request);
        $order = $this->service->updateOrderStatus(
            $this->tenantContext->requireTenantId(),
            $id,
            $user['id'],
            $user['email'],
            $request->all(),
        );

        return response()->json(['status' => 'success', 'data' => $order]);
    }

    public function cancelOrder(Request $request, string $id): JsonResponse
    {
        $reason = $request->input('reason');
        $order = $this->service->cancelOrder(
            $this->tenantContext->requireTenantId(),
            $id,
            RequestAuth::userId($request),
            RequestAuth::isStoreAdmin($request),
            is_string($reason) ? $reason : null,
        );

        return response()->json(['status' => 'success', 'data' => $order]);
    }

    public function refundOrder(Request $request, string $id): JsonResponse
    {
        $user = RequestAuth::user($request);
        $order = $this->service->refundOrder(
            $this->tenantContext->requireTenantId(),
            $id,
            $user['id'],
            $user['email'],
        );

        return response()->json(['status' => 'success', 'data' => $order]);
    }

    public function releaseExpired(): JsonResponse
    {
        $released = $this->service->releaseExpiredReservations($this->tenantContext->requireTenantId());

        return response()->json(['status' => 'success', 'released' => $released]);
    }

    public function stripeWebhook(Request $request): JsonResponse
    {
        $result = $this->service->handleUnifiedStripeWebhook(
            (string) $request->getContent(),
            $request->header('stripe-signature'),
        );

        return response()->json($result);
    }
}
