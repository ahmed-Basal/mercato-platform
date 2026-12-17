<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            $table->string('profile_img')->nullable();
            $table->string('password');
            $table->timestamp('password_changed_at')->nullable();
            $table->string('password_reset_code')->nullable();
            $table->timestamp('password_reset_expires')->nullable();
            $table->boolean('password_reset_verified')->nullable();
            $table->unsignedInteger('password_reset_attempts')->default(0);
            $table->boolean('is_email_verified')->default(false);
            $table->string('email_verify_token')->nullable()->unique();
            $table->timestamp('email_verify_expires')->nullable();
            $table->string('role', 24)->default('user'); // user | manager | admin
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index('role');
            $table->index('active');
        });

        Schema::create('refresh_tokens', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('token_hash', 128)->unique();
            $table->string('family_id', 64);
            $table->string('user_id', 36);
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->string('user_agent')->nullable();
            $table->string('ip', 64)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->index('user_id');
            $table->index('family_id');
        });

        Schema::create('addresses', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('user_id', 36);
            $table->string('alias')->nullable();
            $table->string('details')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('postal_code', 40)->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->index('user_id');
        });

        Schema::create('sessions', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('user_id', 36)->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('addresses');
        Schema::dropIfExists('refresh_tokens');
        Schema::dropIfExists('users');
    }
};
