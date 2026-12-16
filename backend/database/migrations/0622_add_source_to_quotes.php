<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Where a quote came from (Melding: TAK-0044): `webshop` for a quote request from the webshop, empty for a quote an employee
 * made. The list filters on it. Existing webshop requests are recognised by the note the request wrote.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('quotes', 'source')) {
            Schema::table('quotes', function (Blueprint $blueprint) {
                $blueprint->string('source', 20)->nullable();
                $blueprint->index(['tenant_id', 'source']);
            });
        }
        DB::table('quotes')->whereNull('source')->where('internal_note', 'like', 'Bron: Webshop-aanvraag%')->update(['source' => 'webshop']);
    }

    public function down(): void
    {
        Schema::table('quotes', function (Blueprint $blueprint) {
            $blueprint->dropIndex(['tenant_id', 'source']);
            $blueprint->dropColumn('source');
        });
    }
};
