<?php

declare(strict_types=1);

namespace App\Modules\Billing\Interface\Http;

use App\Modules\Billing\Application\BillingService;
use App\Shared\Kernel\TenantContext;
use App\Shared\Platform\Http\RequestAuth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class BillingController
{
    public function __construct(
        private readonly BillingService $service,
        private readonly TenantContext $tenantContext,
    ) {}

    public function plans(): JsonResponse
    {
        $plans = $this->service->listPlans();

        return response()->json([
            'status' => 'success',
            'results' => count($plans),
            'data' => $plans,
        ]);
    }

    public function summary(): JsonResponse
    {
        $summary = $this->service->getBillingSummary($this->tenantContext->requireTenantId());

        return response()->json(['status' => 'success', 'data' => $summary]);
    }

    public function checkout(Request $request): JsonResponse
    {
        $user = RequestAuth::user($request);
        $result = $this->service->createSubscriptionCheckout(
            tenantId: $this->tenantContext->requireTenantId(),
            actorId: $user['id'],
            actorEmail: $user['email'],
            planCode: (string) $request->input('planCode', 'pro'),
            interval: (string) $request->input('interval', 'monthly'),
        );

        return response()->json(['status' => 'success', 'data' => $result]);
    }

    public function portal(): JsonResponse
    {
        $result = $this->service->createPortalSession($this->tenantContext->requireTenantId());

        return response()->json(['status' => 'success', 'data' => $result]);
    }

    public function cancel(Request $request): JsonResponse
    {
        $user = RequestAuth::user($request);
        $updated = $this->service->cancelSubscription(
            $this->tenantContext->requireTenantId(),
            $user['id'],
            $user['email'],
        );

        return response()->json(['status' => 'success', 'data' => $updated]);
    }
}
