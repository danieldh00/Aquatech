<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A packaging code may be as long as an article code (Melding: TAK-0010): "ATN.PF230V13A-D12" did not fit in 10
 * characters. Only widens the column, so the previous version still reads the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('alter table article_packagings alter column code type varchar(40)');
    }

    public function down(): void
    {
        DB::statement('alter table article_packagings alter column code type varchar(10)');
    }
};
