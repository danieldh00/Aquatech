<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Logboek (ADR 0132): errors, slow requests, failed jobs and monitoring incidents of the organisation, searchable on
 * error code or request id. Texts are cleaned (no secrets, e-mail addresses or IBANs) before they are stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->timestampTz('logged_at');
            $table->string('level', 8);
            $table->string('source', 20);
            $table->string('message', 500);
            $table->string('error_id', 16)->nullable();
            $table->string('request_id', 40)->nullable();
            $table->integer('duration_ms')->nullable();
            $table->jsonb('data')->nullable();

            $table->index(['tenant_id', 'logged_at']);
            $table->index(['tenant_id', 'error_id']);
        });

        DB::statement("ALTER TABLE app_logs ADD CONSTRAINT app_logs_level_check CHECK (level IN ('info', 'warn', 'error'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('app_logs');
    }
};
