<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * History of the purchase price of an article itself (Melding: TAK-0118), also for an article without supplier: one
 * row per change with the old and the new price and where it came from (article form, receipt, price list, bulk, ...).
 * Only adds a table, so the previous version still reads the database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('article_cost_history', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('article_id')->constrained('articles')->cascadeOnDelete();
            $table->bigInteger('old_cost_price_cents')->nullable();
            $table->bigInteger('cost_price_cents');
            $table->string('source', 40);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['tenant_id', 'article_id', 'created_at']);
        });
        DB::statement('alter table article_cost_history add constraint article_cost_history_cost_check check (cost_price_cents >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('article_cost_history');
    }
};
