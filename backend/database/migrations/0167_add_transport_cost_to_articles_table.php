<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Internal transport cost of purchasing per unit (Melding: TAK-0007, ADR 0126): cents excluding VAT, empty = 0. Only
 * recorded and shown in the app; never on the shop, a quote or an invoice. A new freight on a stock layer updates it
 * to the freight per unit of the latest delivery, as in the old app. Only adds, so the previous version still reads
 * the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->bigInteger('transport_cost_cents')->nullable();
        });
        DB::statement('alter table articles add constraint articles_transport_cost_check check (transport_cost_cents is null or transport_cost_cents >= 0)');
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->dropColumn('transport_cost_cents');
        });
    }
};
