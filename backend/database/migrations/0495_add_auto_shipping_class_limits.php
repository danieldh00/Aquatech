<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Automatic shipping class (Melding: TAK-0153, ADR 0152): per class an optional maximum weight, girth (L + 2W + 2H)
 * and length (empty = no limit on that point), and per article whether its class is chosen automatically from its
 * weight and measures (the new default) or follows its article group or category. A class set by hand still wins.
 * Only nullable columns and a column with a default: the previous version keeps working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipping_classes', function (Blueprint $table) {
            $table->integer('max_weight_grams')->nullable();
            $table->integer('max_girth_mm')->nullable();
            $table->integer('max_length_mm')->nullable();
        });
        DB::statement('alter table shipping_classes add constraint shipping_classes_limits_check check (coalesce(max_weight_grams, 1) > 0 and coalesce(max_girth_mm, 1) > 0 and coalesce(max_length_mm, 1) > 0)');
        Schema::table('articles', function (Blueprint $table) {
            $table->boolean('shipping_class_auto')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->dropColumn('shipping_class_auto');
        });
        DB::statement('alter table shipping_classes drop constraint if exists shipping_classes_limits_check');
        Schema::table('shipping_classes', function (Blueprint $table) {
            $table->dropColumn(['max_weight_grams', 'max_girth_mm', 'max_length_mm']);
        });
    }
};
