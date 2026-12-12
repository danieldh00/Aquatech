<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What hangs on an article (ADR 0023):
 * - article_aliases: old numbers and other search names, unique per organisation;
 * - article_suppliers: supplier, its article number, purchase price and order multiple; at most one preferred;
 * - article_packagings: packagings in the base unit, optionally a packaging of packagings (at most 3 levels).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('article_aliases', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('article_id')->constrained('articles')->cascadeOnDelete();
            $table->string('alias', 40);
            $table->string('kind', 10)->default('oud');
            $table->timestampsTz();

            $table->index(['tenant_id', 'article_id']);
        });
        DB::statement('create unique index article_aliases_alias_unique on article_aliases (tenant_id, lower(alias))');
        DB::statement("alter table article_aliases add constraint article_aliases_kind_check check (kind in ('oud', 'ean', 'overig'))");

        Schema::create('article_suppliers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('article_id')->constrained('articles')->cascadeOnDelete();
            $table->foreignUuid('supplier_id')->constrained('suppliers');
            $table->string('supplier_sku', 60)->default('');
            // Empty: the cost price of the article.
            $table->bigInteger('cost_price_cents')->nullable();
            $table->integer('order_qty')->default(1);
            $table->integer('lead_days')->nullable();
            $table->boolean('preferred')->default(false);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'article_id', 'supplier_id']);
            $table->index(['tenant_id', 'supplier_id']);
        });
        DB::statement('create unique index article_suppliers_preferred_unique on article_suppliers (tenant_id, article_id) where preferred');
        DB::statement('alter table article_suppliers add constraint article_suppliers_values_check check (order_qty >= 1 and (cost_price_cents is null or cost_price_cents >= 0) and (lead_days is null or lead_days between 0 and 365))');

        Schema::create('article_packagings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('article_id')->constrained('articles')->cascadeOnDelete();
            $table->string('code', 10);
            $table->string('name', 60);
            $table->uuid('parent_id')->nullable();
            $table->integer('parent_qty')->nullable();
            // Number of base units in this packaging, derived when saving (also for a packaging of packagings).
            $table->integer('factor');
            // Empty: factor x the price per unit.
            $table->bigInteger('sale_price_cents')->nullable();
            $table->bigInteger('business_price_cents')->nullable();
            $table->string('ean', 14)->nullable();
            $table->string('audience', 12)->default('iedereen');
            $table->boolean('active')->default(true);
            $table->integer('sort')->default(0);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'article_id', 'code']);
        });
        // Self-reference as a separate statement: the primary key must exist before a foreign key can point at it.
        Schema::table('article_packagings', function (Blueprint $table) {
            $table->foreign('parent_id')->references('id')->on('article_packagings')->nullOnDelete();
        });
        DB::statement('create unique index article_packagings_ean_unique on article_packagings (tenant_id, ean) where ean is not null');
        DB::statement("alter table article_packagings add constraint article_packagings_values_check check (factor >= 2 and audience in ('iedereen', 'zakelijk', 'groothandel'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('article_packagings');
        Schema::dropIfExists('article_suppliers');
        Schema::dropIfExists('article_aliases');
    }
};
