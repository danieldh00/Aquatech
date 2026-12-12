<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Purchase orders and their lines (domain Purchasing, ADR 0035). A line keeps a snapshot of code, name, unit and the
 * supplier's article number, so a later change to the article does not rewrite an order. Quantities in the base unit
 * as numeric(14,4) (as in the old application), amounts in whole cents excluding VAT (ADR 0016).
 *
 * Status: concept > besteld > deels_ontvangen > ontvangen, or geannuleerd. Origin: handmatig, voorstel (kept up to date
 * by the automatic proposals, at most one concept per supplier) or ontvangst (created and received in one go).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('number', 20);
            $table->foreignUuid('supplier_id')->constrained('suppliers');
            $table->string('status', 20)->default('concept');
            $table->string('origin', 20)->default('handmatig');
            $table->date('expected_on')->nullable();
            $table->string('supplier_reference', 60)->default('');
            $table->text('notes')->default('');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('ordered_at')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'status', 'created_at']);
            $table->index(['tenant_id', 'supplier_id']);
        });
        DB::statement("alter table purchase_orders add constraint purchase_orders_status_check check (status in ('concept', 'besteld', 'deels_ontvangen', 'ontvangen', 'geannuleerd'))");
        DB::statement("alter table purchase_orders add constraint purchase_orders_origin_check check (origin in ('handmatig', 'voorstel', 'ontvangst'))");
        DB::statement("create unique index purchase_orders_proposal_unique on purchase_orders (tenant_id, supplier_id) where status = 'concept' and origin = 'voorstel'");

        Schema::create('purchase_order_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->foreignUuid('article_id')->constrained('articles');
            $table->integer('position')->default(0);
            $table->string('code', 40);
            $table->string('name', 200);
            $table->string('unit', 20)->default('st');
            $table->string('supplier_sku', 60)->default('');
            $table->decimal('quantity', 14, 4);
            // Empty: no price known (never guessed).
            $table->bigInteger('unit_cost_cents')->nullable();
            $table->decimal('received_quantity', 14, 4)->default(0);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'order_id', 'article_id']);
            $table->index(['tenant_id', 'article_id']);
        });
        DB::statement('alter table purchase_order_lines add constraint purchase_order_lines_values_check check (quantity > 0 and received_quantity >= 0 and (unit_cost_cents is null or unit_cost_cents >= 0))');
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_lines');
        Schema::dropIfExists('purchase_orders');
    }
};
