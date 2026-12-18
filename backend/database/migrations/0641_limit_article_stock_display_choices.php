<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The stock display choices `met_aantal` and `samengesteld` are removed (Melding: TAK-0156): `auto` now shows the quantity
 * itself. Articles on a removed choice go to `auto`; the check allows only the four remaining choices. The previous app
 * version reads `auto` fine.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('alter table articles drop constraint if exists articles_stock_display_check');
        DB::statement("update articles set stock_display = 'auto', stock_display_days = null where stock_display in ('met_aantal', 'samengesteld')");
        DB::statement("alter table articles add constraint articles_stock_display_check check (stock_display in ('auto', 'op_voorraad', 'nalevering', 'niet_leverbaar') and (stock_display_days is null or stock_display_days between 1 and 365) and (stock_display <> 'nalevering' or stock_display_days is not null))");
    }

    public function down(): void
    {
        DB::statement('alter table articles drop constraint if exists articles_stock_display_check');
        DB::statement("alter table articles add constraint articles_stock_display_check check (stock_display in ('auto', 'op_voorraad', 'met_aantal', 'nalevering', 'niet_leverbaar', 'samengesteld') and (stock_display_days is null or stock_display_days between 1 and 365) and (stock_display <> 'nalevering' or stock_display_days is not null))");
    }
};
