<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shipping data of an article (Melding: TAK-0035): per unit a shape with the measures that fit it, in whole
 * millimetres and grams: [{packaging_code: null|code, shape: stuk|doos|zak|rol, length_mm, width_mm, height_mm,
 * outer_diameter_mm, inner_diameter_mm, weight_grams}]. The entry without packaging code is the base unit; its weight
 * stays in articles.weight_grams (one truth). A packaging is found by its code, so replacing the packaging list keeps
 * the data. Empty = no data of its own (a sub-article then follows its article group).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->jsonb('shipping_specs')->default('[]');
        });
        DB::statement("alter table articles add constraint articles_shipping_specs_check check (jsonb_typeof(shipping_specs) = 'array')");
    }

    public function down(): void
    {
        DB::statement('alter table articles drop constraint if exists articles_shipping_specs_check');
        Schema::table('articles', function (Blueprint $table) {
            $table->dropColumn('shipping_specs');
        });
    }
};
