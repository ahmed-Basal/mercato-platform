<?php

declare(strict_types=1);

use App\Shared\Kernel\Money;

it('performs exact integer-cent arithmetic without floating-point drift', function (): void {
    $a = Money::fromDollars(19.99);
    $b = Money::fromDollars(0.01);

    expect($a->cents)->toBe(1999)
        ->and($a->add($b)->cents)->toBe(2000)
        ->and($a->add($b)->toDollars())->toBe(20.0);
});
