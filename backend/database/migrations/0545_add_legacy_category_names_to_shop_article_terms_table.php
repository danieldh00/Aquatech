<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The shop category names an article had in the old app (WooCommerce product or the old field "Webshopcategorie"),
 * for display only (domain Webshop): an article without an own category shows in the shop under these names, like the
 * old shop did. They never become the article's category (TAK-0005: the owner assigns those himself). Temporary:
 * goes once every article has an own category.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_article_terms', function (Blueprint $table) {
            $table->jsonb('legacy_category_names')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('shop_article_terms', function (Blueprint $table) {
            $table->dropColumn('legacy_category_names');
        });
    }
};
