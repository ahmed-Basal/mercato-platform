<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

function signStripeWebhook(array $eventObj): array
{
    $payload = json_encode($eventObj, JSON_THROW_ON_ERROR);
    $secret = (string) config('mercato.stripe.webhook_secret');
    $timestamp = time();
    $sig = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);

    return [
        'payload' => $payload,
        'header' => "t={$timestamp},v1={$sig}",
    ];
}

it('enforces strict two-tenant data isolation on catalog reads, direct IDOR lookups, and cross-tenant admin spoofing', function (): void {
    $mcProducts = $this->getJson('/api/v1/s/mercato/products')->assertOk();
    $mcTitles = array_column($mcProducts->json('data'), 'title');
    expect(collect($mcTitles)->contains(fn (string $t): bool => str_contains($t, 'MacBook')))->toBeTrue();
    expect(collect($mcTitles)->contains(fn (string $t): bool => str_contains($t, 'NovaTech Quantum')))->toBeFalse();

    $ntProducts = $this->getJson('/api/v1/s/novatech/products')->assertOk();
    $ntTitles = array_column($ntProducts->json('data'), 'title');
    expect(collect($ntTitles)->contains(fn (string $t): bool => str_contains($t, 'NovaTech Quantum')))->toBeTrue();
    expect(collect($ntTitles)->contains(fn (string $t): bool => str_contains($t, 'MacBook')))->toBeFalse();

    // Direct IDOR probe: fetching a NovaTech product ID inside Mercato MUST return 404
    $ntProductId = $ntProducts->json('data.0.id');
    $this->withHeader('x-tenant-slug', 'mercato')
        ->getJson("/api/v1/products/{$ntProductId}")
        ->assertNotFound();

    // Login as NovaTech owner
    $novaLogin = $this->withHeader('x-tenant-slug', 'novatech')
        ->postJson('/api/v1/auth/login', [
            'email' => 'owner@novatech.io',
            'password' => 'novapassword123',
        ])->assertOk();
    $novaToken = (string) $novaLogin->json('token');

    // Cross-Tenant Admin Spoofing: NovaTech owner MUST be blocked (403) from Mercato billing & catalog writes
    $this->withHeader('x-tenant-slug', 'mercato')
        ->withToken($novaToken)
        ->getJson('/api/v1/billing/summary')
        ->assertForbidden();

    $this->withHeader('x-tenant-slug', 'mercato')
        ->withToken($novaToken)
        ->postJson('/api/v1/brands', ['name' => 'SpoofedBrand-' . time()])
        ->assertForbidden();

    // NovaTech owner CAN access their own store billing summary
    $ownBilling = $this->withHeader('x-tenant-slug', 'novatech')
        ->withToken($novaToken)
        ->getJson('/api/v1/billing/summary')
        ->assertOk();
    expect($ownBilling->json('data.tenant.slug'))->toBe('novatech');
    expect($ownBilling->json('data.plan.code'))->toBe('free');
});

