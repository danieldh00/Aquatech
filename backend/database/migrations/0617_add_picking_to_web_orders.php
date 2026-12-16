<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Picking status on a webshop order (Melding: TAK-0042): when picking was started and by whom (the order is then locked
 * for edits) and when it was finished ("Gepickt"). Only adds nullable columns, so the previous version still reads the
 * database. The user id is a plain uuid: no foreign key (the audit trail keeps the name).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('web_orders', function (Blueprint $table) {
            $table->timestampTz('picking_started_at')->nullable();
            $table->uuid('picking_started_by')->nullable();
            $table->timestampTz('picked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('web_orders', function (Blueprint $table) {
            $table->dropColumn(['picking_started_at', 'picking_started_by', 'picked_at']);
        });
    }
};
