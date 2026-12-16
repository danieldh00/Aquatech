<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A conversation in the logbook of a purchase order gets its topic (Melding: TAK-0036): a new date, an agreement, a price
 * or a remark. Empty for status buttons and date changes. Only adds, so the previous version still reads the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_order_events', function (Blueprint $table) {
            $table->string('topic', 20)->default('');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_order_events', function (Blueprint $table) {
            $table->dropColumn('topic');
        });
    }
};
