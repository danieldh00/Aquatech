<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Articles taken out of the automatic purchase proposals (ADR 0035). The refresh leaves them out until the real stock
 * (on hand minus reserved) is back at or above the minimum, or until someone restores them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_proposal_dismissals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('article_id')->constrained('articles')->cascadeOnDelete();
            $table->timestampTz('dismissed_at');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'article_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_proposal_dismissals');
    }
};
