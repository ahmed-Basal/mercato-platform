<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('tenant_id', 36);
            $table->string('name', 64);
            $table->timestamp('expire');
            $table->decimal('discount', 10, 2);
            $table->string('discount_type', 24)->default('percentage'); // percentage | fixed
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->unsignedInteger('per_user_limit')->nullable()->default(1);
            $table->decimal('min_order_amount', 12, 2)->nullable();
            $table->decimal('max_discount_amount', 12, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unique(['tenant_id', 'name']);
            $table->index(['tenant_id', 'is_active', 'expire']);
        });

        Schema::create('coupon_redemptions', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('tenant_id', 36);
            $table->string('coupon_id', 36);
            $table->string('user_id', 36);
            $table->string('order_id', 36)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('coupon_id')->references('id')->on('coupons')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->index(['tenant_id', 'coupon_id', 'user_id']);
        });

        Schema::create('carts', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('tenant_id', 36);
            $table->string('user_id', 36);
            $table->string('coupon_id', 36)->nullable();
            $table->decimal('total_cart_price', 12, 2)->default(0);
            $table->decimal('total_price_after_discount', 12, 2)->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('coupon_id')->references('id')->on('coupons')->nullOnDelete();
            $table->unique(['tenant_id', 'user_id']);
            $table->index('tenant_id');
        });

        Schema::create('cart_items', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('tenant_id', 36);
            $table->string('cart_id', 36);
            $table->string('product_id', 36);
            $table->string('variant_id', 36)->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->string('color', 60)->nullable();
            $table->string('size', 40)->nullable();
            $table->string('storage', 40)->nullable();
            $table->decimal('price', 12, 2);
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('cart_id')->references('id')->on('carts')->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            $table->foreign('variant_id')->references('id')->on('product_variants')->nullOnDelete();
            $table->index(['tenant_id', 'cart_id']);
            $table->index(['tenant_id', 'product_id']);
        });

        Schema::create('inventory_reservations', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('tenant_id', 36);
            $table->string('cart_id', 36);
            $table->string('product_id', 36);
            $table->string('variant_id', 36)->nullable();
            $table->unsignedInteger('quantity');
            $table->string('stripe_session_id')->nullable();
            $table->string('status', 24)->default('active'); // active | committed | released | expired
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            $table->foreign('variant_id')->references('id')->on('product_variants')->nullOnDelete();
            $table->index(['tenant_id', 'status', 'expires_at']);
            $table->index('stripe_session_id');
            $table->index(['tenant_id', 'product_id', 'status']);
        });

        Schema::create('orders', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('tenant_id', 36);
            $table->string('order_number', 64);
            $table->string('user_id', 36)->nullable();
            $table->string('organization_id', 36)->nullable();
            $table->string('po_number', 80)->nullable();
            $table->string('approval_status', 24)->default('not_required'); // not_required | pending_approval | approved | rejected
            $table->string('approved_by_id', 36)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->string('customer_name')->nullable();
            $table->string('customer_email')->nullable();
            $table->string('shipping_details')->nullable();
            $table->string('shipping_phone', 40)->nullable();
            $table->string('shipping_city', 120)->nullable();
            $table->string('shipping_postal_code', 40)->nullable();
            $table->decimal('tax_price', 12, 2)->default(0);
            $table->decimal('shipping_price', 12, 2)->default(0);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('total_order_price', 12, 2);
            $table->unsignedBigInteger('total_order_cents')->default(0);
            $table->string('currency', 8)->default('USD');
            $table->string('coupon_id', 36)->nullable();
            $table->string('payment_method_type', 24)->default('cash'); // card | cash | invoice
            $table->string('status', 24)->default('pending'); // pending | confirmed | processing | shipped | delivered | cancelled | refunded
            $table->string('stripe_session_id')->nullable()->unique();
            $table->string('payment_intent_id')->nullable();
            $table->string('tracking_number', 100)->nullable();
            $table->string('carrier', 80)->nullable();
            $table->boolean('is_paid')->default(false);
            $table->timestamp('paid_at')->nullable();
            $table->boolean('is_delivered')->default(false);
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('organization_id')->references('id')->on('organizations')->nullOnDelete();
            $table->foreign('coupon_id')->references('id')->on('coupons')->nullOnDelete();

            $table->unique(['tenant_id', 'order_number']);
            $table->index(['tenant_id', 'user_id']);
            $table->index(['tenant_id', 'organization_id']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'is_paid']);
            $table->index(['tenant_id', 'created_at']);
        });

        Schema::create('order_items', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('tenant_id', 36);
            $table->string('order_id', 36);
            $table->string('product_id', 36)->nullable();
            $table->string('variant_id', 36)->nullable();
            $table->string('product_title')->default('');
            $table->string('product_image')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->string('color', 60)->nullable();
            $table->string('size', 40)->nullable();
            $table->string('storage', 40)->nullable();
            $table->decimal('price', 12, 2);
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('order_id')->references('id')->on('orders')->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->nullOnDelete();
            $table->foreign('variant_id')->references('id')->on('product_variants')->nullOnDelete();
            $table->index(['tenant_id', 'order_id']);
            $table->index(['tenant_id', 'product_id']);
        });

        Schema::create('wishlist_items', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('tenant_id', 36);
            $table->string('user_id', 36);
            $table->string('product_id', 36);
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            $table->unique(['tenant_id', 'user_id', 'product_id']);
            $table->index(['tenant_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wishlist_items');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('inventory_reservations');
        Schema::dropIfExists('cart_items');
        Schema::dropIfExists('carts');
        Schema::dropIfExists('coupon_redemptions');
        Schema::dropIfExists('coupons');
    }
};
