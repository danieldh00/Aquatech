<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How the stock of an article is shown in the webshop (Melding: TAK-0011, from stock_items.stock_display in the old
 * app): `auto` follows the stock (a sub-article then follows its article group), the other values are a fixed status.
 * `stock_display_days` is the lead time in days of `nalevering`. Only adds, so the previous version still reads the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->string('stock_display', 20)->default('auto');
            $table->smallInteger('stock_display_days')->nullable();
        });
        DB::statement("alter table articles add constraint articles_stock_display_check check (stock_display in ('auto', 'op_voorraad', 'met_aantal', 'nalevering', 'niet_leverbaar', 'samengesteld') and (stock_display_days is null or stock_display_days between 1 and 365) and (stock_display <> 'nalevering' or stock_display_days is not null))");
    }

    public function down(): void
    {
        DB::statement('alter table articles drop constraint if exists articles_stock_display_check');
        Schema::table('articles', function (Blueprint $table) {
            $table->dropColumn(['stock_display', 'stock_display_days']);
        });
    }
};