it('enforces PostgreSQL FORCE ROW LEVEL SECURITY at the SQL engine level using NOBYPASSRLS role', function (): void {
    $host = (string) config('database.connections.pgsql.host');
    $port = (string) config('database.connections.pgsql.port');
    $database = (string) config('database.connections.pgsql.database');
    $appUser = (string) config('mercato.rls_app_user', 'mercato_app');
    $appPass = (string) config('mercato.rls_app_password', 'mercato_app_pass');

    $mercatoId = (string) DB::table('tenants')->where('slug', 'mercato')->value('id');
    $novaId = (string) DB::table('tenants')->where('slug', 'novatech')->value('id');

    $pdo = new PDO("pgsql:host={$host};port={$port};dbname={$database}", $appUser, $appPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    // Fail-closed: with NO app.tenant_id bound, NOBYPASSRLS role sees ZERO products!
    $pdo->exec("SELECT set_config('app.tenant_id', '', false)");
    $pdo->exec("SELECT set_config('app.rls_bypass', 'off', false)");
    $countUnbound = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
    expect($countUnbound)->toBe(0);

    // Bound to novatech -> sees ONLY novatech products even with unfiltered SELECT * FROM products
    $stmt = $pdo->prepare("SELECT set_config('app.tenant_id', ?, false)");
    $stmt->execute([$novaId]);
    $novaRows = $pdo->query('SELECT title FROM products')->fetchAll(PDO::FETCH_COLUMN);
    expect($novaRows)->toContain('NovaTech Quantum Thunderbolt 5 Dock');
    expect(count($novaRows))->toBe(1);

    // Bound to mercato -> sees Mercato products and ZERO NovaTech rows
    $stmt->execute([$mercatoId]);
    $mercatoRows = $pdo->query('SELECT title FROM products')->fetchAll(PDO::FETCH_COLUMN);
    expect(count($mercatoRows))->toBeGreaterThanOrEqual(10);
    expect($mercatoRows)->not->toContain('NovaTech Quantum Thunderbolt 5 Dock');
});

it('onboards a new merchant storefront, gates B2B on Free plan, and upgrades to Pro via Billing module', function (): void {
    $stamp = (string) time() . random_int(10, 99);
    $email = "merchant_{$stamp}@mercato-test.io";
    $storeSlug = "atelier-{$stamp}";

    $signup = $this->postJson('/api/v1/auth/signup', [
        'name' => 'Atelier Founder',
        'email' => $email,
        'password' => 'Password123!',
        'passwordConfirm' => 'Password123!',
    ])->assertCreated();
    $token = (string) $signup->json('token');

    $onboard = $this->withToken($token)->postJson('/api/v1/tenants', [
        'name' => 'Atelier Commerce',
        'slug' => $storeSlug,
        'tagline' => 'Editorial Minimalist Gear',
        'primaryColor' => '#B44B2A',
        'planCode' => 'free',
    ])->assertCreated();

    expect($onboard->json('data.slug'))->toBe($storeSlug);
    expect($onboard->json('role'))->toBe('owner');
    $ownerToken = (string) $onboard->json('token');

    // On Free plan, B2B organization creation MUST return 403 FEATURE_NOT_IN_PLAN
    $this->withHeader('x-tenant-slug', $storeSlug)
        ->withToken($ownerToken)
        ->postJson('/api/v1/organizations', ['name' => 'Blocked Free Org'])
        ->assertForbidden()
        ->assertJsonPath('code', 'FEATURE_NOT_IN_PLAN');

    // Upgrade to Growth Pro via sandbox Billing Checkout
    $upgrade = $this->withHeader('x-tenant-slug', $storeSlug)
        ->withToken($ownerToken)
        ->postJson('/api/v1/billing/checkout', [
            'planCode' => 'pro',
            'interval' => 'monthly',
        ])->assertOk();
    expect($upgrade->json('data.plan.code'))->toBe('pro');

    // Verify upgraded summary reflects Pro entitlements
    $summary = $this->withHeader('x-tenant-slug', $storeSlug)
        ->withToken($ownerToken)
        ->getJson('/api/v1/billing/summary')
        ->assertOk();
    expect($summary->json('data.plan.code'))->toBe('pro');
    expect($summary->json('data.plan.entitlements.b2bEnabled'))->toBeTrue();
});

it('enforces B2B monthly budgets, approval thresholds, blocks self-approval, and restores stock + budget on rejection', function (): void {
    $stamp = (string) time() . random_int(100, 999);
    $buyerEmail = "b2b_buyer_{$stamp}@mercato-test.io";

    $adminLogin = $this->withHeader('x-tenant-slug', 'mercato')
        ->postJson('/api/v1/auth/login', [
            'email' => 'admin@mercato.io',
            'password' => 'adminpassword123',
        ])->assertOk();
    $adminToken = (string) $adminLogin->json('token');

    $buyerSignup = $this->withHeader('x-tenant-slug', 'mercato')
        ->postJson('/api/v1/auth/signup', [
            'name' => 'B2B Buyer',
            'email' => $buyerEmail,
            'password' => 'Password123!',
            'passwordConfirm' => 'Password123!',
        ])->assertCreated();
    $buyerToken = (string) $buyerSignup->json('token');

    // Admin creates B2B Org ($500 monthly budget, $100 approval threshold)
    $orgRes = $this->withHeader('x-tenant-slug', 'mercato')
        ->withToken($adminToken)
        ->postJson('/api/v1/organizations', [
            'name' => "Delta Tech {$stamp}",
            'slug' => "delta-tech-{$stamp}",
            'taxId' => 'EG-999-111',
            'billingEmail' => 'ap@deltatech.eg',
            'monthlyBudget' => 500,
            'approvalThreshold' => 100,
        ])->assertCreated();
    $orgId = (string) $orgRes->json('data.id');

    // Add buyer with $400 personal limit
    $this->withHeader('x-tenant-slug', 'mercato')
        ->withToken($adminToken)
        ->postJson("/api/v1/organizations/{$orgId}/members", [
            'email' => $buyerEmail,
            'role' => 'buyer',
            'spendingLimit' => 400,
        ])->assertCreated();

    // Find Sony WH-1000XM5 ($349)
    $products = $this->getJson('/api/v1/s/mercato/products?keyword=Sony')->assertOk()->json('data');
    $sony = $products[0];
    $stockBefore = (int) $sony['quantity'];

    // Buyer adds 1 Sony Headphones to cart
    $cart = $this->withHeader('x-tenant-slug', 'mercato')
        ->withToken($buyerToken)
        ->postJson('/api/v1/cart', ['productId' => $sony['id'], 'quantity' => 1])
        ->assertOk();
    $cartId = (string) $cart->json('data.id');

    // Buyer places B2B Invoice order -> enters pending_approval ($349 > $100 threshold)
    $b2bOrder = $this->withHeader('x-tenant-slug', 'mercato')
        ->withToken($buyerToken)
        ->postJson("/api/v1/orders/{$cartId}", [
            'organizationId' => $orgId,
            'poNumber' => "PO-{$stamp}",
            'paymentMethodType' => 'invoice',
            'shippingAddress' => ['city' => 'Cairo', 'details' => 'Smart Village B2', 'phone' => '01012345678'],
        ])->assertCreated();

    expect($b2bOrder->json('data.approvalStatus'))->toBe('pending_approval');
    expect($b2bOrder->json('data.poNumber'))->toBe("PO-{$stamp}");
    $orderId = (string) $b2bOrder->json('data.id');

    // Buyer CANNOT self-approve (403)
    $this->withHeader('x-tenant-slug', 'mercato')
        ->withToken($buyerToken)
        ->postJson("/api/v1/organizations/{$orgId}/orders/{$orderId}/decision", ['decision' => 'approved'])
        ->assertForbidden();

    // Admin rejects order -> stock AND org budget MUST be restored!
    $reject = $this->withHeader('x-tenant-slug', 'mercato')
        ->withToken($adminToken)
        ->postJson("/api/v1/organizations/{$orgId}/orders/{$orderId}/decision", ['decision' => 'rejected'])
        ->assertOk();
    expect($reject->json('data.approvalStatus'))->toBe('rejected');
    expect($reject->json('data.status'))->toBe('cancelled');

    $sonyAfter = $this->getJson("/api/v1/s/mercato/products/{$sony['id']}")->assertOk()->json('data');
    expect((int) $sonyAfter['quantity'])->toBe($stockBefore);

    $orgAfter = $this->withHeader('x-tenant-slug', 'mercato')
        ->withToken($adminToken)
        ->getJson("/api/v1/organizations/{$orgId}")
        ->assertOk()->json('data');
    expect((int) $orgAfter['spentThisMonthCents'])->toBe(0);

    // Budget overflow: 2 Sony headphones ($698 > $500 monthly budget) -> 400 ORG_BUDGET_EXCEEDED
    $cart2 = $this->withHeader('x-tenant-slug', 'mercato')
        ->withToken($buyerToken)
        ->postJson('/api/v1/cart', ['productId' => $sony['id'], 'quantity' => 2])
        ->assertOk();
    $this->withHeader('x-tenant-slug', 'mercato')
        ->withToken($buyerToken)
        ->postJson('/api/v1/orders/' . $cart2->json('data.id'), [
            'organizationId' => $orgId,
            'poNumber' => "PO-OVER-{$stamp}",
            'paymentMethodType' => 'invoice',
            'shippingAddress' => ['city' => 'Cairo', 'details' => 'Smart Village', 'phone' => '01012345678'],
        ])
        ->assertStatus(400)
        ->assertJsonPath('code', 'ORG_BUDGET_EXCEEDED');
});

it('verifies Dual-Layer signed Stripe webhooks: subscriptions, grace period, replay idempotency, storefront fulfillment & refunds', function (): void {
    $stamp = (string) time() . random_int(1000, 9999);
    $mercatoId = (string) DB::table('tenants')->where('slug', 'mercato')->value('id');
    $novaId = (string) DB::table('tenants')->where('slug', 'novatech')->value('id');

    // 1. Signed Stripe Subscription Checkout -> upgrades novatech to enterprise (isolationTier = bridge)
    $subSigned = signStripeWebhook([
        'id' => "evt_sub_{$stamp}",
        'type' => 'checkout.session.completed',
        'data' => [
            'object' => [
                'id' => "cs_sub_{$stamp}",
                'mode' => 'subscription',
                'customer' => "cus_{$stamp}",
                'subscription' => "sub_{$stamp}",
                'metadata' => [
                    'tenantId' => $novaId,
                    'planCode' => 'enterprise',
                    'billingInterval' => 'yearly',
                ],
            ],
        ],
    ]);

    $hook1 = $this->call('POST', '/api/v1/webhooks/stripe', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => $subSigned['header'],
    ], $subSigned['payload']);
    $hook1->assertOk();
    expect($hook1->json('deduplicated'))->toBeFalse();
    expect($hook1->json('domain'))->toBe('billing');
    expect($hook1->json('isolationTier'))->toBe('bridge');

    // Exact replay MUST be deduplicated cleanly
    $hookReplay = $this->call('POST', '/api/v1/webhooks/stripe', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => $subSigned['header'],
    ], $subSigned['payload']);
    $hookReplay->assertOk();
    expect($hookReplay->json('deduplicated'))->toBeTrue();

    // 2. Signed invoice.payment_failed -> past_due + grace_period_ends_at, then invoice.paid -> active
    $failSigned = signStripeWebhook([
        'id' => "evt_fail_{$stamp}",
        'type' => 'invoice.payment_failed',
        'data' => ['object' => ['subscription' => "sub_{$stamp}", 'customer' => "cus_{$stamp}"]],
    ]);
    $this->call('POST', '/api/v1/webhooks/stripe', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => $failSigned['header'],
    ], $failSigned['payload'])->assertOk()->assertJsonPath('status', 'past_due');

    $paidSigned = signStripeWebhook([
        'id' => "evt_paid_{$stamp}",
        'type' => 'invoice.paid',
        'data' => ['object' => ['subscription' => "sub_{$stamp}", 'customer' => "cus_{$stamp}"]],
    ]);
    $this->call('POST', '/api/v1/webhooks/stripe', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => $paidSigned['header'],
    ], $paidSigned['payload'])->assertOk()->assertJsonPath('status', 'active');

    // Restore novatech back to free so other tests see clean state
    $freePlanId = (string) DB::table('plans')->where('code', 'free')->value('id');
    DB::statement("SELECT set_config('app.rls_bypass', 'on', false)");
    DB::table('tenants')->where('id', $novaId)->update(['isolation_tier' => 'pool']);
    DB::table('subscriptions')->where('tenant_id', $novaId)->update(['plan_id' => $freePlanId, 'billing_interval' => 'monthly']);
    DB::statement("SELECT set_config('app.rls_bypass', 'off', false)");

    // 3. Storefront Checkout Session Completed + Charge Refunded (stock restored ONCE even if replayed)
    $custLogin = $this->withHeader('x-tenant-slug', 'mercato')
        ->postJson('/api/v1/auth/login', ['email' => 'ahmed@mercato.io', 'password' => 'userpassword123'])
        ->assertOk();
    $custToken = (string) $custLogin->json('token');

    $wd = $this->getJson('/api/v1/s/mercato/products?keyword=WD')->assertOk()->json('data.0');
    $stockBefore = (int) $wd['quantity'];

    $cart = $this->withHeader('x-tenant-slug', 'mercato')
        ->withToken($custToken)
        ->postJson('/api/v1/cart', ['productId' => $wd['id'], 'quantity' => 2])
        ->assertOk();

    $piId = "pi_test_{$stamp}";
    $checkoutSigned = signStripeWebhook([
        'id' => "evt_pay_{$stamp}",
        'type' => 'checkout.session.completed',
        'data' => [
            'object' => [
                'id' => "cs_pay_{$stamp}",
                'mode' => 'payment',
                'client_reference_id' => $cart->json('data.id'),
                'payment_intent' => $piId,
                'amount_total' => 15800,
                'currency' => 'usd',
                'metadata' => [
                    'tenantId' => $mercatoId,
                    'city' => 'Cairo',
                    'details' => '10 Maadi St',
                    'phone' => '01012345678',
                ],
            ],
        ],
    ]);

    $this->call('POST', '/webhook-checkout', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => $checkoutSigned['header'],
    ], $checkoutSigned['payload'])->assertOk()->assertJsonPath('domain', 'commerce');

    $stockAfterPay = (int) $this->getJson("/api/v1/s/mercato/products/{$wd['id']}")->assertOk()->json('data.quantity');
    expect($stockAfterPay)->toBe($stockBefore - 2);

    // Refund webhook restores stock ONCE
    $refundSigned = signStripeWebhook([
        'id' => "evt_ref_{$stamp}",
        'type' => 'charge.refunded',
        'data' => ['object' => ['id' => "ch_{$stamp}", 'payment_intent' => $piId]],
    ]);
    $this->call('POST', '/webhook-checkout', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => $refundSigned['header'],
    ], $refundSigned['payload'])->assertOk()->assertJsonPath('refunded', true);

    // Replaying refund webhook MUST NOT double-restore stock
    $this->call('POST', '/webhook-checkout', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => $refundSigned['header'],
    ], $refundSigned['payload'])->assertOk()->assertJsonPath('deduplicated', true);

    $stockAfterRefund = (int) $this->getJson("/api/v1/s/mercato/products/{$wd['id']}")->assertOk()->json('data.quantity');
    expect($stockAfterRefund)->toBe($stockBefore);
});
