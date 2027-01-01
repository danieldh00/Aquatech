<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Fabrikantnummer" (Melding: TAK-0643): the number the manufacturer gives an article, next to the article number each
 * supplier uses (article_suppliers.supplier_sku). One number belongs to one article of the organisation; spaces, leading
 * zeros and capitals make no difference (ManufacturerNumber::SQL_KEY). Only adds, so the previous version keeps working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->string('manufacturer_code', 60)->default('');
        });
        DB::statement("CREATE UNIQUE INDEX articles_manufacturer_code_unique ON articles (tenant_id, (ltrim(upper(regexp_replace(manufacturer_code, '\\s', '', 'g')), '0'))) WHERE manufacturer_code <> ''");
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->dropColumn('manufacturer_code');
        });
    }
};
