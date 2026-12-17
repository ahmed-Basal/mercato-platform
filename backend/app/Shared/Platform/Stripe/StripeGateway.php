<?php

declare(strict_types=1);

namespace App\Shared\Platform\Stripe;

use App\Shared\Kernel\DomainException;
use Stripe\StripeClient;
use Stripe\Webhook;
use Throwable;

final class StripeGateway
{
    public function isConfigured(): bool
    {
        $secret = (string) (config('mercato.stripe.secret') ?? '');

        return $secret !== '' && ! str_contains($secret, 'dummy');
    }

    /**
     * @param  array<string, string>  $metadata
     * @return array{mode: string, sessionId: string, url: string, customerId: ?string}
     */
    public function createSubscriptionCheckoutSession(
        string $customerEmail,
        ?string $stripeCustomerId,
        string $planName,
        int $unitAmountCents,
        string $interval,
        string $successUrl,
        string $cancelUrl,
        array $metadata,
    ): array {
        if (! $this->isConfigured()) {
            return [
                'mode' => 'sandbox',
                'sessionId' => 'cs_sandbox_' . bin2hex(random_bytes(8)),
                'url' => $successUrl,
                'customerId' => $stripeCustomerId ?? 'cus_sandbox_' . bin2hex(random_bytes(6)),
            ];
        }

        $client = $this->client();
        $params = [
            'mode' => 'subscription',
            'line_items' => [[
                'price_data' => [
                    'currency' => strtolower((string) config('mercato.commerce.currency', 'usd')),
                    'product_data' => ['name' => "Mercato SaaS — {$planName}"],
                    'unit_amount' => $unitAmountCents,
                    'recurring' => ['interval' => $interval === 'yearly' ? 'year' : 'month'],
                ],
                'quantity' => 1,
            ]],
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'metadata' => $metadata,
        ];

        if ($stripeCustomerId !== null && $stripeCustomerId !== '') {
            $params['customer'] = $stripeCustomerId;
        } else {
            $params['customer_email'] = $customerEmail;
        }

        $session = $client->checkout->sessions->create($params);

        return [
            'mode' => 'stripe',
            'sessionId' => $session->id,
            'url' => (string) $session->url,
            'customerId' => is_string($session->customer) ? $session->customer : $stripeCustomerId,
        ];
    }

    /**
     * @return array{mode: string, url: string}
     */
    public function createBillingPortalSession(?string $stripeCustomerId, string $returnUrl): array
    {
        if (! $this->isConfigured() || $stripeCustomerId === null || $stripeCustomerId === '' || str_starts_with($stripeCustomerId, 'cus_sandbox_')) {
            return [
                'mode' => 'sandbox',
                'url' => $returnUrl . '?portal=sandbox',
            ];
        }

        $session = $this->client()->billingPortal->sessions->create([
            'customer' => $stripeCustomerId,
            'return_url' => $returnUrl,
        ]);

        return [
            'mode' => 'stripe',
            'url' => (string) $session->url,
        ];
    }

    /**
     * @param  list<array{name: string, unitAmountCents: int, quantity: int}>  $lineItems
     * @param  array<string, string>  $metadata
     * @return array{mode: string, sessionId: string, url: string}
     */
    public function createStorefrontCheckoutSession(
        string $cartId,
        string $customerEmail,
        array $lineItems,
        string $currency,
        string $successUrl,
        string $cancelUrl,
        array $metadata,
    ): array {
        if (! $this->isConfigured()) {
            $sessionId = 'cs_store_sandbox_' . bin2hex(random_bytes(8));

            return [
                'mode' => 'sandbox',
                'sessionId' => $sessionId,
                'url' => $successUrl . '?sandbox_session=' . $sessionId,
            ];
        }

        $stripeItems = array_map(static fn (array $item): array => [
            'price_data' => [
                'currency' => strtolower($currency),
                'product_data' => ['name' => $item['name']],
                'unit_amount' => $item['unitAmountCents'],
            ],
            'quantity' => $item['quantity'],
        ], $lineItems);

        $session = $this->client()->checkout->sessions->create([
            'mode' => 'payment',
            'client_reference_id' => $cartId,
            'customer_email' => $customerEmail,
            'line_items' => $stripeItems,
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'metadata' => $metadata,
        ]);

        return [
            'mode' => 'stripe',
            'sessionId' => $session->id,
            'url' => (string) $session->url,
        ];
    }

    public function refundPaymentIntent(string $paymentIntentId): string
    {
        if (! $this->isConfigured() || str_starts_with($paymentIntentId, 'pi_test_') || str_starts_with($paymentIntentId, 'pi_sandbox_')) {
            return 're_sandbox_' . bin2hex(random_bytes(6));
        }

        $refund = $this->client()->refunds->create([
            'payment_intent' => $paymentIntentId,
        ]);

        return $refund->id;
    }

    /**
     * Verifies Stripe Webhook HMAC signature and returns the event array.
     *
     * @return array{id: string, type: string, data: array<string, mixed>}
     */
    public function constructWebhookEvent(string $rawPayload, ?string $signatureHeader): array
    {
        $webhookSecret = (string) (config('mercato.stripe.webhook_secret') ?? '');
        if ($webhookSecret === '') {
            throw DomainException::badRequest('Stripe webhook secret is not configured.', 'STRIPE_WEBHOOK_UNCONFIGURED');
        }
        if ($signatureHeader === null || trim($signatureHeader) === '') {
            throw DomainException::badRequest('Missing Stripe-Signature header.', 'STRIPE_SIGNATURE_MISSING');
        }

        try {
            $event = Webhook::constructEvent($rawPayload, $signatureHeader, $webhookSecret);
        } catch (Throwable $e) {
            throw DomainException::badRequest('Invalid Stripe webhook signature: ' . $e->getMessage(), 'STRIPE_SIGNATURE_INVALID');
        }

        /** @var array{id: string, type: string, data: array<string, mixed>} $arr */
        $arr = $event->toArray();

        return $arr;
    }

    private function client(): StripeClient
    {
        return new StripeClient((string) config('mercato.stripe.secret'));
    }
}
