<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stock holds of a webshop order (as the old shop had them in `data`): an unpaid online order holds its stock for 30
 * minutes (`stock_hold_until`), an order on account for the days of the payment options (`reserved_until`). When the
 * moment passes the stock is freed (`reservation_released_at`); the order stays and is held again when it is paid or
 * the customer goes to the payment page. Nullable, so the previous app version still reads the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('web_orders', function (Blueprint $table) {
            $table->timestampTz('stock_hold_until')->nullable();
            $table->timestampTz('reserved_until')->nullable();
            $table->timestampTz('reservation_released_at')->nullable();
            $table->index(['tenant_id', 'status', 'stock_hold_until'], 'web_orders_hold_idx');
        });
    }

    public function down(): void
    {
        Schema::table('web_orders', function (Blueprint $table) {
            $table->dropIndex('web_orders_hold_idx');
            $table->dropColumn(['stock_hold_until', 'reserved_until', 'reservation_released_at']);
        });
    }
};
