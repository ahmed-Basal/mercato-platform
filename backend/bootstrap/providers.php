<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use App\Shared\Platform\Providers\ModulesServiceProvider;

return [
    AppServiceProvider::class,
    ModulesServiceProvider::class,
];
