<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lines of a webshop order (ADR 0046): a snapshot of what was priced when the order was placed. The article may be
 * deleted later; code and name stay. stock_per = base units per ordered unit (packaging factor, 1 without packaging).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('web_order_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('web_order_id')->constrained('web_orders')->cascadeOnDelete();
            $table->smallInteger('position');
            $table->foreignUuid('article_id')->nullable()->constrained('articles')->nullOnDelete();
            $table->string('code', 60);
            $table->string('base_code', 60);
            $table->string('name', 200);
            $table->string('unit', 20);
            $table->integer('qty');
            $table->integer('stock_per')->default(1);
            $table->smallInteger('vat_rate');
            $table->integer('unit_excl_cents');
            $table->integer('unit_incl_cents');
            $table->bigInteger('line_excl_cents');
            $table->bigInteger('line_incl_cents');
            $table->timestampsTz();

            $table->unique(['web_order_id', 'position']);
            $table->index(['tenant_id', 'article_id']);
        });

        DB::statement('ALTER TABLE web_order_lines ADD CONSTRAINT web_order_lines_qty_check CHECK (qty > 0 AND stock_per > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('web_order_lines');
    }
};
