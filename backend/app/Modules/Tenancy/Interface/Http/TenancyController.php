<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Interface\Http;

use App\Modules\Tenancy\Application\TenancyService;
use App\Shared\Kernel\TenantContext;
use App\Shared\Platform\Http\RequestAuth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class TenancyController
{
    public function __construct(
        private readonly TenancyService $service,
        private readonly TenantContext $tenantContext,
    ) {}

    public function listPublic(): JsonResponse
    {
        $stores = $this->service->listPublicStores();

        return response()->json([
            'status' => 'success',
            'results' => count($stores),
            'data' => $stores,
        ]);
    }

    public function current(): JsonResponse
    {
        $store = $this->service->getTenantWithEntitlements($this->tenantContext->requireTenantId());

        return response()->json(['status' => 'success', 'data' => $store]);
    }

    public function mine(Request $request): JsonResponse
    {
        $stores = $this->service->listMyTenants(RequestAuth::userId($request));

        return response()->json([
            'status' => 'success',
            'results' => count($stores),
            'data' => $stores,
        ]);
    }

    public function onboard(Request $request): JsonResponse
    {
        $user = RequestAuth::user($request);
        $result = $this->service->onboardStore($user['id'], $user['email'], $user['role'], $request->all());

        return response()->json([
            'status' => 'success',
            'data' => $result['tenant'],
            'role' => $result['role'],
            'token' => $result['token'],
        ], 201);
    }

    public function switchTenant(Request $request): JsonResponse
    {
        $user = RequestAuth::user($request);
        $targetSlug = (string) ($request->input('slug') ?? $request->input('tenantSlug') ?? '');
        $result = $this->service->switchTenant($user['id'], $user['role'], $targetSlug);

        return response()->json([
            'status' => 'success',
            'data' => $result['tenant'],
            'role' => $result['role'],
            'token' => $result['token'],
        ]);
    }

    public function updateCurrent(Request $request): JsonResponse
    {
        $updated = $this->service->updateTenantSettings(
            $this->tenantContext->requireTenantId(),
            RequestAuth::tenantRole($request),
            $request->all(),
        );

        return response()->json(['status' => 'success', 'data' => $updated]);
    }

    public function listMembers(): JsonResponse
    {
        $members = $this->service->listStaffMembers($this->tenantContext->requireTenantId());

        return response()->json([
            'status' => 'success',
            'results' => count($members),
            'data' => $members,
        ]);
    }

    public function inviteMember(Request $request): JsonResponse
    {
        $user = RequestAuth::user($request);
        $member = $this->service->inviteStaffMember(
            tenantId: $this->tenantContext->requireTenantId(),
            actorUserId: $user['id'],
            actorEmail: $user['email'],
            actorRole: RequestAuth::tenantRole($request),
            email: (string) $request->input('email', ''),
            role: (string) $request->input('role', 'staff'),
        );

        return response()->json(['status' => 'success', 'data' => $member], 201);
    }
}
