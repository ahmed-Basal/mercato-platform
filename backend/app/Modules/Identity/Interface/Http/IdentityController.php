<?php

declare(strict_types=1);

namespace App\Modules\Identity\Interface\Http;

use App\Modules\Identity\Application\IdentityService;
use App\Shared\Kernel\TenantContext;
use App\Shared\Platform\Http\RequestAuth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class IdentityController
{
    public function __construct(
        private readonly IdentityService $service,
        private readonly TenantContext $tenantContext,
    ) {}

    public function signup(Request $request): JsonResponse
    {
        $res = $this->service->signup(
            $this->tenantContext->requireTenantId(),
            $request->all(),
            $request->userAgent(),
            $request->ip(),
        );

        return response()->json([
            'status' => 'success',
            'data' => $res['user'],
            'token' => $res['token'],
            'refreshToken' => $res['refreshToken'],
            'tenantRole' => $res['tenantRole'],
            'verifyTokenPreview' => $res['verifyTokenPreview'] ?? null,
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $res = $this->service->login(
            $this->tenantContext->requireTenantId(),
            (string) $request->input('email', ''),
            (string) $request->input('password', ''),
            $request->userAgent(),
            $request->ip(),
        );

        return response()->json([
            'status' => 'success',
            'data' => $res['user'],
            'token' => $res['token'],
            'refreshToken' => $res['refreshToken'],
            'tenantRole' => $res['tenantRole'],
        ]);
    }

    public function refresh(Request $request): JsonResponse
    {
        $raw = (string) ($request->input('refreshToken') ?? $request->cookie('mercato_refresh') ?? '');
        $res = $this->service->refresh(
            $this->tenantContext->requireTenantId(),
            $raw,
            $request->userAgent(),
            $request->ip(),
        );

        return response()->json([
            'status' => 'success',
            'token' => $res['token'],
            'refreshToken' => $res['refreshToken'],
            'data' => $res['user'],
            'tenantRole' => $res['tenantRole'],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $raw = (string) ($request->input('refreshToken') ?? $request->cookie('mercato_refresh') ?? '');
        $userId = null;
        if ($request->attributes->has('mercato_user')) {
            $userId = RequestAuth::userId($request);
        }
        $this->service->logout($raw !== '' ? $raw : null, $userId);

        return response()->json(['status' => 'success', 'message' => 'Logged out successfully.']);
    }

    public function verifyEmail(string $token): JsonResponse
    {
        $this->service->verifyEmail($token);

        return response()->json(['status' => 'success', 'message' => 'Email verified successfully.']);
    }

    public function resendVerification(Request $request): JsonResponse
    {
        $preview = $this->service->resendEmailVerification(RequestAuth::userId($request));

        return response()->json([
            'status' => 'success',
            'message' => 'Verification email dispatched.',
            'verifyTokenPreview' => $preview,
        ]);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $otpPreview = $this->service->forgotPassword((string) $request->input('email', ''));

        return response()->json([
            'status' => 'success',
            'message' => 'If an account exists for that email, a 6-digit reset code has been sent.',
            'resetCodePreview' => $otpPreview,
        ]);
    }

    public function verifyResetCode(Request $request): JsonResponse
    {
        $this->service->verifyResetCode(
            (string) $request->input('email', ''),
            (string) $request->input('resetCode', ''),
        );

        return response()->json(['status' => 'success', 'message' => 'Reset code verified.']);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $tokens = $this->service->resetPassword(
            $this->tenantContext->requireTenantId(),
            (string) $request->input('email', ''),
            (string) ($request->input('newPassword') ?? $request->input('password') ?? ''),
        );

        return response()->json(['status' => 'success', ...$tokens]);
    }

    public function me(Request $request): JsonResponse
    {
        $profile = $this->service->getProfile(
            $this->tenantContext->requireTenantId(),
            RequestAuth::userId($request),
        );

        return response()->json(['status' => 'success', 'data' => $profile]);
    }

    public function updateMe(Request $request): JsonResponse
    {
        $updated = $this->service->updateProfile(RequestAuth::userId($request), $request->all());

        return response()->json(['status' => 'success', 'data' => $updated]);
    }

    public function changeMyPassword(Request $request): JsonResponse
    {
        $tokens = $this->service->changePassword(
            $this->tenantContext->requireTenantId(),
            RequestAuth::userId($request),
            (string) $request->input('currentPassword', ''),
            (string) ($request->input('newPassword') ?? $request->input('password') ?? ''),
        );

        return response()->json(['status' => 'success', ...$tokens]);
    }

    public function listUsers(Request $request): JsonResponse
    {
        $search = $request->query('keyword');
        $users = $this->service->listUsers(is_string($search) ? $search : null);

        return response()->json(['status' => 'success', 'results' => count($users), 'data' => $users]);
    }

    public function createUser(Request $request): JsonResponse
    {
        $actor = RequestAuth::user($request);
        $user = $this->service->adminCreateUser(
            $this->tenantContext->requireTenantId(),
            $actor['id'],
            $actor['email'],
            $request->all(),
        );

        return response()->json(['status' => 'success', 'data' => $user], 201);
    }

    public function updateUser(Request $request, string $id): JsonResponse
    {
        $actor = RequestAuth::user($request);
        $user = $this->service->adminUpdateUser(
            $this->tenantContext->requireTenantId(),
            $actor['id'],
            $actor['email'],
            $id,
            $request->all(),
        );

        return response()->json(['status' => 'success', 'data' => $user]);
    }

    public function deleteUser(Request $request, string $id): JsonResponse
    {
        $actor = RequestAuth::user($request);
        $this->service->adminDeleteUser(
            $this->tenantContext->requireTenantId(),
            $actor['id'],
            $actor['email'],
            $id,
        );

        return response()->json(['status' => 'success', 'message' => 'User deleted.']);
    }

    public function listAddresses(Request $request): JsonResponse
    {
        $items = $this->service->listAddresses(RequestAuth::userId($request));

        return response()->json(['status' => 'success', 'results' => count($items), 'data' => $items]);
    }

    public function addAddress(Request $request): JsonResponse
    {
        $item = $this->service->addAddress(RequestAuth::userId($request), $request->all());

        return response()->json(['status' => 'success', 'data' => $item], 201);
    }

    public function removeAddress(Request $request, string $id): JsonResponse
    {
        $this->service->removeAddress(RequestAuth::userId($request), $id);

        return response()->json(['status' => 'success', 'message' => 'Address removed.']);
    }

    public function listApiKeys(Request $request): JsonResponse
    {
        $keys = $this->service->listApiKeys(
            $this->tenantContext->requireTenantId(),
            RequestAuth::userId($request),
        );

        return response()->json(['status' => 'success', 'results' => count($keys), 'data' => $keys]);
    }

    public function createApiKey(Request $request): JsonResponse
    {
        /** @var list<array{route: string, methods: list<string>}> $permissions */
        $permissions = is_array($request->input('permissions')) ? $request->input('permissions') : [];
        $expiresAt = $request->input('expiresAt');

        $key = $this->service->createApiKey(
            tenantId: $this->tenantContext->requireTenantId(),
            userId: RequestAuth::userId($request),
            name: (string) $request->input('name', 'Scoped API Key'),
            permissions: $permissions,
            expiresAt: is_string($expiresAt) && $expiresAt !== '' ? $expiresAt : null,
        );

        return response()->json(['status' => 'success', 'data' => $key], 201);
    }

    public function revokeApiKey(Request $request, string $id): JsonResponse
    {
        $this->service->revokeApiKey(
            $this->tenantContext->requireTenantId(),
            RequestAuth::userId($request),
            $id,
        );

        return response()->json(['status' => 'success', 'message' => 'API key revoked.']);
    }
}
