<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per request to the AI service (Beheer > Systeem > AI-kosten): who, for which function, which model, the
 * tokens as the service reports them and the cost at the price of that day (micro-dollars and micro-euros), so a later
 * price change never rewrites old requests.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_usage', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->uuid('user_id')->nullable();
            $table->string('feature', 40);
            $table->string('model', 80);
            $table->integer('input_tokens')->default(0);
            $table->integer('output_tokens')->default(0);
            $table->integer('cache_read_tokens')->default(0);
            $table->integer('cache_write_tokens')->default(0);
            $table->bigInteger('cost_usd_micro')->default(0);
            $table->bigInteger('cost_eur_micro')->default(0);
            $table->timestampTz('created_at');

            $table->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage');
    }
};
