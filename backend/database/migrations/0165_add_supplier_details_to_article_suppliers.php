<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Supplier block per article (Melding: TAK-0030): the product name at the manufacturer and a note for the
 * manufacturer per supplier link, and optional purchase packs (name, content in pieces, supplier article number,
 * price per pack). Only adds, so the previous app version can still read the tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('article_suppliers', function (Blueprint $table) {
            $table->string('supplier_product_name', 200)->default('');
            $table->string('supplier_note', 1000)->default('');
        });

        Schema::create('article_supplier_packs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('article_supplier_id')->constrained('article_suppliers')->cascadeOnDelete();
            $table->string('name', 60);
            $table->integer('qty');
            $table->string('supplier_sku', 60)->default('');
            $table->bigInteger('cost_price_cents')->nullable();
            $table->integer('sort')->default(0);
            $table->timestampsTz();

            $table->index(['tenant_id', 'article_supplier_id']);
        });
        DB::statement('alter table article_supplier_packs add constraint article_supplier_packs_values_check check (qty >= 2 and (cost_price_cents is null or cost_price_cents >= 0))');
    }

    public function down(): void
    {
        Schema::dropIfExists('article_supplier_packs');
        Schema::table('article_suppliers', function (Blueprint $table) {
            $table->dropColumn(['supplier_product_name', 'supplier_note']);
        });
    }
};
