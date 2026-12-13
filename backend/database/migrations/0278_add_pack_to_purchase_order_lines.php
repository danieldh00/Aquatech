<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A purchase order line can be a purchase pack of the supplier (Melding: TAK-0030): its name and how many pieces one
 * pack holds. Quantity and unit cost stay per piece (base unit), so receiving and stock are unchanged. Adds the columns and widens
 * the unique index from article to article plus pack.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_order_lines', function (Blueprint $table) {
            $table->string('pack_name', 40)->default('');
            $table->integer('pack_qty')->nullable();
            // The same article can be on an order once per pack (bag of 10 and box of 40). Pack names are not unique per
            // supplier link (box of 10 and box of 40), so the content is part of the key; loose pieces (null) count as one.
            $table->dropUnique(['tenant_id', 'order_id', 'article_id']);
            $table->unique(['tenant_id', 'order_id', 'article_id', 'pack_name', 'pack_qty'])->nullsNotDistinct();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_order_lines', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'order_id', 'article_id', 'pack_name', 'pack_qty']);
            $table->unique(['tenant_id', 'order_id', 'article_id']);
            $table->dropColumn(['pack_name', 'pack_qty']);
        });
    }
};
