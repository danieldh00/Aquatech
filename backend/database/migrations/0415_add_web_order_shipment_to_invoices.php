<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Invoicing an order on account per shipment (TAK-0045): an invoice can now belong to one shipment of its webshop order.
 * `web_order_shipment_id` is a plain nullable uuid (shipments live in another domain, no foreign key, like the other
 * links). The old "one invoice per order" index only applies to invoices without a shipment; a new index allows one
 * invoice per shipment. Expand only: the previous app version still reads the table and never writes the new column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->uuid('web_order_shipment_id')->nullable();
        });
        DB::statement('DROP INDEX IF EXISTS invoices_web_order_once');
        // contract: an order may now have one invoice per shipment next to the old whole-order invoice rule.
        DB::statement('CREATE UNIQUE INDEX invoices_web_order_once ON invoices (tenant_id, web_order_id) WHERE web_order_id IS NOT NULL AND kind = \'factuur\' AND web_order_shipment_id IS NULL');
        DB::statement('CREATE UNIQUE INDEX invoices_web_shipment_once ON invoices (tenant_id, web_order_shipment_id) WHERE web_order_shipment_id IS NOT NULL AND kind = \'factuur\'');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS invoices_web_shipment_once');
        DB::statement('DROP INDEX IF EXISTS invoices_web_order_once');
        DB::statement('CREATE UNIQUE INDEX invoices_web_order_once ON invoices (tenant_id, web_order_id) WHERE web_order_id IS NOT NULL AND kind = \'factuur\'');
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('web_order_shipment_id');
        });
    }
};
