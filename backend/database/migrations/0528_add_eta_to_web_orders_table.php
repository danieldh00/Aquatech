<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The indicative delivery time the shop showed at checkout, kept with the order (old app: data.shipping.eta):
 * {text, min, max, day_type}; min/max null = "op aanvraag". For the confirmation mail and the order page.
 * Only adds, so the previous version still reads the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('web_orders', function (Blueprint $table) {
            $table->jsonb('eta')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('web_orders', function (Blueprint $table) {
            $table->dropColumn('eta');
        });
    }
};
