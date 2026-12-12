<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * VAT shifted to the buyer on a webshop order (ADR 0092): the flag, the approved VAT number of the business customer
 * and the evidence of the VIES check at the moment of ordering (status, moment, request id, name). Only added columns,
 * so the previous version keeps reading the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('web_orders', function (Blueprint $table) {
            $table->boolean('vat_shifted')->default(false);
            $table->string('vat_number', 40)->nullable();
            $table->jsonb('vat_check')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('web_orders', function (Blueprint $table) {
            $table->dropColumn(['vat_shifted', 'vat_number', 'vat_check']);
        });
    }
};
