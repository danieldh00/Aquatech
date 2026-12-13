<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shipments of purchase orders (Melding: TAK-0033, ADR 0145): the physical transport of one or more orders, with the
 * lead-time planning (production, transit, handling), container and bill of lading, and the free time of a container.
 * Dates are `date` columns; the expected delivery date is calculated from them and never stored.
 *
 * Only adds tables, so the previous version still reads the database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('number', 20);
            $table->string('status', 20)->default('gepland');
            $table->string('transport_type', 20)->default('container_40ft');
            $table->string('container_number', 20)->default('');
            $table->string('bill_of_lading', 40)->default('');
            $table->string('shipping_line', 80)->default('');
            $table->string('vessel', 80)->default('');
            $table->string('vessel_imo', 10)->default('');
            $table->string('load_port', 80)->default('');
            $table->string('discharge_port', 80)->default('');
            $table->string('tracking_url', 400)->default('');
            $table->string('product_type', 200)->default('');
            $table->integer('expected_weight_kg')->nullable();
            // Lead-time planning: production start + production days = ready; ready (or departure) + transit days =
            // arrival; arrival + handling days = at our warehouse. A manual date always wins over the calculation.
            $table->date('production_start_on')->nullable();
            $table->integer('production_days')->nullable();
            $table->date('ready_on')->nullable();
            $table->date('departure_on')->nullable();
            $table->integer('transit_days')->nullable();
            $table->date('eta_on')->nullable();
            $table->date('arrival_on')->nullable();
            $table->integer('handling_days')->default(0);
            $table->integer('free_time_days')->nullable();
            $table->text('notes')->default('');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'status']);
        });
        DB::statement("alter table shipments add constraint shipments_status_check check (status in ('gepland', 'onderweg', 'aangekomen', 'ontvangen', 'geannuleerd'))");
        DB::statement("alter table shipments add constraint shipments_type_check check (transport_type in ('container_20ft', 'container_40ft', 'container_45ft', 'megatrailer', 'vrachtwagen', 'anders'))");
        DB::statement('alter table shipments add constraint shipments_days_check check ((production_days is null or production_days >= 0) and (transit_days is null or transit_days >= 0) and handling_days >= 0 and (free_time_days is null or free_time_days >= 0) and (expected_weight_kg is null or expected_weight_kg >= 0))');

        Schema::create('shipment_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('shipment_id')->constrained('shipments')->cascadeOnDelete();
            $table->foreignUuid('order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'shipment_id', 'order_id']);
            $table->index(['tenant_id', 'order_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_orders');
        Schema::dropIfExists('shipments');
    }
};
