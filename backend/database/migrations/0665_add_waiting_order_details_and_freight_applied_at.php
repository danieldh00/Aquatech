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
 *
 * It was numbered 0663 for a short time on develop, next to another 0663. A database that ran it under that name has the
 * columns already, so they are only added when they are missing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('supplier_price_changes', 'order_qty')) {
            Schema::table('supplier_price_changes', function (Blueprint $table) {
                $table->integer('order_qty')->nullable();
                $table->integer('lead_days')->nullable();
            });
        }
        if (! Schema::hasColumn('shipments', 'freight_applied_at')) {
            Schema::table('shipments', function (Blueprint $table) {
                $table->timestampTz('freight_applied_at')->nullable();
            });
        }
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
