<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who made an old code (Melding: TAK-0083): the list "Oude codes" shows date and user. Only adds, so the previous
 * version still reads the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('article_aliases', function (Blueprint $table) {
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('article_aliases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
        });
    }
};
