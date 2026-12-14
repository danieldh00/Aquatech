<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lead time of a supplier as a range (Melding: TAK-0038): `lead_days` stays the upper bound (all calculations use
 * it), `lead_days_min` is the lower bound; empty means equal to `lead_days`. Only adds, so the previous app version
 * can still read the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('article_suppliers', function (Blueprint $table) {
            $table->integer('lead_days_min')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('article_suppliers', function (Blueprint $table) {
            $table->dropColumn('lead_days_min');
        });
    }
};
