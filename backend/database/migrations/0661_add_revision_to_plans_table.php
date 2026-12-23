<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A revision number per plan, one higher on every changed save of the drawing (Melding: TAK-0384). The planner sends the
 * number it opened; an older number is refused, so an old copy in a browser never overwrites a newer drawing. Not
 * `updated_at`: that also moves on a review or on archiving. Only adds a column with a default, so the previous version
 * still runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->integer('revision')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn('revision');
        });
    }
};
