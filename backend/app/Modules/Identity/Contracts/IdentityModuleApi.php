<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

interface IdentityModuleApi
{
    /**
     * @return array{id: string, name: string, email: string, role: string}|null
     */
    public function findUserById(string $userId): ?array;

    /**
     * @return array{id: string, name: string, email: string, role: string}|null
     */
    public function findUserByEmail(string $email): ?array;
}
