<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shipments of webshop orders (domain Orderpick, ADR 0055). A pick in the orderpick app makes one shipment with the
 * picked quantities per order line; what is left stays on backorder for a next shipment. The order is shipped when
 * every line is complete. The label of the carrier (DPD) is made once per shipment and kept encrypted, so a reprint
 * never orders a second parcel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('web_order_shipments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('web_order_id')->constrained('web_orders')->cascadeOnDelete();
            $table->smallInteger('number');
            $table->foreignUuid('shipped_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('shipped_by_name', 120)->default('');
            $table->string('carrier', 20);
            $table->string('tracking_code', 40)->nullable();
            $table->text('label_pdf')->nullable();
            $table->timestampTz('label_at')->nullable();
            $table->timestampsTz();

            $table->unique(['web_order_id', 'number']);
            $table->index(['tenant_id', 'created_at']);
        });
        DB::statement('ALTER TABLE web_order_shipments ADD CONSTRAINT web_order_shipments_number_check CHECK (number > 0)');

        Schema::create('web_order_shipment_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('shipment_id')->constrained('web_order_shipments')->cascadeOnDelete();
            $table->foreignUuid('web_order_line_id')->constrained('web_order_lines')->cascadeOnDelete();
            $table->integer('qty');

            $table->unique(['shipment_id', 'web_order_line_id']);
            $table->index(['tenant_id', 'web_order_line_id']);
        });
        DB::statement('ALTER TABLE web_order_shipment_lines ADD CONSTRAINT web_order_shipment_lines_qty_check CHECK (qty > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('web_order_shipment_lines');
        Schema::dropIfExists('web_order_shipments');
    }
};
