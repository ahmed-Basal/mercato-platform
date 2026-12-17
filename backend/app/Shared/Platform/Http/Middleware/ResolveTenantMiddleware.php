<?php

declare(strict_types=1);

namespace App\Shared\Platform\Http\Middleware;

use App\Shared\Kernel\DomainException;
use App\Shared\Kernel\TenantContext;
use App\Shared\Platform\Database\TenantRlsSession;
use App\Shared\Platform\Observability\MetricsRegistry;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

final class ResolveTenantMiddleware
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly TenantRlsSession $rlsSession,
        private readonly MetricsRegistry $metrics,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = microtime(true);

        $slug = $request->route('tenantSlug');
        if (! is_string($slug) || $slug === '') {
            $headerSlug = $request->header('x-tenant-slug');
            $slug = is_string($headerSlug) && trim($headerSlug) !== ''
                ? strtolower(trim($headerSlug))
                : strtolower((string) config('mercato.default_tenant_slug', 'mercato'));
        } else {
            $slug = strtolower(trim($slug));
            $request->route()?->forgetParameter('tenantSlug');
        }

        $tenantRow = $this->rlsSession->asControlPlane(static function () use ($slug): ?\stdClass {
            return DB::table('tenants as t')
                ->leftJoin('subscriptions as s', 's.tenant_id', '=', 't.id')
                ->leftJoin('plans as p', 'p.id', '=', 's.plan_id')
                ->where('t.slug', $slug)
                ->select([
                    't.id',
                    't.slug',
                    't.status',
                    't.isolation_tier',
                    'p.code as plan_code',
                    'p.rate_limit_rps',
                ])
                ->first();
        });

        if ($tenantRow === null) {
            throw DomainException::notFound("Storefront tenant '{$slug}' was not found.", 'TENANT_NOT_FOUND');
        }

        if ((string) $tenantRow->status !== 'active') {
            throw DomainException::forbidden("Storefront '{$slug}' is currently suspended.", 'TENANT_SUSPENDED');
        }

        $rateLimitRps = max(20, (int) ($tenantRow->rate_limit_rps ?? 20));
        $this->tenantContext->bind(
            tenantId: (string) $tenantRow->id,
            tenantSlug: (string) $tenantRow->slug,
            isolationTier: (string) ($tenantRow->isolation_tier ?? 'pool'),
            planCode: (string) ($tenantRow->plan_code ?? 'free'),
            rateLimitRps: $rateLimitRps,
        );

        // Noisy-neighbour per-tenant rate limiter (skipped in automated testing)
        if (! app()->environment('testing')) {
            $rateKey = 'tenant:' . $tenantRow->id . ':' . ($request->ip() ?? 'unknown');
            $maxPerMinute = $rateLimitRps * 60;
            if (RateLimiter::tooManyAttempts($rateKey, $maxPerMinute)) {
                throw DomainException::tooManyRequests(
                    'Tenant rate limit exceeded. Upgrade your plan for higher throughput.',
                    'TENANT_RATE_LIMITED'
                );
            }
            RateLimiter::hit($rateKey, 60);
        }

        $this->rlsSession->bindCurrentTenant((string) $tenantRow->id);

        try {
            /** @var Response $response */
            $response = $next($request);
            $response->headers->set('X-Tenant-Slug', (string) $tenantRow->slug);
            $response->headers->set('X-Tenant-Plan', $this->tenantContext->planCode());
            $response->headers->set('X-Isolation-Tier', $this->tenantContext->isolationTier());

            $this->metrics->recordRequest(
                (string) $tenantRow->slug,
                $request->getMethod(),
                $response->getStatusCode(),
                microtime(true) - $startedAt
            );

            return $response;
        } finally {
            $this->rlsSession->clearBinding();
            $this->tenantContext->clear();
        }
    }
}
