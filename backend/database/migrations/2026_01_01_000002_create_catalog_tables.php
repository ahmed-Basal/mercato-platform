<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('tenant_id', 36);
            $table->string('name');
            $table->string('slug')->nullable();
            $table->string('image')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unique(['tenant_id', 'name']);
            $table->index('tenant_id');
        });

        Schema::create('subcategories', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('tenant_id', 36);
            $table->string('name');
            $table->string('slug')->nullable();
            $table->text('description')->nullable();
            $table->string('image')->nullable();
            $table->string('category_id', 36);
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('category_id')->references('id')->on('categories')->cascadeOnDelete();
            $table->unique(['tenant_id', 'name']);
            $table->index(['tenant_id', 'category_id']);
        });

        Schema::create('brands', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('tenant_id', 36);
            $table->string('name');
            $table->string('slug')->nullable();
            $table->string('image')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unique(['tenant_id', 'name']);
            $table->index('tenant_id');
        });

        Schema::create('products', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('tenant_id', 36);
            $table->string('title');
            $table->string('slug');
            $table->text('description');
            $table->integer('quantity')->default(0);
            $table->unsignedInteger('sold')->default(0);
            $table->decimal('price', 12, 2);
            $table->decimal('price_after_discount', 12, 2)->nullable();
            $table->jsonb('colors')->default('[]');
            $table->string('image_cover');
            $table->jsonb('images')->default('[]');
            $table->decimal('ratings_average', 3, 2)->nullable();
            $table->unsignedInteger('ratings_quantity')->default(0);
            $table->string('category_id', 36)->nullable();
            $table->string('sub_category_id', 36)->nullable();
            $table->string('brand_id', 36)->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('category_id')->references('id')->on('categories')->nullOnDelete();
            $table->foreign('sub_category_id')->references('id')->on('subcategories')->nullOnDelete();
            $table->foreign('brand_id')->references('id')->on('brands')->nullOnDelete();

            $table->index(['tenant_id', 'category_id']);
            $table->index(['tenant_id', 'sub_category_id']);
            $table->index(['tenant_id', 'brand_id']);
            $table->index(['tenant_id', 'price']);
            $table->index(['tenant_id', 'created_at']);
            $table->index(['tenant_id', 'sold']);
        });

        Schema::create('product_variants', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('tenant_id', 36);
            $table->string('product_id', 36);
            $table->string('sku', 80);
            $table->string('color', 60)->nullable();
            $table->string('size', 40)->nullable();
            $table->string('storage', 40)->nullable();
            $table->decimal('price', 12, 2)->nullable();
            $table->integer('quantity')->default(0);
            $table->string('image')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            $table->unique(['tenant_id', 'sku']);
            $table->index(['tenant_id', 'product_id']);
        });

        Schema::create('reviews', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('tenant_id', 36);
            $table->string('title')->nullable();
            $table->decimal('ratings', 3, 2);
            $table->boolean('is_verified_purchase')->default(false);
            $table->string('user_id', 36);
            $table->string('product_id', 36);
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            $table->unique(['tenant_id', 'user_id', 'product_id']);
            $table->index(['tenant_id', 'product_id']);
            $table->index(['tenant_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('products');
        Schema::dropIfExists('brands');
        Schema::dropIfExists('subcategories');
        Schema::dropIfExists('categories');
    }
};
