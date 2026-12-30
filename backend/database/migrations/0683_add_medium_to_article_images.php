<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A medium picture (at most 1100 px and 300 kB, made by the browser) for the product page of the webshop (Melding:
 * TAK-0594). Encrypted like the picture itself; empty until the browser has made one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('article_images', function (Blueprint $table) {
            $table->text('medium')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('article_images', function (Blueprint $table) {
            $table->dropColumn('medium');
        });
    }
};
