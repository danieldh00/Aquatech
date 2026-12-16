<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Where a shipping class comes from (Melding: TAK-0080, ADR 0152): an own class on the article (empty = follows its
 * article group, then its category), an optional quantity switch (from this total quantity in base units another
 * class), a class per packaging (by packaging code, because the packaging list is replaced on every save; empty =
 * follows the article) and a default class per category (empty = follows the category above). Deleting a class sets
 * the references to empty. New nullable columns only, so the previous version is not affected.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->foreignUuid('shipping_class_id')->nullable()->constrained('shipping_classes')->nullOnDelete();
            $table->integer('shipping_switch_qty')->nullable();
            $table->foreignUuid('shipping_switch_class_id')->nullable()->constrained('shipping_classes')->nullOnDelete();
            $table->jsonb('shipping_packaging_classes')->default('{}');
        });
        DB::statement("alter table articles add constraint articles_shipping_switch_check check ((shipping_switch_qty is null) = (shipping_switch_class_id is null) and coalesce(shipping_switch_qty, 2) >= 2 and jsonb_typeof(shipping_packaging_classes) = 'object')");
        Schema::table('item_categories', function (Blueprint $table) {
            $table->foreignUuid('shipping_class_id')->nullable()->constrained('shipping_classes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('item_categories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shipping_class_id');
        });
        DB::statement('alter table articles drop constraint if exists articles_shipping_switch_check');
        Schema::table('articles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shipping_switch_class_id');
            $table->dropConstrainedForeignId('shipping_class_id');
            $table->dropColumn(['shipping_switch_qty', 'shipping_packaging_classes']);
        });
    }
};
