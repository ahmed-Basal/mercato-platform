<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_keys', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('tenant_id', 36);
            $table->string('key_hash', 128)->unique();
            $table->string('key_prefix', 24);
            $table->string('name');
            $table->string('user_id', 36);
            $table->boolean('is_active')->default(true);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->index(['tenant_id', 'user_id']);
        });

        Schema::create('api_permissions', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('api_key_id', 36);
            $table->string('route');
            $table->jsonb('methods')->default('["GET"]');

            $table->foreign('api_key_id')->references('id')->on('api_keys')->cascadeOnDelete();
            $table->index('api_key_id');
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('tenant_id', 36);
            $table->string('user_id', 36);
            $table->string('type', 64);
            $table->string('title');
            $table->text('message');
            $table->string('link')->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->index(['tenant_id', 'user_id', 'is_read', 'created_at']);
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('tenant_id', 36);
            $table->string('actor_id', 36)->nullable();
            $table->string('actor_email')->nullable();
            $table->string('action', 100);
            $table->string('entity_type', 80);
            $table->string('entity_id', 64)->nullable();
            $table->jsonb('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('actor_id')->references('id')->on('users')->nullOnDelete();
            $table->index(['tenant_id', 'created_at']);
            $table->index(['tenant_id', 'entity_type', 'entity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('api_permissions');
        Schema::dropIfExists('api_keys');
    }
};
