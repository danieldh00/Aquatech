<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Online payments of a webshop order (ADR 0046): one row per payment attempt at the provider (Mollie). The outcome
 * always comes from asking the provider, never from the browser or the webhook body.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('web_order_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('web_order_id')->constrained('web_orders')->cascadeOnDelete();
            $table->string('provider_id', 40)->unique();
            $table->string('status', 20);
            $table->bigInteger('amount_cents');
            $table->string('checkout_url', 500)->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'web_order_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('web_order_payments');
    }
};
