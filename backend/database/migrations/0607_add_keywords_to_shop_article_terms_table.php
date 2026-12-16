<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Search keywords of an article (synonyms, misspellings, trade names): comma separated free text that only the shop
 * search reads and no customer sees (Melding: TAK-0039). Only adds a nullable column, so the previous version still
 * reads the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_article_terms', function (Blueprint $table) {
            $table->string('keywords', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('shop_article_terms', function (Blueprint $table) {
            $table->dropColumn('keywords');
        });
    }
};
