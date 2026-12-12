<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Timeline of a plan (ADR 0076): created, changed, deleted, offered for review, approved, reopened. Append-only, like the
 * `history` table of the old application; changes by the same user within 30 minutes are merged into one row.
 * `snapshot` is the drawing at that moment without the background image, so a beheerder can open an older version as a
 * copy. Purging a plan (AVG) empties the snapshot and the texts but keeps that something happened.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_history', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            // No foreign key: the timeline outlives a purged plan.
            $table->uuid('plan_id');
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 20);
            $table->string('title', 120)->default('');
            $table->jsonb('summary');
            $table->jsonb('snapshot')->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'plan_id', 'created_at']);
        });

        DB::statement("alter table plan_history add constraint plan_history_action_check check (action in ('aangemaakt', 'bijgewerkt', 'verwijderd', 'ter_controle', 'goedgekeurd', 'heropend', 'ingediend'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_history');
    }
};
