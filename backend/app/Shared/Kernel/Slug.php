<?php

declare(strict_types=1);

namespace App\Shared\Kernel;

final readonly class Slug
{
    public string $value;

    public function __construct(string $raw)
    {
        $normalized = strtolower(trim($raw));
        $normalized = (string) preg_replace('/[^a-z0-9]+/', '-', $normalized);
        $normalized = trim($normalized, '-');

        if ($normalized === '' || strlen($normalized) < 2 || strlen($normalized) > 64) {
            throw DomainException::badRequest('Slug must be 2-64 URL-safe lowercase characters.', 'INVALID_SLUG');
        }

        $this->value = $normalized;
    }
}
