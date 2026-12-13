<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An order made from an accepted quote (ADR 0129): the quote it came from. One order per quote (unique index), so a
 * quote is converted only once. Only adds, so the previous version still reads the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('web_orders', function (Blueprint $table) {
            $table->foreignUuid('quote_id')->nullable()->constrained('quotes')->nullOnDelete();
        });
        DB::statement('CREATE UNIQUE INDEX web_orders_one_per_quote ON web_orders (tenant_id, quote_id) WHERE quote_id IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS web_orders_one_per_quote');
        Schema::table('web_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('quote_id');
        });
    }
};
