<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Urgent log entries for the health API (Melding: TAK-0314): error level and higher, scrubbed before they are stored,
 * read by GET /health/logs and pruned after 30 days or 5,000 entries. `seq` gives the order and the cursor, so a
 * cursor survives restarts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('health_log_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->bigInteger('seq')->generatedAs()->always();
            $table->string('level', 10);
            $table->timestampTz('logged_at');
            $table->string('message', 500);
            $table->string('fingerprint', 120);
            $table->jsonb('context')->nullable();

            $table->unique(['tenant_id', 'seq']);
            $table->index(['tenant_id', 'logged_at']);
        });

        DB::statement("ALTER TABLE health_log_entries ADD CONSTRAINT health_log_entries_level_check CHECK (level IN ('error', 'critical', 'alert', 'emergency'))");
        DB::statement('ALTER TABLE health_log_entries ENABLE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON health_log_entries USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid) WITH CHECK (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid)");
    }

    public function down(): void
    {
        Schema::dropIfExists('health_log_entries');
    }
};
