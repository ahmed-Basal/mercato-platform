<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Application;

use App\Modules\Billing\Contracts\BillingModuleApi;
use App\Modules\Commerce\Contracts\CommerceModuleApi;
use App\Modules\Commerce\Domain\CheckoutCalculator;
use App\Modules\Governance\Contracts\GovernanceModuleApi;
use App\Modules\Organizations\Contracts\OrganizationsModuleApi;
use App\Modules\Tenancy\Contracts\TenancyModuleApi;
use App\Shared\Kernel\DomainException;
use App\Shared\Kernel\Money;
use App\Shared\Platform\Mail\BrevoMailGateway;
use App\Shared\Platform\Stripe\StripeGateway;
use Illuminate\Support\Carbon;
use Throwable;

final class CommerceService implements CommerceModuleApi
{
    public function __construct(
        private readonly CommerceRepositoryPort $repo,
        private readonly BillingModuleApi $billingApi,
        private readonly OrganizationsModuleApi $organizationsApi,
        private readonly TenancyModuleApi $tenancyApi,
        private readonly GovernanceModuleApi $governanceApi,
        private readonly StripeGateway $stripe,
        private readonly BrevoMailGateway $mailer,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function getMyCart(string $tenantId, string $userId): array
    {
        return $this->repo->getCartForUser($tenantId, $userId) ?? [
            'id' => null,
            'cartItems' => [],
            'totalCartPrice' => 0.0,
            'totalPriceAfterDiscount' => null,
            'numOfCartItems' => 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function addToCart(
        string $tenantId,
        string $userId,
        string $productId,
        int $quantity = 1,
        ?string $color = null,
        ?string $variantId = null,
    ): array {
        if ($quantity < 1) {
            throw DomainException::badRequest('Quantity must be at least 1.', 'INVALID_QUANTITY');
        }

        return $this->repo->addOrIncrementCartItem($tenantId, $userId, $productId, $quantity, $color, $variantId);
    }

    /**
     * @return array<string, mixed>
     */
    public function updateCartItem(string $tenantId, string $userId, string $itemId, int $quantity): array
    {
        if ($quantity < 1) {
            return $this->repo->removeCartItem($tenantId, $userId, $itemId);
        }

        return $this->repo->updateCartItemQuantity($tenantId, $userId, $itemId, $quantity);
    }

    /**
     * @return array<string, mixed>
     */
    public function removeCartItem(string $tenantId, string $userId, string $itemId): array
    {
        return $this->repo->removeCartItem($tenantId, $userId, $itemId);
    }

    public function clearCart(string $tenantId, string $userId): void
    {
        $this->repo->clearCart($tenantId, $userId);
    }

    /**
     * @return array<string, mixed>
     */
    public function applyCouponToCart(string $tenantId, string $userId, string $couponCode): array
    {
        $cart = $this->repo->getCartForUser($tenantId, $userId);
        if ($cart === null || empty($cart['cartItems'])) {
            throw DomainException::badRequest('Your shopping cart is empty.', 'EMPTY_CART');
        }

        $coupon = $this->repo->findCouponByName($tenantId, strtoupper(trim($couponCode)));
        if ($coupon === null) {
            throw DomainException::notFound('Coupon code not found.', 'COUPON_NOT_FOUND');
        }

        $usedByUser = $this->repo->countUserCouponRedemptions($tenantId, (string) $coupon['id'], $userId);
        $subtotal = Money::fromDollars((float) $cart['totalCartPrice']);
        $discount = CheckoutCalculator::calculateCouponDiscount($subtotal, [
            'discountType' => (string) $coupon['discountType'],
            'discount' => (float) $coupon['discount'],
            'minOrderAmount' => $coupon['minOrderAmount'] !== null ? (float) $coupon['minOrderAmount'] : null,
            'maxDiscountAmount' => $coupon['maxDiscountAmount'] !== null ? (float) $coupon['maxDiscountAmount'] : null,
            'maxUses' => $coupon['maxUses'] !== null ? (int) $coupon['maxUses'] : null,
            'usedCount' => (int) $coupon['usedCount'],
            'perUserLimit' => $coupon['perUserLimit'] !== null ? (int) $coupon['perUserLimit'] : null,
            'isActive' => (bool) $coupon['isActive'],
            'isExpired' => Carbon::parse((string) $coupon['expire'])->isPast(),
        ], $usedByUser);

        $afterDiscount = $subtotal->subtract($discount)->toDollars();

        return $this->repo->attachCouponToCart($tenantId, $userId, (string) $coupon['id'], $afterDiscount);
    }

    /**
     * @return array{discountAmount: float, discountedPrice: float, discountPercent: int}
     */
    public function validateCouponPreview(string $tenantId, string $userId, string $couponCode, float $amount): array
    {
        $coupon = $this->repo->findCouponByName($tenantId, strtoupper(trim($couponCode)));
        if ($coupon === null) {
            throw DomainException::notFound('Coupon code not found.', 'COUPON_NOT_FOUND');
        }

        $usedByUser = $this->repo->countUserCouponRedemptions($tenantId, (string) $coupon['id'], $userId);
        $subtotal = Money::fromDollars($amount);
        $discount = CheckoutCalculator::calculateCouponDiscount($subtotal, [
            'discountType' => (string) $coupon['discountType'],
            'discount' => (float) $coupon['discount'],
            'minOrderAmount' => $coupon['minOrderAmount'] !== null ? (float) $coupon['minOrderAmount'] : null,
            'maxDiscountAmount' => $coupon['maxDiscountAmount'] !== null ? (float) $coupon['maxDiscountAmount'] : null,
            'maxUses' => $coupon['maxUses'] !== null ? (int) $coupon['maxUses'] : null,
            'usedCount' => (int) $coupon['usedCount'],
            'perUserLimit' => $coupon['perUserLimit'] !== null ? (int) $coupon['perUserLimit'] : null,
            'isActive' => (bool) $coupon['isActive'],
            'isExpired' => Carbon::parse((string) $coupon['expire'])->isPast(),
        ], $usedByUser);

        $discounted = $subtotal->subtract($discount);
        $percent = $subtotal->cents > 0 ? (int) round(($discount->cents / $subtotal->cents) * 100) : 0;

        return [
            'discountAmount' => $discount->toDollars(),
            'discountedPrice' => $discounted->toDollars(),
            'discountPercent' => $percent,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listCoupons(string $tenantId): array
    {
        return $this->repo->listCoupons($tenantId);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function createCoupon(string $tenantId, array $input): array
    {
        $name = strtoupper(trim((string) ($input['name'] ?? '')));
        if ($name === '') {
            throw DomainException::badRequest('Coupon name is required.');
        }

        return $this->repo->createCoupon($tenantId, [
            'name' => $name,
            'expire' => (string) ($input['expire'] ?? Carbon::now()->addDays(30)->toIso8601String()),
            'discount' => (float) ($input['discount'] ?? 10),
            'discountType' => in_array((string) ($input['discountType'] ?? 'percentage'), ['percentage', 'fixed'], true)
                ? (string) ($input['discountType'] ?? 'percentage')
                : 'percentage',
            'maxUses' => isset($input['maxUses']) && $input['maxUses'] !== '' ? (int) $input['maxUses'] : null,
            'perUserLimit' => isset($input['perUserLimit']) && $input['perUserLimit'] !== '' ? (int) $input['perUserLimit'] : 1,
            'minOrderAmount' => isset($input['minOrderAmount']) && $input['minOrderAmount'] !== '' ? (float) $input['minOrderAmount'] : null,
            'maxDiscountAmount' => isset($input['maxDiscountAmount']) && $input['maxDiscountAmount'] !== '' ? (float) $input['maxDiscountAmount'] : null,
            'isActive' => (bool) ($input['isActive'] ?? true),
        ]);
    }

    /**
     * @param  array<string, mixed>  $updates
     * @return array<string, mixed>
     */
    public function updateCoupon(string $tenantId, string $id, array $updates): array
    {
        return $this->repo->updateCoupon($tenantId, $id, $updates);
    }

    public function deleteCoupon(string $tenantId, string $id): void
    {
        $this->repo->deleteCoupon($tenantId, $id);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listWishlist(string $tenantId, string $userId): array
    {
        return $this->repo->listWishlist($tenantId, $userId);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function addToWishlist(string $tenantId, string $userId, string $productId): array
    {
        return $this->repo->addToWishlist($tenantId, $userId, $productId);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function removeFromWishlist(string $tenantId, string $userId, string $productId): array
    {
        return $this->repo->removeFromWishlist($tenantId, $userId, $productId);
    }

    /**
     * Creates a COD or B2B Invoice order from a cart with atomic inventory locking + B2B budget/approval evaluation.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function createCashOrB2bOrder(
        string $tenantId,
        string $cartId,
        string $userId,
        string $userName,
        string $userEmail,
        array $input,
    ): array {
        $this->tenancyApi->assertQuota($tenantId, 'orders');

        $cart = $this->repo->getCartById($tenantId, $cartId);
        if ($cart === null || (string) $cart['userId'] !== $userId || empty($cart['cartItems'])) {
            throw DomainException::notFound('Cart not found or empty.', 'CART_NOT_FOUND');
        }

        $subtotalCents = Money::fromDollars((float) $cart['totalCartPrice'])->cents;
        $afterDiscountCents = $cart['totalPriceAfterDiscount'] !== null
            ? Money::fromDollars((float) $cart['totalPriceAfterDiscount'])->cents
            : $subtotalCents;
        $discountCents = max(0, $subtotalCents - $afterDiscountCents);

        $totals = CheckoutCalculator::computeOrderTotals(
            subtotalCents: $subtotalCents,
            discountCents: $discountCents,
            shippingFeeCents: (int) config('mercato.commerce.shipping_fee_cents', 1000),
            freeShippingThresholdCents: (int) config('mercato.commerce.free_shipping_threshold_cents', 10000),
            taxRate: (float) config('mercato.commerce.tax_rate', 0.0),
            currency: (string) config('mercato.commerce.currency', 'USD'),
        );

        $organizationId = ! empty($input['organizationId']) ? (string) $input['organizationId'] : null;
        $poNumber = ! empty($input['poNumber']) ? trim((string) $input['poNumber']) : null;
        $paymentMethod = in_array((string) ($input['paymentMethodType'] ?? 'cash'), ['cash', 'invoice'], true)
            ? (string) ($input['paymentMethodType'] ?? 'cash')
            : 'cash';

        $approvalStatus = 'not_required';
        if ($organizationId !== null) {
            $b2bAuth = $this->organizationsApi->authorizeAndChargeOrganizationOrder(
                $tenantId,
                $organizationId,
                $userId,
                $totals['totalCents']
            );
            $approvalStatus = $b2bAuth['approvalStatus'];
        }

        $shipping = is_array($input['shippingAddress'] ?? null) ? $input['shippingAddress'] : [];

        try {
            $order = $this->repo->createOrderFromCartAtomic($tenantId, $cartId, [
                'userId' => $userId,
                'customerName' => $userName,
                'customerEmail' => $userEmail,
                'organizationId' => $organizationId,
                'poNumber' => $poNumber,
                'approvalStatus' => $approvalStatus,
                'paymentMethodType' => $paymentMethod,
                'shippingDetails' => (string) ($shipping['details'] ?? ''),
                'shippingPhone' => (string) ($shipping['phone'] ?? ''),
                'shippingCity' => (string) ($shipping['city'] ?? ''),
                'shippingPostalCode' => (string) ($shipping['postalCode'] ?? ''),
                'taxPrice' => (new Money($totals['taxCents']))->toDollars(),
                'shippingPrice' => (new Money($totals['shippingCents']))->toDollars(),
                'discountAmount' => (new Money($totals['discountCents']))->toDollars(),
                'totalOrderPrice' => (new Money($totals['totalCents']))->toDollars(),
                'totalOrderCents' => $totals['totalCents'],
                'currency' => (string) config('mercato.commerce.currency', 'USD'),
                'couponId' => $cart['couponId'] ?? null,
            ]);
        } catch (Throwable $e) {
            if ($organizationId !== null) {
                $this->organizationsApi->refundOrganizationSpend($tenantId, $organizationId, $totals['totalCents']);
            }
            throw $e;
        }

        $this->governanceApi->notifyUser(
            tenantId: $tenantId,
            userId: $userId,
            type: 'order_placed',
            title: 'Order Confirmed',
            message: "Order {$order['orderNumber']} placed (\${$order['totalOrderPrice']}).",
            link: "/orders/{$order['id']}",
        );

        $this->mailer->sendOrderConfirmation(
            toEmail: $userEmail,
            toName: $userName,
            orderNumber: (string) $order['orderNumber'],
            totalOrderPrice: (float) $order['totalOrderPrice'],
            currency: (string) ($order['currency'] ?? config('mercato.commerce.currency', 'USD')),
            poNumber: $poNumber,
            approvalStatus: $approvalStatus,
        );

        return $order;
    }

    /**
     * Reserves inventory atomically and opens a Stripe Checkout session (releases reservations if Stripe fails).
     *
     * @param  array<string, mixed>  $shippingAddress
     * @return array<string, mixed>
     */
    public function createStripeCheckoutSession(
        string $tenantId,
        string $cartId,
        string $userId,
        string $userEmail,
        array $shippingAddress = [],
    ): array {
        $this->tenancyApi->assertQuota($tenantId, 'orders');

        $cart = $this->repo->getCartById($tenantId, $cartId);
        if ($cart === null || (string) $cart['userId'] !== $userId || empty($cart['cartItems'])) {
            throw DomainException::notFound('Cart not found or empty.', 'CART_NOT_FOUND');
        }

        $ttlMinutes = (int) config('mercato.commerce.reservation_ttl_minutes', 30);
        $reservationIds = $this->repo->createInventoryReservationsAtomic($tenantId, $cartId, $ttlMinutes);

        try {
            $subtotalCents = Money::fromDollars((float) $cart['totalCartPrice'])->cents;
            $afterDiscountCents = $cart['totalPriceAfterDiscount'] !== null
                ? Money::fromDollars((float) $cart['totalPriceAfterDiscount'])->cents
                : $subtotalCents;
            $discountCents = max(0, $subtotalCents - $afterDiscountCents);

            $totals = CheckoutCalculator::computeOrderTotals(
                subtotalCents: $subtotalCents,
                discountCents: $discountCents,
                shippingFeeCents: (int) config('mercato.commerce.shipping_fee_cents', 1000),
                freeShippingThresholdCents: (int) config('mercato.commerce.free_shipping_threshold_cents', 10000),
                taxRate: (float) config('mercato.commerce.tax_rate', 0.0),
                currency: (string) config('mercato.commerce.currency', 'USD'),
            );

            $frontendUrl = rtrim((string) config('mercato.frontend_url', 'http://localhost:3000'), '/');

            $session = $this->stripe->createStorefrontCheckoutSession(
                cartId: $cartId,
                customerEmail: $userEmail,
                lineItems: [[
                    'name' => 'Mercato Storefront Order',
                    'unitAmountCents' => $totals['totalCents'],
                    'quantity' => 1,
                ]],
                currency: (string) config('mercato.commerce.currency', 'USD'),
                successUrl: "{$frontendUrl}/orders?checkout=success",
                cancelUrl: "{$frontendUrl}/cart?checkout=canceled",
                metadata: [
                    'tenantId' => $tenantId,
                    'city' => (string) ($shippingAddress['city'] ?? ''),
                    'details' => (string) ($shippingAddress['details'] ?? ''),
                    'phone' => (string) ($shippingAddress['phone'] ?? ''),
                    'postalCode' => (string) ($shippingAddress['postalCode'] ?? ''),
                ],
            );

            $this->repo->attachStripeSessionToReservations($tenantId, $reservationIds, $session['sessionId']);

            // In sandbox mode (no live Stripe key), also fulfill immediately so UI checkout works smoothly
            if ($session['mode'] === 'sandbox') {
                $order = $this->repo->fulfillStripePaymentSession($tenantId, $cartId, [
                    'stripeSessionId' => $session['sessionId'],
                    'paymentIntentId' => 'pi_sandbox_' . bin2hex(random_bytes(6)),
                    'amountTotalCents' => $totals['totalCents'],
                    'currency' => (string) config('mercato.commerce.currency', 'USD'),
                    'shipping' => $shippingAddress,
                ]);

                return [
                    'mode' => 'sandbox',
                    'session' => $session,
                    'order' => $order,
                ];
            }

            return [
                'mode' => 'stripe',
                'session' => $session,
                'reservationIds' => $reservationIds,
            ];
        } catch (Throwable $e) {
            $this->repo->releaseReservationsByIds($tenantId, $reservationIds);
            throw $e;
        }
    }

    /**
     * Unified Dual-Layer Signed Stripe Webhook Inbox (Subscriptions + Storefront Checkout + Expiry + Refunds).
     *
     * @return array<string, mixed>
     */
    public function handleUnifiedStripeWebhook(string $rawBody, ?string $signatureHeader): array
    {
        $event = $this->stripe->constructWebhookEvent($rawBody, $signatureHeader);
        $eventId = (string) $event['id'];
        $eventType = (string) $event['type'];
        /** @var array<string, mixed> $object */
        $object = is_array($event['data']['object'] ?? null) ? $event['data']['object'] : [];
        $metadata = is_array($object['metadata'] ?? null) ? $object['metadata'] : [];
        $tenantId = isset($metadata['tenantId']) && is_string($metadata['tenantId']) ? $metadata['tenantId'] : null;

        $claimed = $this->repo->claimWebhookEvent($eventId, $eventType, $tenantId);
        if (! $claimed) {
            return [
                'received' => true,
                'deduplicated' => true,
                'eventId' => $eventId,
                'type' => $eventType,
            ];
        }

        try {
            $isBillingEvent = ($eventType === 'checkout.session.completed' && ($object['mode'] ?? '') === 'subscription')
                || in_array($eventType, [
                    'invoice.payment_failed',
                    'invoice.paid',
                    'invoice.payment_succeeded',
                    'customer.subscription.updated',
                    'customer.subscription.deleted',
                ], true);

            if ($isBillingEvent) {
                $result = $this->billingApi->handleSubscriptionWebhookEvent($eventType, $object);
                $this->repo->completeWebhookEvent($eventId, 'processed');

                return [
                    'received' => true,
                    'deduplicated' => false,
                    'domain' => 'billing',
                    'eventId' => $eventId,
                    ...$result,
                ];
            }

            if ($eventType === 'checkout.session.completed' && ($object['mode'] ?? 'payment') === 'payment') {
                $cartId = (string) ($object['client_reference_id'] ?? '');
                if ($cartId === '' || $tenantId === null) {
                    throw DomainException::badRequest('Missing cartId or tenantId on storefront checkout webhook.');
                }

                $order = $this->repo->fulfillStripePaymentSession($tenantId, $cartId, [
                    'stripeSessionId' => (string) ($object['id'] ?? ''),
                    'paymentIntentId' => isset($object['payment_intent']) ? (string) $object['payment_intent'] : null,
                    'amountTotalCents' => isset($object['amount_total']) ? (int) $object['amount_total'] : null,
                    'currency' => strtoupper((string) ($object['currency'] ?? 'USD')),
                    'shipping' => [
                        'city' => (string) ($metadata['city'] ?? ''),
                        'details' => (string) ($metadata['details'] ?? ''),
                        'phone' => (string) ($metadata['phone'] ?? ''),
                        'postalCode' => (string) ($metadata['postalCode'] ?? ''),
                    ],
                ]);

                $this->repo->completeWebhookEvent($eventId, 'processed');

                return [
                    'received' => true,
                    'deduplicated' => false,
                    'domain' => 'commerce',
                    'orderId' => $order['id'],
                    'orderNumber' => $order['orderNumber'],
                ];
            }

            if ($eventType === 'checkout.session.expired') {
                $sessionId = (string) ($object['id'] ?? '');
                $released = $sessionId !== '' ? $this->repo->releaseReservationsByStripeSession($sessionId) : 0;
                $this->repo->completeWebhookEvent($eventId, 'processed');

                return [
                    'received' => true,
                    'deduplicated' => false,
                    'domain' => 'commerce',
                    'releasedReservations' => $released,
                ];
            }

            if ($eventType === 'charge.refunded') {
                $paymentIntentId = (string) ($object['payment_intent'] ?? '');
                $refundedOrder = $paymentIntentId !== ''
                    ? $this->repo->markOrderRefundedByPaymentIntent($paymentIntentId)
                    : null;

                $this->repo->completeWebhookEvent($eventId, 'processed');

                return [
                    'received' => true,
                    'deduplicated' => false,
                    'domain' => 'commerce',
                    'refunded' => $refundedOrder !== null,
                    'orderId' => $refundedOrder['id'] ?? null,
                ];
            }

            $this->repo->completeWebhookEvent($eventId, 'processed');

            return [
                'received' => true,
                'deduplicated' => false,
                'domain' => 'ignored',
                'type' => $eventType,
            ];
        } catch (Throwable $e) {
            $this->repo->completeWebhookEvent($eventId, 'failed', $e->getMessage());
            throw $e;
        }
    }

    public function releaseExpiredReservations(string $tenantId): int
    {
        return $this->repo->releaseExpiredReservations($tenantId);
    }

    public function restoreOrderInventory(string $tenantId, string $orderId): void
    {
        $this->repo->restoreOrderInventory($tenantId, $orderId);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listOrders(string $tenantId, string $userId, bool $isStoreAdmin): array
    {
        return $this->repo->listOrders($tenantId, $isStoreAdmin ? null : $userId);
    }

    /**
     * @return array<string, mixed>
     */
    public function getOrder(string $tenantId, string $orderId, string $userId, bool $isStoreAdmin): array
    {
        $order = $this->repo->findOrder($tenantId, $orderId);
        if ($order === null) {
            throw DomainException::notFound('Order not found.', 'ORDER_NOT_FOUND');
        }
        if (! $isStoreAdmin && (string) ($order['userId'] ?? '') !== $userId) {
            throw DomainException::forbidden('You do not have access to this order.', 'ORDER_FORBIDDEN');
        }

        return $order;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function updateOrderStatus(string $tenantId, string $orderId, string $actorId, string $actorEmail, array $input): array
    {
        $order = $this->repo->findOrder($tenantId, $orderId);
        if ($order === null) {
            throw DomainException::notFound('Order not found.', 'ORDER_NOT_FOUND');
        }

        $updates = [];
        if (isset($input['status'])) {
            $status = (string) $input['status'];
            $updates['status'] = $status;
            if ($status === 'delivered') {
                $updates['is_delivered'] = true;
                $updates['delivered_at'] = Carbon::now();
            }
        }
        if (isset($input['isPaid']) && (bool) $input['isPaid']) {
            $updates['is_paid'] = true;
            $updates['paid_at'] = Carbon::now();
        }
        if (isset($input['isDelivered']) && (bool) $input['isDelivered']) {
            $updates['is_delivered'] = true;
            $updates['delivered_at'] = Carbon::now();
            $updates['status'] = 'delivered';
        }
        if (isset($input['carrier'])) {
            $updates['carrier'] = (string) $input['carrier'];
        }
        if (isset($input['trackingNumber'])) {
            $updates['tracking_number'] = (string) $input['trackingNumber'];
        }

        $updated = $this->repo->updateOrder($tenantId, $orderId, $updates);

        $this->governanceApi->recordAudit(
            $tenantId,
            $actorId,
            $actorEmail,
            'order.updated',
            'order',
            $orderId,
            $updates,
        );

        return $updated;
    }

    /**
     * @return array<string, mixed>
     */
    public function cancelOrder(string $tenantId, string $orderId, string $userId, bool $isStoreAdmin, ?string $reason = null): array
    {
        $order = $this->getOrder($tenantId, $orderId, $userId, $isStoreAdmin);
        if (in_array((string) $order['status'], ['shipped', 'delivered', 'cancelled', 'refunded'], true)) {
            throw DomainException::badRequest("Cannot cancel order in status '{$order['status']}'.", 'ORDER_CANNOT_CANCEL');
        }

        $updated = $this->repo->updateOrder($tenantId, $orderId, [
            'status' => 'cancelled',
            'cancelled_at' => Carbon::now(),
            'cancel_reason' => $reason ?? 'Cancelled by request',
        ]);
        $this->repo->restoreOrderInventory($tenantId, $orderId);

        if (! empty($order['organizationId'])) {
            $this->organizationsApi->refundOrganizationSpend($tenantId, (string) $order['organizationId'], (int) $order['totalOrderCents']);
        }

        return $updated;
    }

    /**
     * @return array<string, mixed>
     */
    public function refundOrder(string $tenantId, string $orderId, string $actorId, string $actorEmail): array
    {
        $order = $this->repo->findOrder($tenantId, $orderId);
        if ($order === null) {
            throw DomainException::notFound('Order not found.', 'ORDER_NOT_FOUND');
        }
        if ((string) $order['status'] === 'refunded') {
            return $order;
        }

        if (! empty($order['paymentIntentId'])) {
            $this->stripe->refundPaymentIntent((string) $order['paymentIntentId']);
        }

        $refunded = $this->repo->markOrderRefundedById($tenantId, $orderId);
        if ($refunded === null) {
            throw DomainException::conflict('Order was already refunded.');
        }

        if (! empty($order['organizationId'])) {
            $this->organizationsApi->refundOrganizationSpend($tenantId, (string) $order['organizationId'], (int) $order['totalOrderCents']);
        }

        $this->governanceApi->recordAudit($tenantId, $actorId, $actorEmail, 'order.refunded', 'order', $orderId);

        return $refunded;
    }
}
