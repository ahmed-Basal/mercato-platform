<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

interface BillingModuleApi
{
    /**
     * @param  array<string, mixed>  $stripeObject
     * @return array<string, mixed>
     */
    public function handleSubscriptionWebhookEvent(string $eventType, array $stripeObject): array;
}
