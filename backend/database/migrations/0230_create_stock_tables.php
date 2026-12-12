<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stock (ADR 0030): the stock part of the old stock_items, the movement log and the reservations.
 * - stock_levels: per article the quantity on hand, the minimum, "order up to" and the location (one per article);
 * - stock_movements: append-only log of every change with the balance after it;
 * - stock_reservations: what an open work order or web order holds; exactly one owner. The foreign keys to work
 *   orders and web orders come with those domains (higher blocks).
 *
 * Quantities are numeric(14,4) in the base unit of the article, as in the old application.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_levels', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('article_id')->constrained('articles')->cascadeOnDelete();
            $table->decimal('on_hand', 14, 4)->default(0);
            $table->decimal('min_qty', 14, 4)->default(0);
            // Empty: twice the minimum.
            $table->decimal('reorder_qty', 14, 4)->nullable();
            $table->string('location', 60)->default('');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'article_id']);
            $table->index(['tenant_id', 'location']);
        });
        DB::statement('alter table stock_levels add constraint stock_levels_minimum_check check (min_qty >= 0 and (reorder_qty is null or reorder_qty >= 0))');

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('article_id')->constrained('articles');
            $table->string('kind', 12);
            $table->decimal('quantity', 14, 4);
            $table->decimal('balance', 14, 4);
            // Where the movement comes from, e.g. handmatig, inkoop:IO2026-0001, telling:TEL2026-001.
            $table->string('source', 80)->default('handmatig');
            $table->string('note', 300)->default('');
            $table->uuid('work_order_id')->nullable();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_name', 120)->default('');
            $table->timestampTz('created_at');

            $table->index(['tenant_id', 'article_id', 'created_at']);
            $table->index(['tenant_id', 'created_at']);
            $table->index(['tenant_id', 'source']);
        });
        DB::statement("alter table stock_movements add constraint stock_movements_kind_check check (kind in ('ontvangst', 'afboeking', 'retour', 'correctie', 'telling'))");

        Schema::create('stock_reservations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('article_id')->constrained('articles');
            $table->uuid('work_order_id')->nullable();
            $table->uuid('web_order_id')->nullable();
            $table->decimal('quantity', 14, 4);
            $table->timestampsTz();

            $table->index(['tenant_id', 'article_id']);
        });
        DB::statement('alter table stock_reservations add constraint stock_reservations_one_owner check (num_nonnulls(work_order_id, web_order_id) = 1)');
        DB::statement('alter table stock_reservations add constraint stock_reservations_quantity_check check (quantity > 0)');
        DB::statement('create unique index stock_reservations_work_order on stock_reservations (tenant_id, work_order_id, article_id) where work_order_id is not null');
        DB::statement('create unique index stock_reservations_web_order on stock_reservations (tenant_id, web_order_id, article_id) where web_order_id is not null');
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_reservations');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_levels');
    }
};
