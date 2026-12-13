<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When the pre-pick packing slip of an order was last printed from Te picken (old app: data.packingSlip.printedAt).
 * Only adds, so the previous version still reads the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('web_orders', function (Blueprint $table) {
            $table->timestampTz('packing_slip_printed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('web_orders', function (Blueprint $table) {
            $table->dropColumn('packing_slip_printed_at');
        });
    }
};
