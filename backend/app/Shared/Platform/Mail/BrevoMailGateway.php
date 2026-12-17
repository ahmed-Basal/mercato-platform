<?php

declare(strict_types=1);

namespace App\Shared\Platform\Mail;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Transactional email gateway powered by Brevo (Sendinblue) HTTP API v3,
 * with automatic sandbox/log fallback when BREVO_API_KEY is not configured.
 */
final class BrevoMailGateway
{
    public function isConfigured(): bool
    {
        if (app()->environment('testing')) {
            return (bool) config('mercato.brevo.force_in_testing', false)
                && $this->apiKey() !== '';
        }

        $key = $this->apiKey();

        return $key !== '' && ! str_contains(strtolower($key), 'dummy') && ! str_contains(strtolower($key), 'placeholder');
    }

    public function providerMode(): string
    {
        return $this->isConfigured() ? 'brevo' : 'sandbox';
    }

    /**
     * @return array{mode: string, sent: bool, messageId: ?string, error: ?string}
     */
    public function sendHtml(
        string $toEmail,
        string $toName,
        string $subject,
        string $htmlContent,
    ): array {
        $senderEmail = (string) config('mercato.brevo.sender_email', config('mail.from.address', 'noreply@mercato.io'));
        $senderName = (string) config('mercato.brevo.sender_name', config('mail.from.name', 'Mercato'));

        if (! $this->isConfigured()) {
            Log::info('BrevoMailGateway [sandbox]', [
                'to' => $toEmail,
                'subject' => $subject,
                'from' => $senderEmail,
            ]);

            return [
                'mode' => 'sandbox',
                'sent' => true,
                'messageId' => 'sandbox_' . bin2hex(random_bytes(6)),
                'error' => null,
            ];
        }

        $endpoint = (string) config('mercato.brevo.api_url', 'https://api.brevo.com/v3/smtp/email');

        try {
            $response = Http::withHeaders([
                'api-key' => $this->apiKey(),
                'accept' => 'application/json',
                'content-type' => 'application/json',
            ])->timeout(8)->post($endpoint, [
                'sender' => [
                    'email' => $senderEmail,
                    'name' => $senderName,
                ],
                'to' => [[
                    'email' => $toEmail,
                    'name' => $toName !== '' ? $toName : $toEmail,
                ]],
                'subject' => $subject,
                'htmlContent' => $htmlContent,
            ]);

            if ($response->successful()) {
                $body = $response->json();
                $messageId = is_array($body) && isset($body['messageId']) ? (string) $body['messageId'] : null;

                return [
                    'mode' => 'brevo',
                    'sent' => true,
                    'messageId' => $messageId,
                    'error' => null,
                ];
            }

            Log::warning('BrevoMailGateway delivery rejected', [
                'status' => $response->status(),
                'to' => $toEmail,
                'body' => substr($response->body(), 0, 300),
            ]);

            return [
                'mode' => 'brevo',
                'sent' => false,
                'messageId' => null,
                'error' => 'HTTP ' . $response->status(),
            ];
        } catch (Throwable $e) {
            Log::warning('BrevoMailGateway transport error', [
                'to' => $toEmail,
                'error' => $e->getMessage(),
            ]);

            return [
                'mode' => 'brevo',
                'sent' => false,
                'messageId' => null,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * @return array{mode: string, sent: bool, messageId: ?string, error: ?string}
     */
    public function sendVerificationEmail(string $toEmail, string $toName, string $verifyToken): array
    {
        $frontendUrl = rtrim((string) config('mercato.frontend_url', 'http://localhost:3000'), '/');
        $safeName = e($toName);
        $verifyUrl = e($frontendUrl . '/verify-email/' . rawurlencode($verifyToken));

        $html = <<<HTML
<div style="font-family:Manrope,Arial,sans-serif;max-width:560px;margin:0 auto;padding:24px;background:#F6F5F1;color:#111317;border-radius:12px;">
  <h2 style="margin:0 0 12px;color:#B44B2A;">Welcome to Mercato, {$safeName}</h2>
  <p style="line-height:1.6;">Verify your email address to activate full storefront and B2B workspace notifications.</p>
  <p style="margin:24px 0;">
    <a href="{$verifyUrl}" style="display:inline-block;padding:12px 22px;background:#B44B2A;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:700;">Verify Email Address</a>
  </p>
  <p style="font-size:12px;color:#5A606A;">This link expires in 24 hours. If you did not create a Mercato account, you can safely ignore this message.</p>
</div>
HTML;

        return $this->sendHtml($toEmail, $toName, 'Verify your Mercato account', $html);
    }

    /**
     * @return array{mode: string, sent: bool, messageId: ?string, error: ?string}
     */
    public function sendPasswordResetOtp(string $toEmail, string $toName, string $otp): array
    {
        $safeName = e($toName);
        $safeOtp = e($otp);

        $html = <<<HTML
<div style="font-family:Manrope,Arial,sans-serif;max-width:560px;margin:0 auto;padding:24px;background:#F6F5F1;color:#111317;border-radius:12px;">
  <h2 style="margin:0 0 12px;color:#B44B2A;">Mercato Password Reset Code</h2>
  <p style="line-height:1.6;">Hi {$safeName}, use this 6-digit verification code to reset your password:</p>
  <div style="margin:20px 0;padding:16px;background:#ffffff;border:1px solid #E5E1D8;border-radius:8px;text-align:center;font-size:28px;font-weight:800;letter-spacing:8px;color:#111317;">{$safeOtp}</div>
  <p style="font-size:12px;color:#5A606A;">Expires in 15 minutes. Never share this code with anyone.</p>
</div>
HTML;

        return $this->sendHtml($toEmail, $toName, 'Your Mercato password reset code', $html);
    }

    /**
     * @return array{mode: string, sent: bool, messageId: ?string, error: ?string}
     */
    public function sendOrderConfirmation(
        string $toEmail,
        string $toName,
        string $orderNumber,
        float $totalOrderPrice,
        string $currency,
        ?string $poNumber = null,
        string $approvalStatus = 'not_required',
    ): array {
        $safeName = e($toName);
        $safeOrder = e($orderNumber);
        $formattedTotal = e(number_format($totalOrderPrice, 2) . ' ' . strtoupper($currency));
        $poLine = $poNumber !== null && $poNumber !== ''
            ? '<p style="margin:8px 0;"><strong>B2B PO Number:</strong> ' . e($poNumber) . ' (' . e($approvalStatus) . ')</p>'
            : '';

        $html = <<<HTML
<div style="font-family:Manrope,Arial,sans-serif;max-width:560px;margin:0 auto;padding:24px;background:#F6F5F1;color:#111317;border-radius:12px;">
  <h2 style="margin:0 0 12px;color:#B44B2A;">Order Confirmed — {$safeOrder}</h2>
  <p style="line-height:1.6;">Thank you, {$safeName}. Your Mercato order has been recorded.</p>
  <div style="margin:16px 0;padding:16px;background:#ffffff;border:1px solid #E5E1D8;border-radius:8px;">
    <p style="margin:4px 0;"><strong>Order Number:</strong> {$safeOrder}</p>
    <p style="margin:4px 0;"><strong>Total:</strong> {$formattedTotal}</p>
    {$poLine}
  </div>
  <p style="font-size:12px;color:#5A606A;">Powered by Mercato Multi-Tenant Commerce SaaS.</p>
</div>
HTML;

        return $this->sendHtml($toEmail, $toName, "Mercato Order Confirmation — {$orderNumber}", $html);
    }

    private function apiKey(): string
    {
        return trim((string) (config('mercato.brevo.api_key') ?? ''));
    }
}
