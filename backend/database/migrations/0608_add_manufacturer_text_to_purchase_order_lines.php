<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A purchase order line keeps a snapshot of the product name at the manufacturer and the note for the manufacturer
 * from the supplier block of the article (Melding: TAK-0086, part of TAK-0030). Only adds, so the previous app
 * version can still read the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_order_lines', function (Blueprint $table) {
            $table->string('supplier_product_name', 200)->default('');
            $table->string('supplier_note', 1000)->default('');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_order_lines', function (Blueprint $table) {
            $table->dropColumn(['supplier_product_name', 'supplier_note']);
        });
    }
};
