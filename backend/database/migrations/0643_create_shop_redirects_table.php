<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Permanent shop redirects (Melding: TAK-0194, TAK-0195): a main product that was merged into another one and a shop
 * category that was merged into another one keep their old address; the shop answers it with a 301 to the new page.
 * Only adds a table, so the previous version keeps working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_redirects', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('kind', 12);
            $table->string('from_slug', 200);
            $table->string('to_kind', 12);
            $table->string('to_slug', 200);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'kind', 'from_slug']);
        });
        DB::statement("ALTER TABLE shop_redirects ADD CONSTRAINT shop_redirects_kind_check CHECK (kind IN ('product', 'groep', 'categorie') AND to_kind IN ('product', 'groep', 'categorie') AND NOT (kind = to_kind AND from_slug = to_slug))");
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_redirects');
    }
};
