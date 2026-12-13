<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Own insight counters of the webshop (Melding: TAK-0005): search terms without a result and the days of the purchase
 * funnel. Only counters: nothing about who searched or visited (no address, cookie or account).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_search_misses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('term', 40);
            $table->integer('hits')->default(1);
            $table->timestampTz('first_at');
            $table->timestampTz('last_at');

            $table->unique(['tenant_id', 'term']);
            $table->index(['tenant_id', 'last_at']);
        });

        Schema::create('shop_funnel_days', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->date('day');
            $table->string('step', 24);
            $table->integer('hits')->default(0);

            $table->unique(['tenant_id', 'day', 'step']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_funnel_days');
        Schema::dropIfExists('shop_search_misses');
    }
};
