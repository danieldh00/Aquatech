<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Price lists of suppliers (ADR 0035):
 * - supplier_price_lists: history of applied lists, with the column choice so the next list of that supplier is
 *   recognised at once;
 * - supplier_prices: per article and supplier the last price from a list (gross, discount, net). The net price also
 *   goes to the supplier link of the article; this row lets the next list see that the article price was changed by
 *   hand since the previous list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_price_lists', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('supplier_id')->constrained('suppliers');
            $table->string('file_name', 200)->default('');
            // Field key to column header, e.g. {"supplier_sku": "Artikelnummer", "gross_price": "Bruto"}.
            $table->jsonb('mapping')->default('{}');
            $table->decimal('discount_pct', 5, 2)->nullable();
            $table->integer('changed')->default(0);
            $table->integer('added')->default(0);
            $table->integer('skipped')->default(0);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['tenant_id', 'supplier_id', 'created_at']);
        });

        Schema::create('supplier_prices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('article_id')->constrained('articles')->cascadeOnDelete();
            $table->foreignUuid('supplier_id')->constrained('suppliers');
            $table->foreignUuid('price_list_id')->nullable()->constrained('supplier_price_lists')->nullOnDelete();
            $table->bigInteger('gross_price_cents')->nullable();
            $table->decimal('discount_pct', 5, 2)->nullable();
            $table->bigInteger('cost_price_cents');
            $table->timestampTz('applied_at');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'article_id', 'supplier_id']);
            $table->index(['tenant_id', 'supplier_id']);
        });
        DB::statement('alter table supplier_prices add constraint supplier_prices_values_check check (cost_price_cents >= 0 and (gross_price_cents is null or gross_price_cents >= 0) and (discount_pct is null or discount_pct between 0 and 100))');
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_prices');
        Schema::dropIfExists('supplier_price_lists');
    }
};
