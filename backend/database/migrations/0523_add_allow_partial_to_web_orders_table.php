<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether an order may be delivered in parts (Melding: TAK-0023, from data.allowPartial in the old app). On (default):
 * the picker may leave lines on backorder and ship the rest. Off: the order is shipped in one go or not at all. Only
 * adds, so the previous version still reads the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('web_orders', function (Blueprint $table) {
            $table->boolean('allow_partial')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('web_orders', function (Blueprint $table) {
            $table->dropColumn('allow_partial');
        });
    }
};
