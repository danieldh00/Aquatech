<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether the customer chose to pay a shop order up front by bank transfer (Melding: TAK-0660). Such an order follows the
 * flow of a prepaid sales order (WebOrder::isPrepaidSale) instead of that of an online payment. Only adds, so the previous
 * version still reads the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('web_orders', function (Blueprint $table) {
            $table->boolean('bank_transfer')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('web_orders', function (Blueprint $table) {
            $table->dropColumn('bank_transfer');
        });
    }
};
