<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Why the last mail of a purchase or transport order never left, like `send_error` of quotes and invoices
 * (Melding: TAK-0527).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['purchase_orders', 'shipment_transport_orders'] as $name) {
            Schema::table($name, static function (Blueprint $table): void {
                $table->text('mail_error')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['purchase_orders', 'shipment_transport_orders'] as $name) {
            Schema::table($name, static function (Blueprint $table): void {
                $table->dropColumn('mail_error');
            });
        }
    }
};
