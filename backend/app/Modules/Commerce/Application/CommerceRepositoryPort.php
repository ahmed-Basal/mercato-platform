<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Application;

interface CommerceRepositoryPort
{
    /**
     * @return array<string, mixed>|null
     */
    public function getCartForUser(string $tenantId, string $userId): ?array;

    /**
     * @return array<string, mixed>|null
     */
    public function getCartById(string $tenantId, string $cartId): ?array;

    /**
     * @return array<string, mixed>
     */
    public function addOrIncrementCartItem(
        string $tenantId,
        string $userId,
        string $productId,
        int $quantity,
        ?string $color,
        ?string $variantId,
    ): array;

    /**
     * @return array<string, mixed>
     */
    public function updateCartItemQuantity(string $tenantId, string $userId, string $itemId, int $quantity): array;

    /**
     * @return array<string, mixed>
     */
    public function removeCartItem(string $tenantId, string $userId, string $itemId): array;

    public function clearCart(string $tenantId, string $userId): void;

    /**
     * @return array<string, mixed>|null
     */
    public function findCouponByName(string $tenantId, string $name): ?array;

    public function countUserCouponRedemptions(string $tenantId, string $couponId, string $userId): int;

    /**
     * @return array<string, mixed>
     */
    public function attachCouponToCart(string $tenantId, string $userId, string $couponId, float $totalAfterDiscount): array;

    /**
     * @return list<array<string, mixed>>
     */
    public function listCoupons(string $tenantId): array;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createCoupon(string $tenantId, array $data): array;

    /**
     * @param  array<string, mixed>  $updates
     * @return array<string, mixed>
     */
    public function updateCoupon(string $tenantId, string $id, array $updates): array;

    public function deleteCoupon(string $tenantId, string $id): void;

    /**
     * @return list<array<string, mixed>>
     */
    public function listWishlist(string $tenantId, string $userId): array;

    /**
     * @return list<array<string, mixed>>
     */
    public function addToWishlist(string $tenantId, string $userId, string $productId): array;

    /**
     * @return list<array<string, mixed>>
     */
    public function removeFromWishlist(string $tenantId, string $userId, string $productId): array;

    /**
     * Atomically locks & deducts stock for cart items, creates the Order + OrderItems,
     * records coupon redemption if present, and clears the cart.
     *
     * @param  array<string, mixed>  $orderData
     * @return array<string, mixed>
     */
    public function createOrderFromCartAtomic(string $tenantId, string $cartId, array $orderData): array;

    /**
     * Atomically reserves stock (deducting available inventory) before opening Stripe Checkout.
     *
     * @return list<string> reservation IDs
     */
    public function createInventoryReservationsAtomic(string $tenantId, string $cartId, int $ttlMinutes): array;

    /**
     * @param  list<string>  $reservationIds
     */
    public function attachStripeSessionToReservations(string $tenantId, array $reservationIds, string $stripeSessionId): void;

    /**
     * @param  list<string>  $reservationIds
     */
    public function releaseReservationsByIds(string $tenantId, array $reservationIds): int;

    public function releaseReservationsByStripeSession(string $stripeSessionId): int;

    public function releaseExpiredReservations(string $tenantId): int;

    /**
     * Fulfills a Stripe Checkout payment session idempotently (commits existing reservations or deducts stock).
     *
     * @param  array<string, mixed>  $sessionData
     * @return array<string, mixed>
     */
    public function fulfillStripePaymentSession(string $tenantId, string $cartId, array $sessionData): array;

    /**
     * @return array<string, mixed>|null
     */
    public function markOrderRefundedByPaymentIntent(string $paymentIntentId): ?array;

    /**
     * @return array<string, mixed>|null
     */
    public function markOrderRefundedById(string $tenantId, string $orderId): ?array;

    public function restoreOrderInventory(string $tenantId, string $orderId): void;

    /**
     * @return list<array<string, mixed>>
     */
    public function listOrders(string $tenantId, ?string $onlyForUserId = null): array;

    /**
     * @return array<string, mixed>|null
     */
    public function findOrder(string $tenantId, string $orderId): ?array;

    /**
     * @param  array<string, mixed>  $updates
     * @return array<string, mixed>
     */
    public function updateOrder(string $tenantId, string $orderId, array $updates): array;

    /**
     * Stripe Webhook Event-ID Inbox: atomically claims eventId; returns false if already processed.
     */
    public function claimWebhookEvent(string $eventId, string $type, ?string $tenantId = null): bool;

    public function completeWebhookEvent(string $eventId, string $status, ?string $errorMessage = null): void;
}
