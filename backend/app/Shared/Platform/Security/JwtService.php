<?php

declare(strict_types=1);

namespace App\Shared\Platform\Security;

use App\Shared\Kernel\DomainException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Throwable;

final class JwtService
{
    private const ALGO = 'HS256';

    public function issueAccessToken(
        string $userId,
        string $role,
        ?string $tenantId = null,
        ?string $tenantRole = null,
    ): string {
        $now = time();
        $ttl = (int) config('mercato.jwt.access_ttl', 3600);

        $payload = [
            'iss' => (string) config('mercato.jwt.issuer', 'http://127.0.0.1:8000'),
            'sub' => $userId,
            'userId' => $userId,
            'role' => $role,
            'tid' => $tenantId,
            'tenantRole' => $tenantRole,
            'iat' => $now,
            'exp' => $now + $ttl,
        ];

        return JWT::encode($payload, $this->secret(), self::ALGO);
    }

    /**
     * @return array{sub: string, role: string, tid: ?string, tenantRole: ?string, iat: int, exp: int}
     */
    public function verifyAccessToken(string $token): array
    {
        try {
            $decoded = (array) JWT::decode($token, new Key($this->secret(), self::ALGO));
        } catch (Throwable) {
            throw DomainException::unauthorized('Invalid or expired access token.', 'INVALID_TOKEN');
        }

        $sub = (string) ($decoded['sub'] ?? $decoded['userId'] ?? '');
        if ($sub === '') {
            throw DomainException::unauthorized('Malformed access token.', 'INVALID_TOKEN');
        }

        return [
            'sub' => $sub,
            'role' => (string) ($decoded['role'] ?? 'user'),
            'tid' => isset($decoded['tid']) && is_string($decoded['tid']) ? $decoded['tid'] : null,
            'tenantRole' => isset($decoded['tenantRole']) && is_string($decoded['tenantRole']) ? $decoded['tenantRole'] : null,
            'iat' => (int) ($decoded['iat'] ?? 0),
            'exp' => (int) ($decoded['exp'] ?? 0),
        ];
    }

    /**
     * @param  positive-int  $bytes
     */
    public function generateOpaqueToken(int $bytes = 40): string
    {
        return bin2hex(random_bytes($bytes));
    }

    public function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    private function secret(): string
    {
        return (string) config('mercato.jwt.secret', 'mercato_fallback_secret_change_in_production_64_chars');
    }
}
