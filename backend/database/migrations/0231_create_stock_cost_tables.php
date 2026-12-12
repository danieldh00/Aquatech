<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cost price of stock by FIFO (ADR 0030), as in the old application:
 * - stock_layers: every receipt (or count surplus) is a layer with its purchase price per unit; issues take from the
 *   oldest layer first. An unknown price stays empty, never guessed;
 * - stock_cost_entries: per movement which layer it used and against which price (the cost of what went out).
 *
 * Prices per unit in whole cents, excluding VAT (ADR 0016). Freight on layers follows with the domain Inkoop.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_layers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('article_id')->constrained('articles');
            $table->foreignUuid('movement_id')->nullable()->constrained('stock_movements');
            $table->timestampTz('received_at');
            $table->decimal('quantity', 14, 4);
            $table->decimal('remaining', 14, 4);
            $table->bigInteger('unit_cost_cents')->nullable();
            // ontvangst, telling, retour, correctie or beginstand.
            $table->string('source', 12);
            $table->timestampTz('created_at');

            $table->index(['tenant_id', 'article_id', 'received_at']);
        });
        DB::statement('alter table stock_layers add constraint stock_layers_quantity_check check (quantity > 0 and remaining >= 0 and remaining <= quantity and (unit_cost_cents is null or unit_cost_cents >= 0))');
        DB::statement('create index stock_layers_open on stock_layers (tenant_id, article_id) where remaining > 0');

        Schema::create('stock_cost_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('movement_id')->constrained('stock_movements');
            $table->foreignUuid('article_id')->constrained('articles');
            $table->foreignUuid('layer_id')->nullable()->constrained('stock_layers');
            $table->decimal('quantity', 14, 4);
            $table->bigInteger('unit_cost_cents')->nullable();
            $table->timestampTz('created_at');

            $table->index(['tenant_id', 'movement_id']);
            $table->index(['tenant_id', 'layer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_cost_entries');
        Schema::dropIfExists('stock_layers');
    }
};
