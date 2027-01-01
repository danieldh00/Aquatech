<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Search terms and hints per attribute, for reading values from a PDF or photo and for looking them up (Melding: TAK-0642). Empty = none.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('spec_attributes', function (Blueprint $table) {
            $table->text('search_hints')->default('');
        });
    }

    public function down(): void
    {
        Schema::table('spec_attributes', function (Blueprint $table) {
            $table->dropColumn('search_hints');
        });
    }
};
