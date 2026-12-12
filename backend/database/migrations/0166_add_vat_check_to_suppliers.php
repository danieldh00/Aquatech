<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Result of the last VIES check of the VAT number of a supplier (Melding: TAK-0024): status, moment and the name
 * VIES knows. Only adds, so the previous app version can still read the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('vat_status', 20)->nullable();
            $table->timestampTz('vat_checked_at')->nullable();
            $table->string('vat_name', 200)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn(['vat_status', 'vat_checked_at', 'vat_name']);
        });
    }
};
