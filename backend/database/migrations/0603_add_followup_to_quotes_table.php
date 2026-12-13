<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Quote follow-up (ADR 0133): how many reminders a sent quote has had and when the last one went, so a reminder is
 * never sent twice. The partial index serves the hourly round: only sent quotes without an answer are looked at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->smallInteger('followup_count')->default(0);
            $table->timestampTz('followup_at')->nullable();
        });
        DB::statement("CREATE INDEX quotes_followup_due ON quotes (tenant_id, sent_at) WHERE status = 'verzonden' AND deleted_at IS NULL");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS quotes_followup_due');
        Schema::table('quotes', function (Blueprint $table) {
            $table->dropColumn(['followup_count', 'followup_at']);
        });
    }
};
