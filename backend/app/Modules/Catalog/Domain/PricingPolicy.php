<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain;

use App\Shared\Kernel\DomainException;

final class PricingPolicy
{
    public static function assertValidPrices(float $price, ?float $priceAfterDiscount): void
    {
        if ($price <= 0) {
            throw DomainException::badRequest('Product price must be greater than zero.', 'INVALID_PRICE');
        }
        if ($priceAfterDiscount !== null && ($priceAfterDiscount < 0 || $priceAfterDiscount >= $price)) {
            throw DomainException::badRequest('Discount price must be less than regular price.', 'INVALID_DISCOUNT_PRICE');
        }
    }

    public static function assertValidRating(float $ratings): void
    {
        if ($ratings < 1.0 || $ratings > 5.0) {
            throw DomainException::badRequest('Rating must be between 1 and 5.', 'INVALID_RATING');
        }
    }
}
