<?php

declare(strict_types=1);

namespace App\Modules\Governance\Domain;

final class AuditRedactor
{
    private const SENSITIVE_KEYS = [
        'password',
        'passwordhash',
        'token',
        'refreshtoken',
        'secret',
        'apikey',
        'keyhash',
        'authorization',
    ];

    /**
     * Recursively strips sensitive credential fields before persisting audit metadata.
     *
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    public static function redact(array $metadata): array
    {
        $clean = [];
        foreach ($metadata as $key => $value) {
            $lower = strtolower((string) $key);
            if (in_array($lower, self::SENSITIVE_KEYS, true)) {
                $clean[$key] = '[REDACTED]';
                continue;
            }
            if (is_array($value)) {
                /** @var array<string, mixed> $nested */
                $nested = $value;
                $clean[$key] = self::redact($nested);
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}
