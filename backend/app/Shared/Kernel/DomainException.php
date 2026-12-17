<?php

declare(strict_types=1);

namespace App\Shared\Kernel;

use RuntimeException;

final class DomainException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        string $message,
        public readonly int $statusCode = 400,
        public readonly string $errorCode = 'DOMAIN_ERROR',
        public readonly array $details = [],
    ) {
        parent::__construct($message, $statusCode);
    }

    /**
     * @param  array<string, mixed>  $details
     */
    public static function badRequest(string $message, string $errorCode = 'BAD_REQUEST', array $details = []): self
    {
        return new self($message, 400, $errorCode, $details);
    }

    public static function unauthorized(string $message, string $errorCode = 'UNAUTHORIZED'): self
    {
        return new self($message, 401, $errorCode);
    }

    /**
     * @param  array<string, mixed>  $details
     */
    public static function forbidden(string $message, string $errorCode = 'FORBIDDEN', array $details = []): self
    {
        return new self($message, 403, $errorCode, $details);
    }

    public static function notFound(string $message, string $errorCode = 'NOT_FOUND'): self
    {
        return new self($message, 404, $errorCode);
    }

    public static function conflict(string $message, string $errorCode = 'CONFLICT'): self
    {
        return new self($message, 409, $errorCode);
    }

    public static function tooManyRequests(string $message, string $errorCode = 'RATE_LIMITED'): self
    {
        return new self($message, 429, $errorCode);
    }
}
