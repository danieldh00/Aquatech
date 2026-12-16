<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Push notifications in the mobile app (Melding: TAK-0146, ADR 0153): one row per phone (browser) that allowed
 * notifications for a staff member. The address of the push service and the two keys of the phone are encrypted
 * (APP_KEY); `endpoint_hash` (SHA-256 of the address) finds a phone again without decrypting. Only adds, so the previous
 * version still runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('endpoint_hash', 64);
            $table->text('endpoint');
            $table->text('p256dh');
            $table->text('auth');
            $table->string('label', 80);
            $table->timestampTz('last_sent_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'endpoint_hash']);
            $table->index(['tenant_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
    }
};
