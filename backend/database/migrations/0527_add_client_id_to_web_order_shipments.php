<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The key a pick carries from the device (ADR 0142 follow-up). A pick sent twice (offline queue retry after a lost
 * answer) finds its first shipment by this key instead of booking the stock again. Empty = pick without key.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('web_order_shipments', function (Blueprint $table) {
            $table->uuid('client_id')->nullable();
            $table->unique(['web_order_id', 'client_id']);
        });
    }

    public function down(): void
    {
        Schema::table('web_order_shipments', function (Blueprint $table) {
            $table->dropUnique(['web_order_id', 'client_id']);
            $table->dropColumn('client_id');
        });
    }
};
