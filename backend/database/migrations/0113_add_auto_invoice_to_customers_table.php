<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customers (domain Klanten, TAK-0045): per customer whether invoices of webshop orders are made final and mailed
 * automatically. Default on; off leaves the invoice a concept. Additive, so the previous app version keeps working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('auto_invoice')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('auto_invoice');
        });
    }
};
