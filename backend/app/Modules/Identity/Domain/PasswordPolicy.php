<?php

declare(strict_types=1);

namespace App\Modules\Identity\Domain;

use App\Shared\Kernel\DomainException;

final class PasswordPolicy
{
    public const MAX_RESET_ATTEMPTS = 5;

    public static function assertStrongEnough(string $password): void
    {
        if (strlen($password) < 6) {
            throw DomainException::badRequest('Password must be at least 6 characters long.', 'WEAK_PASSWORD');
        }
    }

    public static function assertPasswordsMatch(string $password, ?string $confirm): void
    {
        if ($confirm !== null && $password !== $confirm) {
            throw DomainException::badRequest('Password confirmation does not match.', 'PASSWORD_MISMATCH');
        }
    }

    public static function assertValidEmail(string $email): string
    {
        $normalized = strtolower(trim($email));
        if (! filter_var($normalized, FILTER_VALIDATE_EMAIL)) {
            throw DomainException::badRequest('Please provide a valid email address.', 'INVALID_EMAIL');
        }

        return $normalized;
    }

    public static function assertResetAttemptsNotExceeded(int $attempts): void
    {
        if ($attempts >= self::MAX_RESET_ATTEMPTS) {
            throw DomainException::tooManyRequests(
                'Too many invalid reset code attempts. Please request a new reset code.',
                'OTP_ATTEMPTS_EXCEEDED'
            );
        }
    }
}
