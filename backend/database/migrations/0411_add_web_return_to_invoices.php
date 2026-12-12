<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The credit note of a completed webshop return (ADR 0052): `web_return_id` links it to the return, one credit note per
 * return. Nullable and added only, so the previous app version still reads the table. A plain uuid column, like the
 * other links: `web_returns` comes later in the order of migrations (block 0480), so no foreign key here (ADR 0050).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->uuid('web_return_id')->nullable();
        });
        DB::statement('CREATE UNIQUE INDEX invoices_web_return_once ON invoices (tenant_id, web_return_id) WHERE web_return_id IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS invoices_web_return_once');
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('web_return_id');
        });
    }
};
