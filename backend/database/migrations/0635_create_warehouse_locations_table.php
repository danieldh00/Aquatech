<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Warehouse locations in walking-route order (Melding: TAK-0049): the list of codes the admin keeps in Beheer >
 * Locaties, and an optional location per packaging. Adds only; stock_levels.location stays free text, so the
 * previous version keeps working. A code that is not in the list sorts after the listed ones, naturally.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_locations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('code', 30);
            // Place in the walking route, from 0.
            $table->integer('position')->default(0);
            $table->timestampsTz();

            $table->index(['tenant_id', 'position']);
        });
        DB::statement('create unique index stock_locations_code_unique on stock_locations (tenant_id, lower(code))');

        Schema::table('article_packagings', function (Blueprint $table) {
            // Empty: the location of the article.
            $table->string('location', 60)->default('');
        });
    }

    public function down(): void
    {
        Schema::table('article_packagings', function (Blueprint $table) {
            $table->dropColumn('location');
        });
        Schema::dropIfExists('stock_locations');
    }
};
