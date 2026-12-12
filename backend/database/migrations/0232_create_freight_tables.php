<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Freight in the cost price (ADR 0120, as in the old application, TAK-0018):
 * - stock_layers.freight_cents: the freight of the whole received quantity of a layer (cents, excluding VAT), with
 *   its source (geschat, handmatig or factuur). The cost of a layer is the purchase price plus its share of freight;
 *   what was already issued keeps the cost it had;
 * - stock_cost_entries.freight_cents: the freight part of an issue from a layer (exact: the shares add up to the freight
 *   of the layer);
 * - freight_settings: default percentage (basis points) and the freight units with their loading metres;
 * - freight_rules: the rule of an article (also an article group) or a category: a percentage of the purchase value or
 *   a number of units per freight unit;
 * - freight_invoices + freight_invoice_layers: a booked freight invoice and its share per layer.
 *
 * Only additions; the previous version reads the layers as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_layers', function (Blueprint $table) {
            $table->bigInteger('freight_cents')->nullable();
            // Empty (no freight), geschat, handmatig or factuur.
            $table->string('freight_source', 10)->default('');
        });
        DB::statement('alter table stock_layers add constraint stock_layers_freight_check check (freight_cents is null or freight_cents >= 0)');
        DB::statement("alter table stock_layers add constraint stock_layers_freight_source_check check (freight_source in ('', 'geschat', 'handmatig', 'factuur'))");

        Schema::table('stock_cost_entries', function (Blueprint $table) {
            $table->bigInteger('freight_cents')->nullable();
        });

        Schema::create('freight_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->unique()->constrained('tenants');
            // Hundredths of a percent: 300 = 3%.
            $table->integer('default_pct_bp')->default(300);
            // [{key, label, ldm}]; ldm as decimal text.
            $table->jsonb('units')->default('[]');
            $table->timestampsTz();
        });
        DB::statement('alter table freight_settings add constraint freight_settings_pct_check check (default_pct_bp between 0 and 10000)');

        Schema::create('freight_rules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('article_id')->nullable()->constrained('articles')->cascadeOnDelete();
            $table->foreignUuid('category_id')->nullable()->constrained('item_categories')->cascadeOnDelete();
            // percentage or per_eenheid; no row = follows the level above.
            $table->string('mode', 12);
            $table->integer('pct_bp')->nullable();
            $table->decimal('per_quantity', 14, 4)->nullable();
            $table->string('unit', 40)->default('');
            $table->timestampsTz();

            $table->index(['tenant_id', 'article_id']);
            $table->index(['tenant_id', 'category_id']);
        });
        DB::statement("alter table freight_rules add constraint freight_rules_subject_check check ((article_id is null) <> (category_id is null) and mode in ('percentage', 'per_eenheid') and (pct_bp is null or pct_bp between 0 and 10000) and (per_quantity is null or per_quantity > 0))");
        DB::statement('create unique index freight_rules_article_unique on freight_rules (tenant_id, article_id) where article_id is not null');
        DB::statement('create unique index freight_rules_category_unique on freight_rules (tenant_id, category_id) where category_id is not null');

        Schema::create('freight_invoices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('invoice_number', 60);
            $table->string('carrier', 80)->default('');
            $table->date('invoice_date');
            $table->bigInteger('amount_cents');
            $table->string('note', 200)->default('');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('created_by_name', 120)->default('');
            $table->timestampTz('created_at');

            $table->index(['tenant_id', 'invoice_date']);
        });
        DB::statement('alter table freight_invoices add constraint freight_invoices_amount_check check (amount_cents > 0)');
        DB::statement('create unique index freight_invoices_number_unique on freight_invoices (tenant_id, lower(carrier), lower(invoice_number))');

        Schema::create('freight_invoice_layers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('invoice_id')->constrained('freight_invoices')->cascadeOnDelete();
            $table->foreignUuid('layer_id')->constrained('stock_layers');
            $table->foreignUuid('article_id')->constrained('articles');
            $table->bigInteger('amount_cents');
            $table->timestampTz('created_at');

            $table->unique(['invoice_id', 'layer_id']);
            $table->index(['tenant_id', 'layer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('freight_invoice_layers');
        Schema::dropIfExists('freight_invoices');
        Schema::dropIfExists('freight_rules');
        Schema::dropIfExists('freight_settings');
        Schema::table('stock_cost_entries', function (Blueprint $table) {
            $table->dropColumn('freight_cents');
        });
        DB::statement('alter table stock_layers drop constraint if exists stock_layers_freight_source_check');
        DB::statement('alter table stock_layers drop constraint if exists stock_layers_freight_check');
        Schema::table('stock_layers', function (Blueprint $table) {
            $table->dropColumn(['freight_cents', 'freight_source']);
        });
    }
};
