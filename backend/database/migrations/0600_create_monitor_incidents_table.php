<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bewaking (ADR 0116): one row per incident of a check. At most one open incident per check (partial unique index);
 * a resolved incident stays as history until the retention of error lines (logErrorRetentionDays, ADR 0117) removes it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monitor_incidents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('check_key', 60);
            $table->string('severity', 12);
            $table->string('state', 10)->default('open');
            $table->string('title', 200);
            $table->string('message', 500)->default('');
            $table->timestampTz('first_at');
            $table->timestampTz('last_at');
            $table->timestampTz('resolved_at')->nullable();
            $table->integer('occurrences')->default(1);
            $table->timestampTz('notified_at')->nullable();
            $table->timestampTz('reminded_at')->nullable();
            $table->timestampTz('resolved_notified_at')->nullable();
            $table->string('notify_error', 300)->default('');

            $table->index(['tenant_id', 'last_at']);
            $table->index(['tenant_id', 'state', 'resolved_at']);
        });

        DB::statement("ALTER TABLE monitor_incidents ADD CONSTRAINT monitor_incidents_severity_check CHECK (severity IN ('fout', 'waarschuwing'))");
        DB::statement("ALTER TABLE monitor_incidents ADD CONSTRAINT monitor_incidents_state_check CHECK (state IN ('open', 'opgelost'))");
        DB::statement("CREATE UNIQUE INDEX monitor_incidents_one_open ON monitor_incidents (tenant_id, check_key) WHERE state = 'open'");
    }

    public function down(): void
    {
        Schema::dropIfExists('monitor_incidents');
    }
};
