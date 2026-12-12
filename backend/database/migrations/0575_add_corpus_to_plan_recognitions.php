<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Measuring corpus of the plan recognition (ADR 0118, `planCorpus` of the old application): with the setting on, an
 * approved plan keeps its drawing (encrypted with the app key) and the final plan in pixels of that drawing, on the
 * row of source `plan` of that plan. Columns are nullable: a row without corpus simply has none. Only added, so the
 * previous version of the app still reads the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plan_recognitions', function (Blueprint $table) {
            $table->text('corpus_image')->nullable();
            $table->integer('corpus_width')->nullable();
            $table->integer('corpus_height')->nullable();
            $table->jsonb('corpus_final')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('plan_recognitions', function (Blueprint $table) {
            $table->dropColumn(['corpus_image', 'corpus_width', 'corpus_height', 'corpus_final']);
        });
    }
};
