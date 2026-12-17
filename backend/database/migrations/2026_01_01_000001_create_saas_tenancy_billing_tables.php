<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('name');
            $table->string('slug', 80)->unique();
            $table->string('tagline')->nullable();
            $table->text('description')->nullable();
            $table->string('logo_url')->nullable();
            $table->string('primary_color', 24)->default('#B44B2A');
            $table->string('currency', 8)->default('USD');
            $table->string('custom_domain')->nullable()->unique();
            $table->string('isolation_tier', 24)->default('pool'); // pool | bridge | silo
            $table->string('status', 24)->default('active'); // active | suspended
            $table->string('stripe_customer_id')->nullable()->unique();
            $table->jsonb('settings')->nullable();
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('plans', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('code', 32)->unique(); // free | pro | enterprise
            $table->string('name');
            $table->text('description');
            $table->unsignedInteger('price_monthly_cents')->default(0);
            $table->unsignedInteger('price_yearly_cents')->default(0);
            $table->string('stripe_price_id_monthly')->nullable();
            $table->string('stripe_price_id_yearly')->nullable();
            $table->unsignedInteger('max_products')->default(25);
            $table->unsignedInteger('max_staff')->default(2);
            $table->unsignedInteger('max_organizations')->default(1);
            $table->unsignedInteger('max_orders_per_month')->default(100);
            $table->boolean('custom_domain_enabled')->default(false);
            $table->boolean('b2b_enabled')->default(false);
            $table->boolean('analytics_enabled')->default(false);
            $table->unsignedInteger('rate_limit_rps')->default(20);
            $table->jsonb('features')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('tenant_id', 36)->unique();
            $table->string('plan_id', 36);
            $table->string('stripe_customer_id')->nullable();
            $table->string('stripe_subscription_id')->nullable()->unique();
            $table->string('status', 24)->default('active'); // trialing | active | past_due | canceled | incomplete
            $table->string('billing_interval', 16)->default('monthly'); // monthly | yearly
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestamp('grace_period_ends_at')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('plan_id')->references('id')->on('plans');
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('tenant_memberships', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('tenant_id', 36);
            $table->string('user_id', 36);
            $table->string('role', 24)->default('customer'); // owner | admin | manager | staff | customer
            $table->string('invited_by_id', 36)->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unique(['tenant_id', 'user_id']);
            $table->index(['tenant_id', 'role']);
            $table->index('user_id');
        });

        Schema::create('organizations', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('tenant_id', 36);
            $table->string('name');
            $table->string('slug', 100);
            $table->string('tax_id', 80)->nullable();
            $table->string('billing_email')->nullable();
            $table->unsignedBigInteger('monthly_budget_cents')->default(1000000);
            $table->unsignedBigInteger('spent_this_month_cents')->default(0);
            $table->unsignedBigInteger('approval_threshold_cents')->default(100000);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unique(['tenant_id', 'slug']);
            $table->index(['tenant_id', 'is_active']);
        });

        Schema::create('organization_members', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('tenant_id', 36);
            $table->string('organization_id', 36);
            $table->string('user_id', 36);
            $table->string('role', 24)->default('buyer'); // org_owner | approver | buyer
            $table->unsignedBigInteger('spending_limit_cents')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unique(['organization_id', 'user_id']);
            $table->index(['tenant_id', 'user_id']);
            $table->index(['tenant_id', 'organization_id']);
        });

        Schema::create('stripe_webhook_events', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('event_id', 128)->unique();
            $table->string('type', 100);
            $table->string('tenant_id', 36)->nullable();
            $table->string('status', 24)->default('processing'); // processing | processed | failed
            $table->text('error_message')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['type', 'status']);
            $table->index('tenant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stripe_webhook_events');
        Schema::dropIfExists('organization_members');
        Schema::dropIfExists('organizations');
        Schema::dropIfExists('tenant_memberships');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plans');
        Schema::dropIfExists('tenants');
    }
};
