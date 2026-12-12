<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Discount per article category for business customers (domain Webshop, ADR 0045). The deepest category of an article
 * with a discount wins; private customers never get it. discount_bp in basis points (1250 = 12,50%).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_category_discounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('category_id')->constrained('item_categories')->cascadeOnDelete();
            $table->integer('discount_bp');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'category_id']);
        });

        DB::statement('alter table shop_category_discounts add constraint shop_category_discounts_bp_check check (discount_bp between 1 and 9000)');
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_category_discounts');
    }
};
