<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shipment units of a transport order (Melding: TAK-0035): [{kind: europallet|blokpallet|colli|envelop|anders,
 * quantity, length_mm, width_mm, height_mm, weight_grams (per piece), contents, parts: [...]}]. `parts` keeps the
 * pieces a merged collo was made of, so merging can be undone. Empty = no units entered.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipment_transport_orders', function (Blueprint $table) {
            $table->jsonb('units')->default('[]');
        });
        DB::statement("alter table shipment_transport_orders add constraint shipment_transport_orders_units_check check (jsonb_typeof(units) = 'array')");
    }

    public function down(): void
    {
        DB::statement('alter table shipment_transport_orders drop constraint if exists shipment_transport_orders_units_check');
        Schema::table('shipment_transport_orders', function (Blueprint $table) {
            $table->dropColumn('units');
        });
    }
};
