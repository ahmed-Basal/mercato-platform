<?php

declare(strict_types=1);

namespace App\Shared\Platform\Database;

use App\Shared\Kernel\TenantContext;
use Closure;
use Illuminate\Support\Facades\DB;

final class TenantRlsSession
{
    public function __construct(
        private readonly TenantContext $context,
    ) {}

    public function bindCurrentTenant(?string $tenantId = null): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $resolved = $tenantId ?? $this->context->tenantId();
        if ($resolved !== null && $resolved !== '') {
            DB::statement("SELECT set_config('app.rls_bypass', 'off', false)");
            DB::statement("SELECT set_config('app.tenant_id', ?, false)", [$resolved]);
        }
    }

    public function clearBinding(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement("SELECT set_config('app.tenant_id', '', false)");
        DB::statement("SELECT set_config('app.rls_bypass', 'off', false)");
    }

    /**
     * Execute a transactional block under strict PostgreSQL RLS tenant binding.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function forTenant(string $tenantId, Closure $callback): mixed
    {
        return DB::transaction(function () use ($tenantId, $callback): mixed {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement("SELECT set_config('app.rls_bypass', 'off', true)");
                DB::statement("SELECT set_config('app.tenant_id', ?, true)", [$tenantId]);
            }

            return $callback();
        });
    }

    /**
     * Execute a control-plane operation (e.g., public tenant directory, webhook dispatch, user lookup)
     * with explicit scoped RLS bypass inside a transaction.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function asControlPlane(Closure $callback): mixed
    {
        return DB::transaction(function () use ($callback): mixed {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement("SELECT set_config('app.rls_bypass', 'on', true)");
            }

            return $callback();
        });
    }
}
