<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Articles: the catalogue part of the old stock_items (ADR 0023). Stock levels, reservations and cost layers belong
 * to the domain Stock (block 0230) and are added there.
 *
 * An article group (is_group) has options in `options` and orderable sub-articles (group_id + sub_values); it has
 * no stock of its own and is never ordered itself. Amounts in whole cents, excluding VAT (ADR 0016).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('articles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            // A code that has been issued never changes (ADR 0023).
            $table->string('code', 40);
            $table->string('name', 200);
            $table->string('unit', 20)->default('st');
            $table->string('ean', 14)->nullable();
            $table->text('description')->default('');
            $table->text('notes')->default('');
            $table->foreignUuid('category_id')->nullable()->constrained('item_categories');
            $table->foreignUuid('main_group_id')->nullable()->constrained('main_groups');
            $table->foreignUuid('sub_group_id')->nullable()->constrained('sub_groups');
            $table->boolean('is_group')->default(false);
            $table->uuid('group_id')->nullable();
            // Options of a group: [{name, values: [..]}]; values of a sub-article: {option name: value}.
            $table->jsonb('options')->default('[]');
            $table->jsonb('sub_values')->default('{}');
            $table->smallInteger('vat_rate')->default(21);
            $table->string('revenue_group', 40)->default('producten');
            $table->bigInteger('cost_price_cents')->nullable();
            $table->bigInteger('sale_price_cents')->nullable();
            $table->bigInteger('business_price_cents')->nullable();
            // vast = the sale price as entered; factor = cost price x price factor, rounded (follows automatically).
            $table->string('price_mode', 10)->default('vast');
            // Own factor of the article; empty = inherited (preferred supplier > category > default).
            $table->decimal('price_factor', 8, 4)->nullable();
            $table->integer('weight_grams')->nullable();
            $table->decimal('unit_content', 12, 4)->nullable();
            $table->boolean('stock_managed')->default(true);
            $table->jsonb('specifications')->default('[]');
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'group_id']);
            $table->index(['tenant_id', 'category_id']);
            $table->index(['tenant_id', 'sub_group_id']);
            $table->index(['tenant_id', 'name']);
        });
        // Self-reference as a separate statement: the primary key must exist before a foreign key can point at it.
        Schema::table('articles', function (Blueprint $table) {
            $table->foreign('group_id')->references('id')->on('articles');
        });
        DB::statement('create unique index articles_ean_unique on articles (tenant_id, ean) where ean is not null');
        DB::statement("alter table articles add constraint articles_price_mode_check check (price_mode in ('vast', 'factor'))");
        DB::statement('alter table articles add constraint articles_vat_rate_check check (vat_rate in (0, 9, 21))');
        DB::statement('alter table articles add constraint articles_group_check check (not (is_group and group_id is not null))');
        DB::statement('alter table articles add constraint articles_prices_check check ((cost_price_cents is null or cost_price_cents >= 0) and (sale_price_cents is null or sale_price_cents >= 0) and (business_price_cents is null or business_price_cents >= 0))');
    }

    public function down(): void
    {
        Schema::dropIfExists('articles');
    }
};
