<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What was off the shelf but not booked at the moment of counting, per work order or order (Melding: TAK-0520). Null: counted
 * before this column existed, or not counted yet. Only adds a nullable column, so the previous version still runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_count_lines', function (Blueprint $table) {
            $table->jsonb('off_shelf')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('stock_count_lines', function (Blueprint $table) {
            $table->dropColumn('off_shelf');
        });
    }
};
