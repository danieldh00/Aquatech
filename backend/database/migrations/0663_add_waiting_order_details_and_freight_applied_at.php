<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two additions for purchasing (Melding: TAK-0388). Only nullable columns, so the previous version still runs.
 *
 * - supplier_price_changes: the order quantity and lead time of a price list with a later effective date wait with the
 *   price; null means the list did not name them;
 * - shipments.freight_applied_at: when the freight of this shipment was put on the received goods, so a second shipment
 *   of the same purchase order adds its freight instead of replacing it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_price_changes', function (Blueprint $table) {
            $table->integer('order_qty')->nullable();
            $table->integer('lead_days')->nullable();
        });
        Schema::table('shipments', function (Blueprint $table) {
            $table->timestampTz('freight_applied_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropColumn('freight_applied_at');
        });
        Schema::table('supplier_price_changes', function (Blueprint $table) {
            $table->dropColumn(['order_qty', 'lead_days']);
        });
    }
};
