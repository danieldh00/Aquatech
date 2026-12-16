<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * History of the purchase prices of an article per supplier (Melding: TAK-0065): every price that took effect, from a
 * price list or typed on the article with an effective date. Only adds a table, so the previous version still reads
 * the database. Prices applied before this table existed are not in it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_price_history', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('article_id')->constrained('articles')->cascadeOnDelete();
            $table->foreignUuid('supplier_id')->constrained('suppliers');
            $table->foreignUuid('price_list_id')->nullable()->constrained('supplier_price_lists')->nullOnDelete();
            $table->string('source', 20);
            $table->date('effective_on');
            $table->bigInteger('gross_price_cents')->nullable();
            $table->decimal('discount_pct', 5, 2)->nullable();
            $table->bigInteger('cost_price_cents');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['tenant_id', 'article_id', 'effective_on']);
        });
        DB::statement("alter table supplier_price_history add constraint supplier_price_history_source_check check (source in ('prijslijst', 'handmatig'))");
        DB::statement('alter table supplier_price_history add constraint supplier_price_history_cost_check check (cost_price_cents > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_price_history');
    }
};
