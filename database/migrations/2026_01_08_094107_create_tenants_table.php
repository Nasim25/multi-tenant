<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('tenants')) {
            Schema::create('tenants', function (Blueprint $table) {
                $table->ulid('id')->primary();
                $table->string('name');
                $table->string('subdomain')->unique();
                $table->string('domain')->nullable()->unique();
                $table->json('config')->nullable(); // tenant-specific settings
                $table->boolean('is_active')->default(true);
                $table->timestamp('trial_ends_at')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['subdomain', 'is_active']);
                $table->index('created_at');
            });
        }

        if (!Schema::hasTable('tenant_users')) {
            Schema::create('tenant_users', function (Blueprint $table) {
                $table->id();
                $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->boolean('is_active')->default(true);
                $table->timestamp('joined_at')->useCurrent();
                $table->timestamps();

                // Ensure user can only join a tenant once
                $table->unique(['tenant_id', 'user_id']);
                $table->index(['user_id', 'is_active']);
                $table->index(['tenant_id', 'is_active']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_users');
        Schema::dropIfExists('tenants');
    }
};
