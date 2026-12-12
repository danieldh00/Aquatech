<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sign-ins of shop accounts (domain Webshop, ADR 0048). The server-rendered shop keeps the token in its session cookie
 * and sends it in the header X-Shop-Session; only the SHA-256 of the token is stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestampTz('last_used_at');
            $table->timestampTz('expires_at');
            $table->timestampsTz();

            $table->index(['tenant_id', 'user_id']);
            $table->index(['tenant_id', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_sessions');
    }
};
