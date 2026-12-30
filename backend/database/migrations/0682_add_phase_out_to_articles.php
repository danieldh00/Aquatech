<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Uitlopend" per article (Melding: TAK-0589, ADR 0187): sold until the stock is gone, never bought again.
 * `phase_out_archived` marks what the app archived by itself, so only that comes back by itself. Only adds columns with a
 * default, so the previous version still reads the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->boolean('phase_out')->default(false);
            $table->boolean('phase_out_archived')->default(false);
        });
        // The check after every booking reads only these few articles.
        DB::statement('create index articles_phase_out_index on articles (tenant_id) where phase_out or phase_out_archived');
    }

    public function down(): void
    {
        DB::statement('drop index if exists articles_phase_out_index');
        Schema::table('articles', function (Blueprint $table) {
            $table->dropColumn(['phase_out', 'phase_out_archived']);
        });
    }
};
