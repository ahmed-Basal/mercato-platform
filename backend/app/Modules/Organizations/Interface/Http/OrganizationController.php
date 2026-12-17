<?php

declare(strict_types=1);

namespace App\Modules\Organizations\Interface\Http;

use App\Modules\Organizations\Application\OrganizationService;
use App\Shared\Kernel\TenantContext;
use App\Shared\Platform\Http\RequestAuth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class OrganizationController
{
    public function __construct(
        private readonly OrganizationService $service,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $orgs = $this->service->listOrganizations(
            $this->tenantContext->requireTenantId(),
            RequestAuth::userId($request),
            RequestAuth::isStoreAdmin($request),
        );

        return response()->json(['status' => 'success', 'results' => count($orgs), 'data' => $orgs]);
    }

    public function show(Request $request, string $orgId): JsonResponse
    {
        $org = $this->service->getOrganization(
            $this->tenantContext->requireTenantId(),
            $orgId,
            RequestAuth::userId($request),
            RequestAuth::isStoreAdmin($request),
        );

        return response()->json(['status' => 'success', 'data' => $org]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = RequestAuth::user($request);
        $org = $this->service->createOrganization(
            $this->tenantContext->requireTenantId(),
            $user['id'],
            $user['email'],
            $request->all(),
        );

        return response()->json(['status' => 'success', 'data' => $org], 201);
    }

    public function addMember(Request $request, string $orgId): JsonResponse
    {
        $spendingLimit = $request->has('spendingLimit') && $request->input('spendingLimit') !== null && $request->input('spendingLimit') !== ''
            ? (float) $request->input('spendingLimit')
            : null;

        $member = $this->service->addMember(
            tenantId: $this->tenantContext->requireTenantId(),
            orgId: $orgId,
            actorId: RequestAuth::userId($request),
            isStoreAdmin: RequestAuth::isStoreAdmin($request),
            email: (string) $request->input('email', ''),
            role: (string) $request->input('role', 'buyer'),
            spendingLimitDollars: $spendingLimit,
        );

        return response()->json(['status' => 'success', 'data' => $member], 201);
    }

    public function updateBudget(Request $request, string $orgId): JsonResponse
    {
        $updated = $this->service->updateBudget(
            tenantId: $this->tenantContext->requireTenantId(),
            orgId: $orgId,
            actorId: RequestAuth::userId($request),
            isStoreAdmin: RequestAuth::isStoreAdmin($request),
            monthlyBudgetDollars: (float) $request->input('monthlyBudget', 10000),
            approvalThresholdDollars: (float) $request->input('approvalThreshold', 1000),
        );

        return response()->json(['status' => 'success', 'data' => $updated]);
    }

    public function decideOrder(Request $request, string $orgId, string $orderId): JsonResponse
    {
        $user = RequestAuth::user($request);
        $order = $this->service->decideOrderApproval(
            tenantId: $this->tenantContext->requireTenantId(),
            orgId: $orgId,
            orderId: $orderId,
            actorUserId: $user['id'],
            actorEmail: $user['email'],
            actorIsStoreAdmin: RequestAuth::isStoreAdmin($request),
            decision: (string) $request->input('decision', ''),
        );

        return response()->json(['status' => 'success', 'data' => $order]);
    }
}
