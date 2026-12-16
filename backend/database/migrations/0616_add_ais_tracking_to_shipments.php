<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ship tracking by AIS (Melding: TAK-0088, TAK-0033). Only adds nullable columns, so the previous version still reads
 * the database. A leg keeps what the AIS feed reported for its vessel (MMSI, ETA, destination, last time seen); the
 * shipment keeps the ETA taken from its last leg, which the schedule uses below a date entered by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipment_legs', function (Blueprint $table) {
            $table->string('mmsi', 12)->nullable();
            $table->timestampTz('ais_eta_at')->nullable();
            $table->string('ais_destination', 40)->default('');
            $table->timestampTz('ais_seen_at')->nullable();
        });
        Schema::table('shipments', function (Blueprint $table) {
            $table->date('ais_eta_on')->nullable();
            $table->timestampTz('ais_seen_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropColumn(['ais_eta_on', 'ais_seen_at']);
        });
        Schema::table('shipment_legs', function (Blueprint $table) {
            $table->dropColumn(['mmsi', 'ais_eta_at', 'ais_destination', 'ais_seen_at']);
        });
    }
};
