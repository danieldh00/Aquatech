<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Additional invoice for a change of a paid webshop order (TAK-0041): an invoice can belong to one change of its order
 * (`web_order_change_id`, a plain nullable uuid: the change log lives in another domain, no foreign key). The
 * "one whole-order invoice" index only applies to invoices without a shipment and without a change, and a new index
 * allows one additional invoice per change. Expand only: the previous app version never writes the new column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->uuid('web_order_change_id')->nullable();
        });
        DB::statement('DROP INDEX IF EXISTS invoices_web_order_once');
        // contract: an order may now also have one additional invoice per change next to the whole-order invoice.
        DB::statement('CREATE UNIQUE INDEX invoices_web_order_once ON invoices (tenant_id, web_order_id) WHERE web_order_id IS NOT NULL AND kind = \'factuur\' AND web_order_shipment_id IS NULL AND web_order_change_id IS NULL');
        DB::statement('CREATE UNIQUE INDEX invoices_web_change_once ON invoices (tenant_id, web_order_change_id) WHERE web_order_change_id IS NOT NULL AND kind = \'factuur\'');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS invoices_web_change_once');
        DB::statement('DROP INDEX IF EXISTS invoices_web_order_once');
        DB::statement('CREATE UNIQUE INDEX invoices_web_order_once ON invoices (tenant_id, web_order_id) WHERE web_order_id IS NOT NULL AND kind = \'factuur\' AND web_order_shipment_id IS NULL');
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('web_order_change_id');
        });
    }
};
