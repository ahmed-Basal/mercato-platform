<?php

declare(strict_types=1);

namespace App\Shared\Platform\Providers;

use App\Modules\Billing\Application\BillingRepositoryPort;
use App\Modules\Billing\Application\BillingService;
use App\Modules\Billing\Contracts\BillingModuleApi;
use App\Modules\Billing\Infrastructure\PgBillingRepository;
use App\Modules\Catalog\Application\CatalogRepositoryPort;
use App\Modules\Catalog\Application\CatalogService;
use App\Modules\Catalog\Contracts\CatalogModuleApi;
use App\Modules\Catalog\Infrastructure\PgCatalogRepository;
use App\Modules\Commerce\Application\CommerceRepositoryPort;
use App\Modules\Commerce\Application\CommerceService;
use App\Modules\Commerce\Contracts\CommerceModuleApi;
use App\Modules\Commerce\Infrastructure\PgCommerceRepository;
use App\Modules\Governance\Application\GovernanceRepositoryPort;
use App\Modules\Governance\Application\GovernanceService;
use App\Modules\Governance\Contracts\GovernanceModuleApi;
use App\Modules\Governance\Infrastructure\PgGovernanceRepository;
use App\Modules\Identity\Application\IdentityRepositoryPort;
use App\Modules\Identity\Application\IdentityService;
use App\Modules\Identity\Contracts\IdentityModuleApi;
use App\Modules\Identity\Infrastructure\PgIdentityRepository;
use App\Modules\Organizations\Application\OrganizationRepositoryPort;
use App\Modules\Organizations\Application\OrganizationService;
use App\Modules\Organizations\Contracts\OrganizationsModuleApi;
use App\Modules\Organizations\Infrastructure\PgOrganizationRepository;
use App\Modules\Tenancy\Application\TenancyRepositoryPort;
use App\Modules\Tenancy\Application\TenancyService;
use App\Modules\Tenancy\Contracts\TenancyModuleApi;
use App\Modules\Tenancy\Infrastructure\PgTenancyRepository;
use App\Shared\Kernel\TenantContext;
use App\Shared\Platform\Database\TenantRlsSession;
use App\Shared\Platform\Mail\BrevoMailGateway;
use App\Shared\Platform\Observability\MetricsRegistry;
use App\Shared\Platform\Security\JwtService;
use App\Shared\Platform\Stripe\StripeGateway;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * Single Composition Root for the Mercato Modular Monolith.
 * Binds every module's Repository Ports -> PostgreSQL RLS Adapters and Public Contracts -> Services.
 */
final class ModulesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Shared Kernel & Platform Singletons
        $this->app->singleton(TenantContext::class);
        $this->app->singleton(TenantRlsSession::class);
        $this->app->singleton(JwtService::class);
        $this->app->singleton(StripeGateway::class);
        $this->app->singleton(BrevoMailGateway::class);
        $this->app->singleton(MetricsRegistry::class);

        // Module Repository Ports -> PostgreSQL RLS Implementations
        $this->app->singleton(TenancyRepositoryPort::class, PgTenancyRepository::class);
        $this->app->singleton(BillingRepositoryPort::class, PgBillingRepository::class);
        $this->app->singleton(OrganizationRepositoryPort::class, PgOrganizationRepository::class);
        $this->app->singleton(IdentityRepositoryPort::class, PgIdentityRepository::class);
        $this->app->singleton(CatalogRepositoryPort::class, PgCatalogRepository::class);
        $this->app->singleton(CommerceRepositoryPort::class, PgCommerceRepository::class);
        $this->app->singleton(GovernanceRepositoryPort::class, PgGovernanceRepository::class);

        // Module Public Contracts -> Application Services
        $this->app->singleton(GovernanceService::class);
        $this->app->singleton(GovernanceModuleApi::class, static fn (Application $app): GovernanceModuleApi => $app->make(GovernanceService::class));

        $this->app->singleton(IdentityService::class);
        $this->app->singleton(IdentityModuleApi::class, static fn (Application $app): IdentityModuleApi => $app->make(IdentityService::class));

        $this->app->singleton(TenancyService::class);
        $this->app->singleton(TenancyModuleApi::class, static fn (Application $app): TenancyModuleApi => $app->make(TenancyService::class));

        $this->app->singleton(BillingService::class);
        $this->app->singleton(BillingModuleApi::class, static fn (Application $app): BillingModuleApi => $app->make(BillingService::class));

        $this->app->singleton(CatalogService::class);
        $this->app->singleton(CatalogModuleApi::class, static fn (Application $app): CatalogModuleApi => $app->make(CatalogService::class));

        // Break mutual dependency between Organizations and Commerce via lazy proxy on CommerceModuleApi
        $this->app->singleton(CommerceModuleApi::class, static fn (Application $app): CommerceModuleApi => new class($app) implements CommerceModuleApi
        {
            public function __construct(private readonly Application $app) {}

            public function restoreOrderInventory(string $tenantId, string $orderId): void
            {
                $this->app->make(CommerceService::class)->restoreOrderInventory($tenantId, $orderId);
            }
        });

        $this->app->singleton(OrganizationService::class);
        $this->app->singleton(OrganizationsModuleApi::class, static fn (Application $app): OrganizationsModuleApi => $app->make(OrganizationService::class));

        $this->app->singleton(CommerceService::class);
    }
}
