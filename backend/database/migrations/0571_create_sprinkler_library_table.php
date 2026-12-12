<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Own sprinkler bodies and nozzles of the organisation on top of the standard library in the planner core (ADR 0075).
 * Only the rows that differ from the standard; the checked entry is jsonb in `data`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sprinkler_library', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('kind', 10);
            $table->string('key', 120);
            $table->jsonb('data');
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'kind', 'key']);
        });

        DB::statement("alter table sprinkler_library add constraint sprinkler_library_kind_check check (kind in ('body', 'nozzle'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('sprinkler_library');
    }
};
