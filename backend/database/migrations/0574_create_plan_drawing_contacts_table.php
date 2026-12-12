<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contact details of a drawing submitted without an account (ADR 0078): who to contact about the plan and the question.
 * Removed with the plan (purge), and a submitted plan that nobody handled within 60 days is removed by the scheduler (AVG).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_drawing_contacts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('plan_id')->constrained('plans')->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('email', 120);
            $table->string('phone', 30)->default('');
            $table->string('address', 300)->default('');
            $table->string('question', 2000)->default('');
            $table->timestampTz('consent_at');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'plan_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_drawing_contacts');
    }
};
