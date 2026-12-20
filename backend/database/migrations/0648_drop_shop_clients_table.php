<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The token API /api/shop/* and its clients are gone (Melding: TAK-0304): the Vue storefront runs the account, order and
 * content controllers in the app itself. The table with the hashed client tokens has no reader left. down() rebuilds the
 * empty table as migration 0470 made it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('shop_clients');
    }

    public function down(): void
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
};
