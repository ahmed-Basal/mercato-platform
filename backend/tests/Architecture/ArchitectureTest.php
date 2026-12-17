<?php

declare(strict_types=1);

arch('all modules and shared code use strict types')
    ->expect(['App\Shared', 'App\Modules'])
    ->toUseStrictTypes();

arch('no debug calls left in application code')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r'])
    ->not->toBeUsed();

arch('shared kernel is completely framework-agnostic')
    ->expect('App\Shared\Kernel')
    ->not->toUse(['Illuminate', 'Symfony', 'Stripe', 'Firebase']);

arch('domain layers have zero framework, ORM, HTTP, or Stripe dependencies')
    ->expect([
        'App\Modules\Tenancy\Domain',
        'App\Modules\Billing\Domain',
        'App\Modules\Organizations\Domain',
        'App\Modules\Identity\Domain',
        'App\Modules\Catalog\Domain',
        'App\Modules\Commerce\Domain',
        'App\Modules\Governance\Domain',
    ])
    ->not->toUse(['Illuminate', 'Symfony', 'Stripe', 'Firebase']);

arch('all inter-module contracts are interfaces')
    ->expect([
        'App\Modules\Tenancy\Contracts',
        'App\Modules\Billing\Contracts',
        'App\Modules\Organizations\Contracts',
        'App\Modules\Identity\Contracts',
        'App\Modules\Catalog\Contracts',
        'App\Modules\Commerce\Contracts',
        'App\Modules\Governance\Contracts',
    ])
    ->toBeInterfaces();
