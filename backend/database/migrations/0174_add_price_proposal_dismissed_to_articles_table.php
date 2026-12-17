<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Price proposals (Melding: TAK-0165): an article in price mode `factor` whose price by the factor (Kostprijs x factor)
 * differs from its sale price shows a proposal with Overnemen and Negeren. The proposal itself is derived, never stored;
 * Negeren keeps the ignored proposed price here, so the same proposal stays away until the Kostprijs or factor gives
 * another price. Only adds a nullable column, so the previous version still reads the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->bigInteger('price_proposal_dismissed_cents')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->dropColumn('price_proposal_dismissed_cents');
        });
    }
};
