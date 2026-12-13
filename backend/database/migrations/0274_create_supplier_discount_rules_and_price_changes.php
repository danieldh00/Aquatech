<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The rest of price lists of suppliers (ADR 0127, from the old TAK-0015). Only additions:
 * - supplier_discount_rules: a purchase discount of a supplier for one article or one category (with its
 *   subcategories); goes before the discount of the list and the supplier's default;
 * - supplier_price_changes: a price from a list with an effective date in the future, at most one per article and
 *   supplier; the hourly round applies it on that day;
 * - supplier_price_lists: the effective date of the list and how many articles it archived.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_discount_rules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('supplier_id')->constrained('suppliers');
            $table->foreignUuid('article_id')->nullable()->constrained('articles')->cascadeOnDelete();
            $table->foreignUuid('category_id')->nullable()->constrained('item_categories')->cascadeOnDelete();
            $table->decimal('discount_pct', 5, 2);
            $table->timestampsTz();

            $table->index(['tenant_id', 'supplier_id']);
        });
        DB::statement('alter table supplier_discount_rules add constraint supplier_discount_rules_target_check check ((article_id is null) <> (category_id is null))');
        DB::statement('alter table supplier_discount_rules add constraint supplier_discount_rules_pct_check check (discount_pct >= 0 and discount_pct < 100)');
        DB::statement('create unique index supplier_discount_rules_article_unique on supplier_discount_rules (tenant_id, supplier_id, article_id) where article_id is not null');
        DB::statement('create unique index supplier_discount_rules_category_unique on supplier_discount_rules (tenant_id, supplier_id, category_id) where category_id is not null');

        Schema::table('supplier_price_lists', function (Blueprint $table) {
            $table->date('effective_on')->nullable();
            $table->integer('archived')->default(0);
        });

        Schema::create('supplier_price_changes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('supplier_id')->constrained('suppliers');
            $table->foreignUuid('article_id')->constrained('articles')->cascadeOnDelete();
            $table->foreignUuid('price_list_id')->nullable()->constrained('supplier_price_lists')->nullOnDelete();
            $table->date('effective_on');
            $table->string('supplier_sku', 60)->default('');
            $table->bigInteger('gross_price_cents')->nullable();
            $table->decimal('discount_pct', 5, 2)->nullable();
            $table->bigInteger('cost_price_cents');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'article_id', 'supplier_id']);
            $table->index(['tenant_id', 'effective_on']);
            $table->index(['tenant_id', 'supplier_id']);
        });
        DB::statement('alter table supplier_price_changes add constraint supplier_price_changes_values_check check (cost_price_cents > 0 and (gross_price_cents is null or gross_price_cents > 0) and (discount_pct is null or discount_pct between 0 and 100))');
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_price_changes');
        Schema::table('supplier_price_lists', function (Blueprint $table) {
            $table->dropColumn(['effective_on', 'archived']);
        });
        Schema::dropIfExists('supplier_discount_rules');
    }
};
