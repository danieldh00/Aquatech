<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The lower bound of the lead time at "In nalevering", for a range such as 5-10 working days (Melding: TAK-0633).
 * `stock_display_days` stays the upper bound. Null = one number, so every existing value keeps its meaning.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->smallInteger('stock_display_days_min')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->dropColumn('stock_display_days_min');
        });
    }
};
