<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Irrigation plans of the Beregeningsplanner (ADR 0075). The drawing itself (areas, elements, sprinklers, zones) is jsonb
 * in `data`; the background image is kept apart in `background`, so lists and the calculation never load it. A plan
 * belongs to a staff member (`owner_id`) or to a customer (`customer_id`); a plan of an anonymous drawing has neither.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('title', 120);
            $table->string('customer_name', 120)->default('');
            $table->string('address', 200)->default('');
            $table->jsonb('data');
            $table->text('background')->nullable();
            // concept, ter_controle or goedgekeurd: a quote may only hang on an approved plan.
            $table->string('review_status', 20)->default('concept');
            $table->string('review_question', 500)->default('');
            $table->timestampTz('review_requested_at')->nullable();
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            // Where a plan came from: '' (planner), 'ai' (AI-koppeling), 'tekening' (anonymous drawing), 'import'.
            $table->string('submitted_via', 20)->default('');
            $table->timestampTz('archived_at')->nullable();
            $table->timestampTz('deleted_at')->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'owner_id', 'updated_at']);
            $table->index(['tenant_id', 'customer_id', 'updated_at']);
            $table->index(['tenant_id', 'review_status', 'updated_at']);
        });

        DB::statement("alter table plans add constraint plans_review_status_check check (review_status in ('concept', 'ter_controle', 'goedgekeurd'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};
