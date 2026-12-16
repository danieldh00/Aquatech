<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A transport order registered with a carrier link (GO! Express, Melding: TAK-0035): the waybill number, the service
 * and pickup it was registered with, the last status the carrier gave and the label (PDF, encrypted).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipment_transport_orders', function (Blueprint $table) {
            $table->string('carrier_reference', 40)->default('');
            $table->string('carrier_service', 20)->default('');
            $table->date('carrier_pickup_on')->nullable();
            $table->string('carrier_pickup_from', 5)->default('');
            $table->string('carrier_pickup_to', 5)->default('');
            $table->timestampTz('carrier_registered_at')->nullable();
            $table->string('carrier_status', 30)->default('');
            $table->string('carrier_status_text', 200)->default('');
            $table->timestampTz('carrier_status_at')->nullable();
            $table->timestampTz('carrier_checked_at')->nullable();
            $table->text('carrier_label')->nullable();
            $table->index(['tenant_id', 'carrier_reference']);
        });
    }

    public function down(): void
    {
        Schema::table('shipment_transport_orders', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'carrier_reference']);
            $table->dropColumn(['carrier_reference', 'carrier_service', 'carrier_pickup_on', 'carrier_pickup_from', 'carrier_pickup_to', 'carrier_registered_at',
                'carrier_status', 'carrier_status_text', 'carrier_status_at', 'carrier_checked_at', 'carrier_label']);
        });
    }
};
