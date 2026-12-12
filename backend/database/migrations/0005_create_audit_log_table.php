<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only audit log for security-relevant events (sign-in, 2FA, password, emergency brake).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_log', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('event', 64)->index();
            // Deliberately no foreign key: an audit entry must outlive its user and may name an unknown id.
            $table->uuid('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->jsonb('context')->nullable();
            $table->timestampTz('occurred_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_log');
    }
};
