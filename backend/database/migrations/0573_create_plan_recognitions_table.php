<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Recognised plans (ADR 0078), as `plan_recognitions` of the old application without the measuring corpus:
 * - source `ai`: the AI answer per drawing, stored under the SHA-256 of the image, the model and the version of the
 *   instruction, so the same drawing gives the same answer and costs nothing the second time; the image itself is
 *   never stored. `samples` = colour counts the planner sends once after that recognition.
 * - source `plan`: the colour counts of an approved plan (one row per plan, removed with the plan).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_recognitions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source', 10);
            $table->string('image_hash', 64)->default('');
            $table->foreignUuid('plan_id')->nullable()->constrained('plans')->cascadeOnDelete();
            $table->string('model', 80)->default('');
            $table->string('version', 20)->default('');
            $table->jsonb('result')->nullable();
            $table->jsonb('samples')->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'image_hash', 'model', 'version', 'created_at']);
            $table->index(['tenant_id', 'created_at']);
        });

        DB::statement("alter table plan_recognitions add constraint plan_recognitions_source_check check (source in ('ai', 'plan'))");
        DB::statement("create unique index plan_recognitions_plan_unique on plan_recognitions (tenant_id, plan_id) where source = 'plan'");
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_recognitions');
    }
};
