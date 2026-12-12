<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clients of the webshop API (domain Webshop, ADR 0045): the server-rendered shop calls the API server to server with
 * a bearer token. Only the SHA-256 of the token is stored; the token itself is shown once when it is made.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_clients', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('name', 80);
            $table->char('token_hash', 64)->unique();
            $table->string('token_hint', 4);
            $table->timestampTz('last_used_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_clients');
    }
};
