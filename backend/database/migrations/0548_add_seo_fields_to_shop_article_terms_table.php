<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Brand and the search engine title and description of an article, as the old article form had them (domain Webshop,
 * with the other shop fields of an article). Empty means: the shop builds them from the name and the description.
 * Only adds nullable columns, so the previous version still reads the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_article_terms', function (Blueprint $table) {
            $table->string('brand', 60)->nullable();
            $table->string('seo_title', 70)->nullable();
            $table->string('seo_description', 160)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('shop_article_terms', function (Blueprint $table) {
            $table->dropColumn(['brand', 'seo_title', 'seo_description']);
        });
    }
};
