<?php

declare(strict_types=1);

use App\Shared\Platform\Mail\BrevoMailGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('falls back to sandbox mode when BREVO_API_KEY is unset', function (): void {
    config()->set('mercato.brevo.api_key', null);
    config()->set('mercato.brevo.force_in_testing', false);

    $gateway = app(BrevoMailGateway::class);
    expect($gateway->providerMode())->toBe('sandbox');

    $result = $gateway->sendOrderConfirmation(
        toEmail: 'buyer@mercato.io',
        toName: 'Buyer',
        orderNumber: 'MC-1001',
        totalOrderPrice: 249.50,
        currency: 'USD',
    );

    expect($result['mode'])->toBe('sandbox')
        ->and($result['sent'])->toBeTrue()
        ->and($result['error'])->toBeNull();
});

it('dispatches XSS-escaped HTML payloads to Brevo v3 REST API when configured', function (): void {
    Http::fake([
        'https://api.brevo.com/v3/smtp/email' => Http::response(['messageId' => '<brevo-msg-123@mercato>'], 201),
    ]);

    config()->set('mercato.brevo.api_key', 'xkeysib-live-test-token-123');
    config()->set('mercato.brevo.sender_email', 'ahmedbassl913@gmail.com');
    config()->set('mercato.brevo.sender_name', 'Mercato');
    config()->set('mercato.brevo.force_in_testing', true);

    $gateway = app(BrevoMailGateway::class);
    expect($gateway->providerMode())->toBe('brevo');

    $result = $gateway->sendPasswordResetOtp(
        toEmail: 'founder@mercato.io',
        toName: '<script>alert(1)</script>',
        otp: '482910',
    );

    expect($result['mode'])->toBe('brevo')
        ->and($result['sent'])->toBeTrue()
        ->and($result['messageId'])->toBe('<brevo-msg-123@mercato>');

    Http::assertSent(static function (Request $request): bool {
        $data = $request->data();
        $html = (string) ($data['htmlContent'] ?? '');

        return $request->url() === 'https://api.brevo.com/v3/smtp/email'
            && $request->hasHeader('api-key', 'xkeysib-live-test-token-123')
            && str_contains($html, '482910')
            && ! str_contains($html, '<script>')
            && str_contains($html, '&lt;script&gt;');
    });

    config()->set('mercato.brevo.force_in_testing', false);
    config()->set('mercato.brevo.api_key', null);
});
