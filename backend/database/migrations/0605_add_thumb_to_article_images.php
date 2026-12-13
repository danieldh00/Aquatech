<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A small picture (at most 480 px and 100 kB, made by the browser) for the cards of the webshop. Encrypted like the
 * picture itself; empty until the browser has made one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('article_images', function (Blueprint $table) {
            $table->text('thumb')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('article_images', function (Blueprint $table) {
            $table->dropColumn('thumb');
        });
    }
};
