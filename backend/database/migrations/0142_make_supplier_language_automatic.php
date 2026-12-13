<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The language of the purchase order may be empty = automatic (ADR 0128): Dutch in the Netherlands and Belgium,
 * otherwise English. Dutch chosen on purpose then really stays Dutch. Existing 'nl' (the old default) becomes
 * automatic, so the PDF and mail keep the language they had. Only widens: the previous version reads NULL as 'nl'.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('alter table suppliers alter column language drop default');
        DB::statement('alter table suppliers alter column language drop not null');
        DB::table('suppliers')->where('language', 'nl')->update(['language' => null]);
    }

    public function down(): void
    {
        DB::table('suppliers')->whereNull('language')->update(['language' => 'nl']);
        DB::statement('alter table suppliers alter column language set not null');
        DB::statement("alter table suppliers alter column language set default 'nl'");
    }
};
