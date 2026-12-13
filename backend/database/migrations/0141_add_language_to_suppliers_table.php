<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The language of the purchase order for a supplier (Melding: TAK-0022, ADR 0128): Dutch, English or German, as in
 * the old app. Only adds, so the previous version still reads the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('language', 2)->default('nl');
        });
        DB::statement("alter table suppliers add constraint suppliers_language_check check (language in ('nl', 'en', 'de'))");
    }

    public function down(): void
    {
        DB::statement('alter table suppliers drop constraint if exists suppliers_language_check');
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn('language');
        });
    }
};
