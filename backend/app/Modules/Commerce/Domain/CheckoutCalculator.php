<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Domain;

use App\Shared\Kernel\DomainException;
use App\Shared\Kernel\Money;

final class CheckoutCalculator
{
    /**
     * @param  array{discountType: string, discount: float, minOrderAmount: ?float, maxDiscountAmount: ?float, maxUses: ?int, usedCount: int, perUserLimit: ?int, isActive: bool, isExpired: bool}  $coupon
     */
    public static function calculateCouponDiscount(Money $subtotal, array $coupon, int $userRedemptionCount): Money
    {
        if (! $coupon['isActive'] || $coupon['isExpired']) {
            throw DomainException::badRequest('Coupon is inactive or expired.', 'COUPON_INVALID');
        }
        if ($coupon['maxUses'] !== null && $coupon['usedCount'] >= $coupon['maxUses']) {
            throw DomainException::badRequest('Coupon has reached its maximum global usage limit.', 'COUPON_EXHAUSTED');
        }
        if ($coupon['perUserLimit'] !== null && $userRedemptionCount >= $coupon['perUserLimit']) {
            throw DomainException::badRequest('You have already used this coupon the maximum number of times.', 'COUPON_USER_LIMIT');
        }
        if ($coupon['minOrderAmount'] !== null && $subtotal->cents < Money::fromDollars($coupon['minOrderAmount'], $subtotal->currency)->cents) {
            throw DomainException::badRequest("Minimum order amount of \${$coupon['minOrderAmount']} required for this coupon.", 'COUPON_MIN_ORDER');
        }

        $discount = $coupon['discountType'] === 'fixed'
            ? Money::fromDollars($coupon['discount'], $subtotal->currency)
            : $subtotal->percentage($coupon['discount']);

        if ($coupon['maxDiscountAmount'] !== null) {
            $cap = Money::fromDollars($coupon['maxDiscountAmount'], $subtotal->currency);
            $discount = $discount->min($cap);
        }

        return $discount->min($subtotal);
    }

    /**
     * @return array{subtotalCents: int, discountCents: int, shippingCents: int, taxCents: int, totalCents: int}
     */
    public static function computeOrderTotals(
        int $subtotalCents,
        int $discountCents,
        int $shippingFeeCents,
        int $freeShippingThresholdCents,
        float $taxRate,
        string $currency = 'USD',
    ): array {
        $subtotal = new Money($subtotalCents, $currency);
        $discount = (new Money(min($subtotalCents, max(0, $discountCents)), $currency));
        $afterDiscount = $subtotal->subtract($discount);

        $shipping = $afterDiscount->cents >= $freeShippingThresholdCents || $afterDiscount->cents === 0
            ? Money::zero($currency)
            : new Money($shippingFeeCents, $currency);

        $tax = $taxRate > 0 ? $afterDiscount->percentage($taxRate * 100) : Money::zero($currency);
        $total = $afterDiscount->add($shipping)->add($tax);

        return [
            'subtotalCents' => $subtotal->cents,
            'discountCents' => $discount->cents,
            'shippingCents' => $shipping->cents,
            'taxCents' => $tax->cents,
            'totalCents' => $total->cents,
        ];
    }
}
