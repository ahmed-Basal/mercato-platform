<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Infrastructure;

use App\Modules\Commerce\Application\CommerceRepositoryPort;
use App\Shared\Kernel\DomainException;
use App\Shared\Kernel\Money;
use App\Shared\Platform\Database\TenantRlsSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PgCommerceRepository implements CommerceRepositoryPort
{
    public function __construct(
        private readonly TenantRlsSession $rls,
    ) {}

    public function getCartForUser(string $tenantId, string $userId): ?array
    {
        return $this->rls->forTenant($tenantId, function () use ($tenantId, $userId): ?array {
            $cart = DB::table('carts')->where('tenant_id', $tenantId)->where('user_id', $userId)->first();

            return $cart !== null ? $this->hydrateCart($tenantId, $cart) : null;
        });
    }

    public function getCartById(string $tenantId, string $cartId): ?array
    {
        return $this->rls->forTenant($tenantId, function () use ($tenantId, $cartId): ?array {
            $cart = DB::table('carts')->where('tenant_id', $tenantId)->where('id', $cartId)->first();

            return $cart !== null ? $this->hydrateCart($tenantId, $cart) : null;
        });
    }

    public function addOrIncrementCartItem(
        string $tenantId,
        string $userId,
        string $productId,
        int $quantity,
        ?string $color,
        ?string $variantId,
    ): array {
        return $this->rls->forTenant($tenantId, function () use ($tenantId, $userId, $productId, $quantity, $color, $variantId): array {
            $product = DB::table('products')->where('tenant_id', $tenantId)->where('id', $productId)->first();
            if ($product === null) {
                throw DomainException::notFound('Product not found in this storefront.', 'PRODUCT_NOT_FOUND');
            }

            $unitPrice = $product->price_after_discount !== null
                ? (float) $product->price_after_discount
                : (float) $product->price;
            $availableStock = (int) $product->quantity;
            $size = null;
            $storage = null;

            if ($variantId !== null && $variantId !== '') {
                $variant = DB::table('product_variants')
                    ->where('tenant_id', $tenantId)
                    ->where('product_id', $productId)
                    ->where('id', $variantId)
                    ->first();
                if ($variant === null) {
                    throw DomainException::notFound('Product variant not found.');
                }
                $availableStock = (int) $variant->quantity;
                if ($variant->price !== null) {
                    $unitPrice = (float) $variant->price;
                }
                $color = $color ?? $variant->color;
                $size = $variant->size;
                $storage = $variant->storage;
            }

            $now = Carbon::now();
            $cart = DB::table('carts')->where('tenant_id', $tenantId)->where('user_id', $userId)->first();
            if ($cart === null) {
                $cartId = (string) Str::ulid();
                DB::table('carts')->insert([
                    'id' => $cartId,
                    'tenant_id' => $tenantId,
                    'user_id' => $userId,
                    'total_cart_price' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $cartId = (string) $cart->id;
            }

            $itemQuery = DB::table('cart_items')
                ->where('tenant_id', $tenantId)
                ->where('cart_id', $cartId)
                ->where('product_id', $productId);
            if ($variantId !== null && $variantId !== '') {
                $itemQuery->where('variant_id', $variantId);
            } else {
                $itemQuery->whereNull('variant_id');
            }
            if ($color !== null) {
                $itemQuery->where('color', $color);
            } else {
                $itemQuery->whereNull('color');
            }

            $existing = $itemQuery->first();
            $nextQty = $existing !== null ? ((int) $existing->quantity + $quantity) : $quantity;
            if ($nextQty > $availableStock) {
                throw DomainException::badRequest("Only {$availableStock} unit(s) available in stock.", 'INSUFFICIENT_STOCK');
            }

            if ($existing !== null) {
                DB::table('cart_items')->where('id', $existing->id)->update([
                    'quantity' => $nextQty,
                    'price' => $unitPrice,
                    'updated_at' => $now,
                ]);
            } else {
                DB::table('cart_items')->insert([
                    'id' => (string) Str::ulid(),
                    'tenant_id' => $tenantId,
                    'cart_id' => $cartId,
                    'product_id' => $productId,
                    'variant_id' => $variantId,
                    'quantity' => $nextQty,
                    'color' => $color,
                    'size' => $size,
                    'storage' => $storage,
                    'price' => $unitPrice,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            return $this->recalculateAndHydrateCart($tenantId, $cartId);
        });
    }

    public function updateCartItemQuantity(string $tenantId, string $userId, string $itemId, int $quantity): array
    {
        return $this->rls->forTenant($tenantId, function () use ($tenantId, $userId, $itemId, $quantity): array {
            $cart = DB::table('carts')->where('tenant_id', $tenantId)->where('user_id', $userId)->first();
            if ($cart === null) {
                throw DomainException::notFound('Cart not found.');
            }
            $item = DB::table('cart_items')
                ->where('tenant_id', $tenantId)
                ->where('cart_id', $cart->id)
                ->where('id', $itemId)
                ->first();
            if ($item === null) {
                throw DomainException::notFound('Cart item not found.');
            }

            $product = DB::table('products')->where('tenant_id', $tenantId)->where('id', $item->product_id)->first();
            if ($product !== null && $quantity > (int) $product->quantity) {
                throw DomainException::badRequest("Only {$product->quantity} units in stock.", 'INSUFFICIENT_STOCK');
            }

            DB::table('cart_items')->where('id', $itemId)->update(['quantity' => $quantity, 'updated_at' => Carbon::now()]);

            return $this->recalculateAndHydrateCart($tenantId, (string) $cart->id);
        });
    }

    public function removeCartItem(string $tenantId, string $userId, string $itemId): array
    {
        return $this->rls->forTenant($tenantId, function () use ($tenantId, $userId, $itemId): array {
            $cart = DB::table('carts')->where('tenant_id', $tenantId)->where('user_id', $userId)->first();
            if ($cart === null) {
                throw DomainException::notFound('Cart not found.');
            }
            DB::table('cart_items')
                ->where('tenant_id', $tenantId)
                ->where('cart_id', $cart->id)
                ->where('id', $itemId)
                ->delete();

            return $this->recalculateAndHydrateCart($tenantId, (string) $cart->id);
        });
    }

    public function clearCart(string $tenantId, string $userId): void
    {
        $this->rls->forTenant($tenantId, static function () use ($tenantId, $userId): void {
            $cart = DB::table('carts')->where('tenant_id', $tenantId)->where('user_id', $userId)->first();
            if ($cart !== null) {
                DB::table('cart_items')->where('tenant_id', $tenantId)->where('cart_id', $cart->id)->delete();
                DB::table('carts')->where('id', $cart->id)->update([
                    'coupon_id' => null,
                    'total_cart_price' => 0,
                    'total_price_after_discount' => null,
                    'updated_at' => Carbon::now(),
                ]);
            }
        });
    }

    public function findCouponByName(string $tenantId, string $name): ?array
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId, $name): ?array {
            $row = DB::table('coupons')
                ->where('tenant_id', $tenantId)
                ->whereRaw('UPPER(name) = ?', [strtoupper($name)])
                ->first();

            return $row !== null ? self::mapCoupon($row) : null;
        });
    }

    public function countUserCouponRedemptions(string $tenantId, string $couponId, string $userId): int
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId, $couponId, $userId): int {
            return (int) DB::table('coupon_redemptions')
                ->where('tenant_id', $tenantId)
                ->where('coupon_id', $couponId)
                ->where('user_id', $userId)
                ->count();
        });
    }

    public function attachCouponToCart(string $tenantId, string $userId, string $couponId, float $totalAfterDiscount): array
    {
        return $this->rls->forTenant($tenantId, function () use ($tenantId, $userId, $couponId, $totalAfterDiscount): array {
            $cart = DB::table('carts')->where('tenant_id', $tenantId)->where('user_id', $userId)->first();
            if ($cart === null) {
                throw DomainException::notFound('Cart not found.');
            }
            DB::table('carts')->where('id', $cart->id)->update([
                'coupon_id' => $couponId,
                'total_price_after_discount' => $totalAfterDiscount,
                'updated_at' => Carbon::now(),
            ]);

            $fresh = DB::table('carts')->where('id', $cart->id)->first();
            if ($fresh === null) {
                throw DomainException::notFound('Cart not found.');
            }

            return $this->hydrateCart($tenantId, $fresh);
        });
    }

    public function listCoupons(string $tenantId): array
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId): array {
            $rows = DB::table('coupons')->where('tenant_id', $tenantId)->orderByDesc('created_at')->get();

            return array_values(array_map([self::class, 'mapCoupon'], $rows->all()));
        });
    }

    public function createCoupon(string $tenantId, array $data): array
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId, $data): array {
            $now = Carbon::now();
            $id = (string) Str::ulid();
            DB::table('coupons')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'name' => (string) $data['name'],
                'expire' => Carbon::parse((string) $data['expire']),
                'discount' => (float) $data['discount'],
                'discount_type' => (string) $data['discountType'],
                'max_uses' => $data['maxUses'],
                'used_count' => 0,
                'per_user_limit' => $data['perUserLimit'],
                'min_order_amount' => $data['minOrderAmount'],
                'max_discount_amount' => $data['maxDiscountAmount'],
                'is_active' => (bool) $data['isActive'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $row = DB::table('coupons')->where('id', $id)->first();
            if ($row === null) {
                throw DomainException::badRequest('Coupon creation failed.');
            }

            return self::mapCoupon($row);
        });
    }

    public function updateCoupon(string $tenantId, string $id, array $updates): array
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId, $id, $updates): array {
            $payload = ['updated_at' => Carbon::now()];
            $map = [
                'name' => 'name',
                'expire' => 'expire',
                'discount' => 'discount',
                'discountType' => 'discount_type',
                'maxUses' => 'max_uses',
                'perUserLimit' => 'per_user_limit',
                'minOrderAmount' => 'min_order_amount',
                'maxDiscountAmount' => 'max_discount_amount',
                'isActive' => 'is_active',
            ];
            foreach ($map as $k => $col) {
                if (array_key_exists($k, $updates)) {
                    $payload[$col] = $k === 'expire' ? Carbon::parse((string) $updates[$k]) : $updates[$k];
                }
            }
            DB::table('coupons')->where('tenant_id', $tenantId)->where('id', $id)->update($payload);
            $row = DB::table('coupons')->where('tenant_id', $tenantId)->where('id', $id)->first();
            if ($row === null) {
                throw DomainException::notFound('Coupon not found.');
            }

            return self::mapCoupon($row);
        });
    }

    public function deleteCoupon(string $tenantId, string $id): void
    {
        $this->rls->forTenant($tenantId, static function () use ($tenantId, $id): void {
            DB::table('coupons')->where('tenant_id', $tenantId)->where('id', $id)->delete();
        });
    }

    public function listWishlist(string $tenantId, string $userId): array
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId, $userId): array {
            $rows = DB::table('wishlist_items as w')
                ->join('products as p', 'p.id', '=', 'w.product_id')
                ->where('w.tenant_id', $tenantId)
                ->where('w.user_id', $userId)
                ->select(['p.*'])
                ->get();

            return array_values(array_map(static fn (\stdClass $p): array => [
                'id' => (string) $p->id,
                'title' => (string) $p->title,
                'slug' => (string) $p->slug,
                'price' => (float) $p->price,
                'priceAfterDiscount' => $p->price_after_discount !== null ? (float) $p->price_after_discount : null,
                'imageCover' => (string) $p->image_cover,
                'quantity' => (int) $p->quantity,
                'ratingsAverage' => (float) ($p->ratings_average ?? 0),
                'ratingsQuantity' => (int) $p->ratings_quantity,
            ], $rows->all()));
        });
    }

    public function addToWishlist(string $tenantId, string $userId, string $productId): array
    {
        $this->rls->forTenant($tenantId, static function () use ($tenantId, $userId, $productId): void {
            $exists = DB::table('products')->where('tenant_id', $tenantId)->where('id', $productId)->exists();
            if (! $exists) {
                throw DomainException::notFound('Product not found in this storefront.');
            }
            $now = Carbon::now();
            DB::table('wishlist_items')->insertOrIgnore([
                'id' => (string) Str::ulid(),
                'tenant_id' => $tenantId,
                'user_id' => $userId,
                'product_id' => $productId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });

        return $this->listWishlist($tenantId, $userId);
    }

    public function removeFromWishlist(string $tenantId, string $userId, string $productId): array
    {
        $this->rls->forTenant($tenantId, static function () use ($tenantId, $userId, $productId): void {
            DB::table('wishlist_items')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->where('product_id', $productId)
                ->delete();
        });

        return $this->listWishlist($tenantId, $userId);
    }

    public function createOrderFromCartAtomic(string $tenantId, string $cartId, array $orderData): array
    {
        return $this->rls->forTenant($tenantId, function () use ($tenantId, $cartId, $orderData): array {
            $items = DB::table('cart_items')
                ->where('tenant_id', $tenantId)
                ->where('cart_id', $cartId)
                ->get();
            if ($items->isEmpty()) {
                throw DomainException::badRequest('Cart has no items.', 'EMPTY_CART');
            }

            $now = Carbon::now();
            $orderId = (string) Str::ulid();
            $orderNumber = 'MC-' . date('Y') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

            // Lock and atomically deduct stock using SELECT ... FOR UPDATE (prevents race-condition overselling)
            $hydratedItems = [];
            foreach ($items as $item) {
                $product = DB::table('products')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $item->product_id)
                    ->lockForUpdate()
                    ->first();
                if ($product === null || (int) $product->quantity < (int) $item->quantity) {
                    throw DomainException::conflict('Insufficient stock for ' . ($product->title ?? 'product') . '.', 'INSUFFICIENT_STOCK');
                }

                DB::table('products')->where('id', $product->id)->update([
                    'quantity' => (int) $product->quantity - (int) $item->quantity,
                    'sold' => (int) $product->sold + (int) $item->quantity,
                    'updated_at' => $now,
                ]);

                if ($item->variant_id !== null) {
                    $variant = DB::table('product_variants')
                        ->where('tenant_id', $tenantId)
                        ->where('id', $item->variant_id)
                        ->lockForUpdate()
                        ->first();
                    if ($variant !== null) {
                        if ((int) $variant->quantity < (int) $item->quantity) {
                            throw DomainException::conflict('Insufficient variant stock.', 'INSUFFICIENT_STOCK');
                        }
                        DB::table('product_variants')->where('id', $variant->id)->update([
                            'quantity' => (int) $variant->quantity - (int) $item->quantity,
                            'updated_at' => $now,
                        ]);
                    }
                }

                $hydratedItems[] = [
                    'id' => (string) Str::ulid(),
                    'tenant_id' => $tenantId,
                    'order_id' => $orderId,
                    'product_id' => $product->id,
                    'variant_id' => $item->variant_id,
                    'product_title' => (string) $product->title,
                    'product_image' => (string) $product->image_cover,
                    'quantity' => (int) $item->quantity,
                    'color' => $item->color,
                    'size' => $item->size,
                    'storage' => $item->storage,
                    'price' => (float) $item->price,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            DB::table('orders')->insert([
                'id' => $orderId,
                'tenant_id' => $tenantId,
                'order_number' => $orderNumber,
                'user_id' => $orderData['userId'],
                'organization_id' => $orderData['organizationId'] ?? null,
                'po_number' => $orderData['poNumber'] ?? null,
                'approval_status' => (string) ($orderData['approvalStatus'] ?? 'not_required'),
                'customer_name' => $orderData['customerName'] ?? null,
                'customer_email' => $orderData['customerEmail'] ?? null,
                'shipping_details' => $orderData['shippingDetails'] ?? null,
                'shipping_phone' => $orderData['shippingPhone'] ?? null,
                'shipping_city' => $orderData['shippingCity'] ?? null,
                'shipping_postal_code' => $orderData['shippingPostalCode'] ?? null,
                'tax_price' => (float) ($orderData['taxPrice'] ?? 0),
                'shipping_price' => (float) ($orderData['shippingPrice'] ?? 0),
                'discount_amount' => (float) ($orderData['discountAmount'] ?? 0),
                'total_order_price' => (float) $orderData['totalOrderPrice'],
                'total_order_cents' => (int) $orderData['totalOrderCents'],
                'currency' => (string) ($orderData['currency'] ?? 'USD'),
                'coupon_id' => $orderData['couponId'] ?? null,
                'payment_method_type' => (string) ($orderData['paymentMethodType'] ?? 'cash'),
                'status' => ($orderData['approvalStatus'] ?? 'not_required') === 'pending_approval' ? 'pending' : 'confirmed',
                'is_paid' => false,
                'is_delivered' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('order_items')->insert($hydratedItems);

            if (! empty($orderData['couponId'])) {
                DB::table('coupons')->where('tenant_id', $tenantId)->where('id', $orderData['couponId'])->increment('used_count');
                DB::table('coupon_redemptions')->insert([
                    'id' => (string) Str::ulid(),
                    'tenant_id' => $tenantId,
                    'coupon_id' => $orderData['couponId'],
                    'user_id' => $orderData['userId'],
                    'order_id' => $orderId,
                    'created_at' => $now,
                ]);
            }

            // Clear cart cleanly
            DB::table('cart_items')->where('tenant_id', $tenantId)->where('cart_id', $cartId)->delete();
            DB::table('carts')->where('id', $cartId)->update([
                'coupon_id' => null,
                'total_cart_price' => 0,
                'total_price_after_discount' => null,
                'updated_at' => $now,
            ]);

            $order = DB::table('orders')->where('tenant_id', $tenantId)->where('id', $orderId)->first();
            if ($order === null) {
                throw DomainException::badRequest('Order creation failed.');
            }

            return $this->hydrateOrder($tenantId, $order);
        });
    }

    public function createInventoryReservationsAtomic(string $tenantId, string $cartId, int $ttlMinutes): array
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId, $cartId, $ttlMinutes): array {
            $items = DB::table('cart_items')->where('tenant_id', $tenantId)->where('cart_id', $cartId)->get();
            if ($items->isEmpty()) {
                throw DomainException::badRequest('Cart is empty.', 'EMPTY_CART');
            }

            $now = Carbon::now();
            $expiresAt = $now->copy()->addMinutes($ttlMinutes);
            $ids = [];

            foreach ($items as $item) {
                $product = DB::table('products')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $item->product_id)
                    ->lockForUpdate()
                    ->first();
                if ($product === null || (int) $product->quantity < (int) $item->quantity) {
                    throw DomainException::conflict('Insufficient stock to reserve checkout inventory.', 'INSUFFICIENT_STOCK');
                }

                DB::table('products')->where('id', $product->id)->decrement('quantity', (int) $item->quantity);

                if ($item->variant_id !== null) {
                    $variant = DB::table('product_variants')
                        ->where('tenant_id', $tenantId)
                        ->where('id', $item->variant_id)
                        ->lockForUpdate()
                        ->first();
                    if ($variant !== null) {
                        if ((int) $variant->quantity < (int) $item->quantity) {
                            throw DomainException::conflict('Insufficient variant stock for reservation.', 'INSUFFICIENT_STOCK');
                        }
                        DB::table('product_variants')->where('id', $variant->id)->decrement('quantity', (int) $item->quantity);
                    }
                }

                $resId = (string) Str::ulid();
                DB::table('inventory_reservations')->insert([
                    'id' => $resId,
                    'tenant_id' => $tenantId,
                    'cart_id' => $cartId,
                    'product_id' => $item->product_id,
                    'variant_id' => $item->variant_id,
                    'quantity' => (int) $item->quantity,
                    'status' => 'active',
                    'expires_at' => $expiresAt,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $ids[] = $resId;
            }

            return $ids;
        });
    }

    /**
     * @param  list<string>  $reservationIds
     */
    public function attachStripeSessionToReservations(string $tenantId, array $reservationIds, string $stripeSessionId): void
    {
        if ($reservationIds === []) {
            return;
        }
        $this->rls->forTenant($tenantId, static function () use ($tenantId, $reservationIds, $stripeSessionId): void {
            DB::table('inventory_reservations')
                ->where('tenant_id', $tenantId)
                ->whereIn('id', $reservationIds)
                ->update(['stripe_session_id' => $stripeSessionId, 'updated_at' => Carbon::now()]);
        });
    }

    /**
     * @param  list<string>  $reservationIds
     */
    public function releaseReservationsByIds(string $tenantId, array $reservationIds): int
    {
        if ($reservationIds === []) {
            return 0;
        }

        return $this->rls->forTenant($tenantId, static function () use ($tenantId, $reservationIds): int {
            $rows = DB::table('inventory_reservations')
                ->where('tenant_id', $tenantId)
                ->whereIn('id', $reservationIds)
                ->where('status', 'active')
                ->lockForUpdate()
                ->get();

            foreach ($rows as $r) {
                DB::table('products')->where('id', $r->product_id)->increment('quantity', (int) $r->quantity);
                if ($r->variant_id !== null) {
                    DB::table('product_variants')->where('id', $r->variant_id)->increment('quantity', (int) $r->quantity);
                }
                DB::table('inventory_reservations')->where('id', $r->id)->update(['status' => 'released', 'updated_at' => Carbon::now()]);
            }

            return $rows->count();
        });
    }

    public function releaseReservationsByStripeSession(string $stripeSessionId): int
    {
        return $this->rls->asControlPlane(static function () use ($stripeSessionId): int {
            $rows = DB::table('inventory_reservations')
                ->where('stripe_session_id', $stripeSessionId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->get();

            foreach ($rows as $r) {
                DB::table('products')->where('id', $r->product_id)->increment('quantity', (int) $r->quantity);
                if ($r->variant_id !== null) {
                    DB::table('product_variants')->where('id', $r->variant_id)->increment('quantity', (int) $r->quantity);
                }
                DB::table('inventory_reservations')->where('id', $r->id)->update(['status' => 'expired', 'updated_at' => Carbon::now()]);
            }

            return $rows->count();
        });
    }

    public function releaseExpiredReservations(string $tenantId): int
    {
        return $this->rls->forTenant($tenantId, static function () use ($tenantId): int {
            $rows = DB::table('inventory_reservations')
                ->where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->where('expires_at', '<', Carbon::now())
                ->lockForUpdate()
                ->get();

            foreach ($rows as $r) {
                DB::table('products')->where('id', $r->product_id)->increment('quantity', (int) $r->quantity);
                if ($r->variant_id !== null) {
                    DB::table('product_variants')->where('id', $r->variant_id)->increment('quantity', (int) $r->quantity);
                }
                DB::table('inventory_reservations')->where('id', $r->id)->update(['status' => 'expired', 'updated_at' => Carbon::now()]);
            }

            return $rows->count();
        });
    }

    public function fulfillStripePaymentSession(string $tenantId, string $cartId, array $sessionData): array
    {
        return $this->rls->forTenant($tenantId, function () use ($tenantId, $cartId, $sessionData): array {
            $stripeSessionId = (string) ($sessionData['stripeSessionId'] ?? '');
            if ($stripeSessionId !== '') {
                $existingOrder = DB::table('orders')
                    ->where('tenant_id', $tenantId)
                    ->where('stripe_session_id', $stripeSessionId)
                    ->first();
                if ($existingOrder !== null) {
                    return $this->hydrateOrder($tenantId, $existingOrder);
                }
            }

            $cart = DB::table('carts')->where('tenant_id', $tenantId)->where('id', $cartId)->first();
            if ($cart === null) {
                throw DomainException::notFound('Cart not found for Stripe session fulfillment.');
            }
            $user = DB::table('users')->where('id', $cart->user_id)->first();
            $items = DB::table('cart_items')->where('tenant_id', $tenantId)->where('cart_id', $cartId)->get();
            if ($items->isEmpty()) {
                throw DomainException::badRequest('Cart is empty during Stripe fulfillment.');
            }

            $now = Carbon::now();
            $activeReservations = $stripeSessionId !== ''
                ? DB::table('inventory_reservations')
                    ->where('tenant_id', $tenantId)
                    ->where('stripe_session_id', $stripeSessionId)
                    ->where('status', 'active')
                    ->get()
                : collect();

            $hasPreReserved = $activeReservations->isNotEmpty();

            $orderId = (string) Str::ulid();
            $orderNumber = 'MC-' . date('Y') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
            $orderItems = [];
            $computedTotalCents = 0;

            foreach ($items as $item) {
                $product = DB::table('products')->where('tenant_id', $tenantId)->where('id', $item->product_id)->lockForUpdate()->first();
                if ($product === null) {
                    continue;
                }

                if ($hasPreReserved) {
                    // Inventory was already decremented at reservation time — only increment sold count
                    DB::table('products')->where('id', $product->id)->increment('sold', (int) $item->quantity);
                } else {
                    if ((int) $product->quantity < (int) $item->quantity) {
                        throw DomainException::conflict('Insufficient stock during webhook fulfillment.');
                    }
                    DB::table('products')->where('id', $product->id)->update([
                        'quantity' => (int) $product->quantity - (int) $item->quantity,
                        'sold' => (int) $product->sold + (int) $item->quantity,
                        'updated_at' => $now,
                    ]);
                }

                $computedTotalCents += Money::fromDollars((float) $item->price)->multiply((int) $item->quantity)->cents;

                $orderItems[] = [
                    'id' => (string) Str::ulid(),
                    'tenant_id' => $tenantId,
                    'order_id' => $orderId,
                    'product_id' => $product->id,
                    'variant_id' => $item->variant_id,
                    'product_title' => (string) $product->title,
                    'product_image' => (string) $product->image_cover,
                    'quantity' => (int) $item->quantity,
                    'color' => $item->color,
                    'size' => $item->size,
                    'storage' => $item->storage,
                    'price' => (float) $item->price,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($hasPreReserved) {
                DB::table('inventory_reservations')
                    ->where('tenant_id', $tenantId)
                    ->where('stripe_session_id', $stripeSessionId)
                    ->update(['status' => 'committed', 'updated_at' => $now]);
            }

            $totalCents = isset($sessionData['amountTotalCents'])
                ? (int) $sessionData['amountTotalCents']
                : $computedTotalCents;

            $shipping = is_array($sessionData['shipping'] ?? null) ? $sessionData['shipping'] : [];

            DB::table('orders')->insert([
                'id' => $orderId,
                'tenant_id' => $tenantId,
                'order_number' => $orderNumber,
                'user_id' => $cart->user_id,
                'customer_name' => $user !== null ? (string) $user->name : null,
                'customer_email' => $user !== null ? (string) $user->email : null,
                'shipping_details' => $shipping['details'] ?? null,
                'shipping_phone' => $shipping['phone'] ?? null,
                'shipping_city' => $shipping['city'] ?? null,
                'shipping_postal_code' => $shipping['postalCode'] ?? null,
                'total_order_price' => (new Money($totalCents))->toDollars(),
                'total_order_cents' => $totalCents,
                'currency' => (string) ($sessionData['currency'] ?? 'USD'),
                'coupon_id' => $cart->coupon_id,
                'payment_method_type' => 'card',
                'status' => 'confirmed',
                'stripe_session_id' => $stripeSessionId !== '' ? $stripeSessionId : null,
                'payment_intent_id' => $sessionData['paymentIntentId'] ?? null,
                'is_paid' => true,
                'paid_at' => $now,
                'is_delivered' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('order_items')->insert($orderItems);

            // Clear cart
            DB::table('cart_items')->where('tenant_id', $tenantId)->where('cart_id', $cartId)->delete();
            DB::table('carts')->where('id', $cartId)->update([
                'coupon_id' => null,
                'total_cart_price' => 0,
                'total_price_after_discount' => null,
                'updated_at' => $now,
            ]);

            $fresh = DB::table('orders')->where('id', $orderId)->first();
            if ($fresh === null) {
                throw DomainException::badRequest('Could not hydrate Stripe order.');
            }

            return $this->hydrateOrder($tenantId, $fresh);
        });
    }

    public function markOrderRefundedByPaymentIntent(string $paymentIntentId): ?array
    {
        return $this->rls->asControlPlane(function () use ($paymentIntentId): ?array {
            $order = DB::table('orders')
                ->where('payment_intent_id', $paymentIntentId)
                ->lockForUpdate()
                ->first();
            if ($order === null || (string) $order->status === 'refunded') {
                return null;
            }

            $now = Carbon::now();
            $affected = DB::table('orders')
                ->where('id', $order->id)
                ->where('status', '!=', 'refunded')
                ->update([
                    'status' => 'refunded',
                    'refunded_at' => $now,
                    'updated_at' => $now,
                ]);

            if ($affected === 0) {
                return null;
            }

            $items = DB::table('order_items')->where('order_id', $order->id)->get();
            foreach ($items as $item) {
                if ($item->product_id !== null) {
                    DB::table('products')->where('id', $item->product_id)->increment('quantity', (int) $item->quantity);
                    DB::statement('UPDATE products SET sold = GREATEST(0, sold - ?) WHERE id = ?', [(int) $item->quantity, $item->product_id]);
                }
                if ($item->variant_id !== null) {
                    DB::table('product_variants')->where('id', $item->variant_id)->increment('quantity', (int) $item->quantity);
                }
            }

            $fresh = DB::table('orders')->where('id', $order->id)->first();

            return $fresh !== null ? $this->hydrateOrder((string) $fresh->tenant_id, $fresh) : null;
        });
    }

    public function markOrderRefundedById(string $tenantId, string $orderId): ?array
    {
        return $this->rls->forTenant($tenantId, function () use ($tenantId, $orderId): ?array {
            $now = Carbon::now();
            $affected = DB::table('orders')
                ->where('tenant_id', $tenantId)
                ->where('id', $orderId)
                ->where('status', '!=', 'refunded')
                ->update(['status' => 'refunded', 'refunded_at' => $now, 'updated_at' => $now]);

            if ($affected === 0) {
                return null;
            }

            $items = DB::table('order_items')->where('tenant_id', $tenantId)->where('order_id', $orderId)->get();
            foreach ($items as $item) {
                if ($item->product_id !== null) {
                    DB::table('products')->where('id', $item->product_id)->increment('quantity', (int) $item->quantity);
                    DB::statement('UPDATE products SET sold = GREATEST(0, sold - ?) WHERE id = ?', [(int) $item->quantity, $item->product_id]);
                }
                if ($item->variant_id !== null) {
                    DB::table('product_variants')->where('id', $item->variant_id)->increment('quantity', (int) $item->quantity);
                }
            }

            $fresh = DB::table('orders')->where('tenant_id', $tenantId)->where('id', $orderId)->first();

            return $fresh !== null ? $this->hydrateOrder($tenantId, $fresh) : null;
        });
    }

    public function restoreOrderInventory(string $tenantId, string $orderId): void
    {
        $this->rls->forTenant($tenantId, static function () use ($tenantId, $orderId): void {
            $items = DB::table('order_items')->where('tenant_id', $tenantId)->where('order_id', $orderId)->get();
            foreach ($items as $item) {
                if ($item->product_id !== null) {
                    DB::table('products')->where('id', $item->product_id)->increment('quantity', (int) $item->quantity);
                    DB::statement('UPDATE products SET sold = GREATEST(0, sold - ?) WHERE id = ?', [(int) $item->quantity, $item->product_id]);
                }
                if ($item->variant_id !== null) {
                    DB::table('product_variants')->where('id', $item->variant_id)->increment('quantity', (int) $item->quantity);
                }
            }
        });
    }

    public function listOrders(string $tenantId, ?string $onlyForUserId = null): array
    {
        return $this->rls->forTenant($tenantId, function () use ($tenantId, $onlyForUserId): array {
            $q = DB::table('orders')->where('tenant_id', $tenantId)->orderByDesc('created_at');
            if ($onlyForUserId !== null) {
                $q->where('user_id', $onlyForUserId);
            }

            return array_values(array_map(fn (\stdClass $o): array => $this->hydrateOrder($tenantId, $o), $q->get()->all()));
        });
    }

    public function findOrder(string $tenantId, string $orderId): ?array
    {
        return $this->rls->forTenant($tenantId, function () use ($tenantId, $orderId): ?array {
            $o = DB::table('orders')->where('tenant_id', $tenantId)->where('id', $orderId)->first();

            return $o !== null ? $this->hydrateOrder($tenantId, $o) : null;
        });
    }

    public function updateOrder(string $tenantId, string $orderId, array $updates): array
    {
        return $this->rls->forTenant($tenantId, function () use ($tenantId, $orderId, $updates): array {
            DB::table('orders')->where('tenant_id', $tenantId)->where('id', $orderId)->update([
                ...$updates,
                'updated_at' => Carbon::now(),
            ]);
            $o = DB::table('orders')->where('tenant_id', $tenantId)->where('id', $orderId)->first();
            if ($o === null) {
                throw DomainException::notFound('Order not found.');
            }

            return $this->hydrateOrder($tenantId, $o);
        });
    }

    public function claimWebhookEvent(string $eventId, string $type, ?string $tenantId = null): bool
    {
        return $this->rls->asControlPlane(static function () use ($eventId, $type, $tenantId): bool {
            $inserted = DB::table('stripe_webhook_events')->insertOrIgnore([
                'id' => (string) Str::ulid(),
                'event_id' => $eventId,
                'type' => $type,
                'tenant_id' => $tenantId,
                'status' => 'processing',
                'created_at' => Carbon::now(),
            ]);

            return $inserted > 0;
        });
    }

    public function completeWebhookEvent(string $eventId, string $status, ?string $errorMessage = null): void
    {
        $this->rls->asControlPlane(static function () use ($eventId, $status, $errorMessage): void {
            DB::table('stripe_webhook_events')->where('event_id', $eventId)->update([
                'status' => $status,
                'error_message' => $errorMessage,
                'processed_at' => Carbon::now(),
            ]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function recalculateAndHydrateCart(string $tenantId, string $cartId): array
    {
        $items = DB::table('cart_items')->where('tenant_id', $tenantId)->where('cart_id', $cartId)->get();
        $totalCents = 0;
        foreach ($items as $it) {
            $totalCents += Money::fromDollars((float) $it->price)->multiply((int) $it->quantity)->cents;
        }
        $total = (new Money($totalCents))->toDollars();

        DB::table('carts')->where('id', $cartId)->update([
            'total_cart_price' => $total,
            'total_price_after_discount' => null,
            'coupon_id' => null,
            'updated_at' => Carbon::now(),
        ]);

        $cart = DB::table('carts')->where('id', $cartId)->first();
        if ($cart === null) {
            throw DomainException::notFound('Cart not found.');
        }

        return $this->hydrateCart($tenantId, $cart);
    }

    /**
     * @return array<string, mixed>
     */
    private function hydrateCart(string $tenantId, \stdClass $cart): array
    {
        $items = DB::table('cart_items as ci')
            ->join('products as p', 'p.id', '=', 'ci.product_id')
            ->where('ci.tenant_id', $tenantId)
            ->where('ci.cart_id', $cart->id)
            ->select(['ci.*', 'p.title as product_title', 'p.image_cover as product_image', 'p.quantity as product_stock'])
            ->get();

        $totalQty = 0;
        $mappedItems = [];
        foreach ($items as $it) {
            $totalQty += (int) $it->quantity;
            $mappedItems[] = [
                'id' => (string) $it->id,
                'productId' => (string) $it->product_id,
                'variantId' => $it->variant_id,
                'title' => (string) $it->product_title,
                'imageCover' => (string) $it->product_image,
                'stock' => (int) $it->product_stock,
                'quantity' => (int) $it->quantity,
                'color' => $it->color,
                'size' => $it->size,
                'storage' => $it->storage,
                'price' => (float) $it->price,
            ];
        }

        return [
            'id' => (string) $cart->id,
            'userId' => (string) $cart->user_id,
            'couponId' => $cart->coupon_id,
            'totalCartPrice' => (float) $cart->total_cart_price,
            'totalPriceAfterDiscount' => $cart->total_price_after_discount !== null ? (float) $cart->total_price_after_discount : null,
            'numOfCartItems' => $totalQty,
            'cartItems' => $mappedItems,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function hydrateOrder(string $tenantId, \stdClass $o): array
    {
        $items = DB::table('order_items')->where('tenant_id', $tenantId)->where('order_id', $o->id)->get();

        return [
            'id' => (string) $o->id,
            'tenantId' => (string) $o->tenant_id,
            'orderNumber' => (string) $o->order_number,
            'userId' => $o->user_id,
            'organizationId' => $o->organization_id,
            'poNumber' => $o->po_number,
            'approvalStatus' => (string) $o->approval_status,
            'approvedById' => $o->approved_by_id,
            'approvedAt' => $o->approved_at,
            'customerName' => $o->customer_name,
            'customerEmail' => $o->customer_email,
            'shippingAddress' => [
                'details' => $o->shipping_details,
                'phone' => $o->shipping_phone,
                'city' => $o->shipping_city,
                'postalCode' => $o->shipping_postal_code,
            ],
            'taxPrice' => (float) $o->tax_price,
            'shippingPrice' => (float) $o->shipping_price,
            'discountAmount' => (float) $o->discount_amount,
            'totalOrderPrice' => (float) $o->total_order_price,
            'totalOrderCents' => (int) $o->total_order_cents,
            'currency' => (string) $o->currency,
            'paymentMethodType' => (string) $o->payment_method_type,
            'status' => (string) $o->status,
            'stripeSessionId' => $o->stripe_session_id,
            'paymentIntentId' => $o->payment_intent_id,
            'carrier' => $o->carrier,
            'trackingNumber' => $o->tracking_number,
            'isPaid' => (bool) $o->is_paid,
            'paidAt' => $o->paid_at,
            'isDelivered' => (bool) $o->is_delivered,
            'deliveredAt' => $o->delivered_at,
            'cancelledAt' => $o->cancelled_at,
            'cancelReason' => $o->cancel_reason,
            'refundedAt' => $o->refunded_at,
            'createdAt' => $o->created_at,
            'orderItems' => array_map(static fn (\stdClass $it): array => [
                'id' => (string) $it->id,
                'productId' => $it->product_id,
                'variantId' => $it->variant_id,
                'productTitle' => (string) $it->product_title,
                'productImage' => $it->product_image,
                'quantity' => (int) $it->quantity,
                'color' => $it->color,
                'size' => $it->size,
                'storage' => $it->storage,
                'price' => (float) $it->price,
            ], $items->all()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function mapCoupon(\stdClass $row): array
    {
        return [
            'id' => (string) $row->id,
            'name' => (string) $row->name,
            'expire' => $row->expire,
            'discount' => (float) $row->discount,
            'discountType' => (string) $row->discount_type,
            'maxUses' => $row->max_uses !== null ? (int) $row->max_uses : null,
            'usedCount' => (int) $row->used_count,
            'perUserLimit' => $row->per_user_limit !== null ? (int) $row->per_user_limit : null,
            'minOrderAmount' => $row->min_order_amount !== null ? (float) $row->min_order_amount : null,
            'maxDiscountAmount' => $row->max_discount_amount !== null ? (float) $row->max_discount_amount : null,
            'isActive' => (bool) $row->is_active,
            'createdAt' => $row->created_at,
        ];
    }
}
