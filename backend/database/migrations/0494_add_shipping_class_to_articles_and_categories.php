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
            $table->uuid('shipping_switch_class_id')->nullable();
            $table->jsonb('shipping_packaging_classes')->default('{}');
        });
        // The quantity switch is a pair: deleting its class clears both columns (column-list form, PostgreSQL 15+).
        DB::statement('alter table articles add constraint articles_shipping_switch_class_id_foreign foreign key (shipping_switch_class_id) references shipping_classes (id) on delete set null (shipping_switch_qty, shipping_switch_class_id)');
        DB::statement("alter table articles add constraint articles_shipping_switch_check check ((shipping_switch_qty is null) = (shipping_switch_class_id is null) and coalesce(shipping_switch_qty, 2) >= 2 and jsonb_typeof(shipping_packaging_classes) = 'object') not valid");
        DB::statement('alter table articles validate constraint articles_shipping_switch_check');
        DB::statement('create index articles_shipping_class_index on articles (tenant_id, shipping_class_id) where shipping_class_id is not null');
        DB::statement('create index articles_shipping_switch_class_index on articles (tenant_id, shipping_switch_class_id) where shipping_switch_class_id is not null');
        Schema::table('item_categories', function (Blueprint $table) {
            $table->foreignUuid('shipping_class_id')->nullable()->constrained('shipping_classes')->nullOnDelete();
        });
        DB::statement('create index item_categories_shipping_class_index on item_categories (tenant_id, shipping_class_id) where shipping_class_id is not null');
    }

    public function down(): void
    {
        Schema::table('item_categories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shipping_class_id');
        });
        DB::statement('alter table articles drop constraint if exists articles_shipping_switch_check');
        DB::statement('alter table articles drop constraint if exists articles_shipping_switch_class_id_foreign');
        DB::statement('drop index if exists articles_shipping_class_index');
        DB::statement('drop index if exists articles_shipping_switch_class_index');
        DB::statement('drop index if exists item_categories_shipping_class_index');
        Schema::table('articles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shipping_class_id');
            $table->dropColumn('shipping_switch_class_id');
            $table->dropColumn(['shipping_switch_qty', 'shipping_packaging_classes']);
        });
    }
};
