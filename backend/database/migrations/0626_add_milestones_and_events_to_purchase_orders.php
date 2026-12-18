<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Status buttons, dates and logbook of a purchase order (Melding: TAK-0036): the dates the supplier confirmed, has the
 * goods ready and shipped them, the last milestone reached, and a logbook of conversations, status and date changes.
 * Only adds, so the previous version still reads the tables.
 *
 * First merged as 0624, which collided with 0624_create_sales_shipments_tables; renamed to 0626. An installation that
 * already ran it under the old name has the columns and table, so every step checks first and the rerun does nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('purchase_orders', 'milestone')) {
            Schema::table('purchase_orders', function (Blueprint $table) {
                $table->date('confirmed_on')->nullable();
                $table->date('ready_on')->nullable();
                $table->date('shipped_on')->nullable();
                $table->string('milestone', 20)->nullable();
            });
        }
        if (Schema::hasTable('purchase_order_events')) {
            return;
        }
        Schema::create('purchase_order_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('supplier_id')->constrained('suppliers');
            $table->foreignUuid('purchase_order_id')->nullable()->constrained('purchase_orders')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('channel', 20)->default('');
            $table->text('body')->default('');
            $table->jsonb('changes')->default('[]');
            $table->timestampTz('occurred_at');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['tenant_id', 'purchase_order_id', 'occurred_at']);
            $table->index(['tenant_id', 'supplier_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_events');
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropColumn(['confirmed_on', 'ready_on', 'shipped_on', 'milestone']);
        });
    }
};
