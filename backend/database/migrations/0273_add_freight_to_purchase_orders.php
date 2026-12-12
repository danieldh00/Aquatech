<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Freight on a receipt slip (ADR 0120, as in the old application, TAK-0020): the freight amount that is on the slip of
 * goods received without a freight invoice yet (cents, excluding VAT) and a note. The spread itself is on the stock
 * layers (migration 0232). Only additions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->bigInteger('freight_cents')->nullable();
            $table->string('freight_note', 200)->default('');
        });
        DB::statement('alter table purchase_orders add constraint purchase_orders_freight_check check (freight_cents is null or freight_cents >= 0)');
    }

    public function down(): void
    {
        DB::statement('alter table purchase_orders drop constraint if exists purchase_orders_freight_check');
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropColumn(['freight_cents', 'freight_note']);
        });
    }
};
