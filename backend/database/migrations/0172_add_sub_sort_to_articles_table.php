<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The order of the sub-articles of an article group, set by dragging (Melding: TAK-0081). 0 = not set: the sub-article
 * then stays where its code puts it, so nothing changes for existing groups. Only adds, so the previous version still
 * reads the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->integer('sub_sort')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->dropColumn('sub_sort');
        });
    }
};
