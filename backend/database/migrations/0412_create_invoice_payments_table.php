<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Online payment of an invoice by the customer (ADR 0053): one row per payment attempt at Mollie. The outcome always
 * comes from Mollie itself; `betaald` is set once. `teruggezet` = a staff member put the invoice back to open on
 * purpose, so a repeated webhook never makes it paid again. Amount in cents.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->string('provider_id', 40);
            $table->string('status', 12)->default('open');
            $table->bigInteger('amount_cents');
            $table->string('checkout_url', 500)->nullable();
            $table->string('method', 40)->nullable();
            $table->string('mode', 10)->nullable();
            $table->timestampTz('paid_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'provider_id']);
            $table->index(['tenant_id', 'invoice_id', 'created_at']);
        });

        DB::statement("ALTER TABLE invoice_payments ADD CONSTRAINT invoice_payments_status_check CHECK (status IN ('open', 'betaald', 'mislukt', 'teruggezet'))");
        DB::statement('ALTER TABLE invoice_payments ADD CONSTRAINT invoice_payments_amount_check CHECK (amount_cents > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_payments');
    }
};
