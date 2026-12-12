<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Seizoensherinneringen (ADR 0102): which customer had which reminder in which year. One row per customer, reminder
 * and year, so a customer gets each reminder at most once a year; a customer who opted out gets a row too (`skipped`),
 * so the hourly round does not look at them again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('season_reminders_sent', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->string('reminder_key', 30);
            $table->smallInteger('year');
            $table->boolean('skipped')->default(false);
            $table->timestampTz('sent_at');

            $table->unique(['tenant_id', 'customer_id', 'reminder_key', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('season_reminders_sent');
    }
};
