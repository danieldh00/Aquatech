<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pump curves that are filled in by themselves for a new sub-article (Melding: TAK-0668):
 * - note: why somebody has to look at the points, or why there are none; such a curve is not in the webshop.
 * - pending: the PDF of the main product is being read for this article.
 * Only adds, so the previous version keeps working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('article_pump_curves', function (Blueprint $table) {
            $table->string('note', 300)->default('');
            $table->boolean('pending')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('article_pump_curves', function (Blueprint $table) {
            $table->dropColumn(['note', 'pending']);
        });
    }
};
