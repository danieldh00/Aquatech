<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Where a sales order came from (the "Bron" column and filter of Verkoop > Bestellingen): the webshop, a channel the
 * staff enters by hand (WhatsApp, phone, e-mail, counter) or an accepted quote. Existing orders are webshop orders,
 * except those made from a quote. Only adds, so the previous version still reads the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('web_orders', function (Blueprint $table) {
            $table->string('source', 20)->default('webshop');
        });
        DB::statement("UPDATE web_orders SET source = 'offerte' WHERE quote_id IS NOT NULL");
        DB::statement("ALTER TABLE web_orders ADD CONSTRAINT web_orders_source_check CHECK (source IN ('webshop', 'whatsapp', 'telefoon', 'email', 'balie', 'offerte'))");
    }

    public function down(): void
    {
        Schema::table('web_orders', function (Blueprint $table) {
            $table->dropColumn('source');
        });
    }
};
