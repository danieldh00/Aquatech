<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Two small changes for purchasing (Melding: TAK-0532): the pack name on an order line is as long as at the supplier
 * (60, a catalogue change without a rewrite), and the supplier price history knows a price from a receipt or invoice.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('alter table purchase_order_lines alter column pack_name type varchar(60)');
        // contract: this only widens the check; the version before this one never writes the source `inkoop`.
        DB::statement('alter table supplier_price_history drop constraint supplier_price_history_source_check');
        DB::statement("alter table supplier_price_history add constraint supplier_price_history_source_check check (source in ('prijslijst', 'handmatig', 'inkoop'))");
    }

    public function down(): void
    {
        DB::statement("update supplier_price_history set source = 'handmatig' where source = 'inkoop'");
        DB::statement('alter table supplier_price_history drop constraint supplier_price_history_source_check');
        DB::statement("alter table supplier_price_history add constraint supplier_price_history_source_check check (source in ('prijslijst', 'handmatig'))");
        DB::statement('alter table purchase_order_lines alter column pack_name type varchar(40) using left(pack_name, 40)');
    }
};
