<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The newest version of the version log a user has seen (old preference `seenRelease`). Empty = never looked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('news_reads', function (Blueprint $table) {
            $table->string('seen_release', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('news_reads', function (Blueprint $table) {
            $table->dropColumn('seen_release');
        });
    }
};
