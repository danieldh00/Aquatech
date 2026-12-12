<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Visma eAccounting (ADR 0051). Which invoice and which debtor are in Visma lives in tables of their own, so the
 * invoices and the debtors stay free of the connection. `visma_log` is the log of the connection: short readable
 * messages only, never tokens or full answers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visma_invoices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->string('visma_invoice_id', 64)->nullable();
            $table->string('visma_number', 40)->nullable();
            $table->timestampTz('synced_at')->nullable();
            $table->string('error', 300)->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'invoice_id']);
        });

        Schema::create('visma_customers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('debtor_id')->constrained('debtors')->cascadeOnDelete();
            $table->string('visma_customer_id', 64);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'debtor_id']);
        });

        Schema::create('visma_log', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->timestampTz('created_at');
            $table->timestampTz('last_at');
            $table->string('kind', 20);
            $table->string('direction', 4)->default('');
            $table->boolean('ok');
            $table->string('source', 12)->default('automatisch');
            $table->string('actor', 120)->default('');
            $table->string('reference', 80)->default('');
            $table->string('message', 300)->default('');
            $table->integer('repeat_count')->default(1);

            $table->index(['tenant_id', 'created_at', 'id']);
            $table->index(['tenant_id', 'kind', 'reference', 'created_at']);
            $table->index(['tenant_id', 'last_at']);
        });

        DB::statement("ALTER TABLE visma_log ADD CONSTRAINT visma_log_kind_check CHECK (kind IN ('verbonden', 'verbroken', 'klant', 'factuur', 'opties', 'aanmelding', 'instelling'))");
        DB::statement("ALTER TABLE visma_log ADD CONSTRAINT visma_log_direction_check CHECK (direction IN ('naar', 'van', ''))");
        DB::statement("ALTER TABLE visma_log ADD CONSTRAINT visma_log_source_check CHECK (source IN ('handmatig', 'automatisch'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('visma_log');
        Schema::dropIfExists('visma_customers');
        Schema::dropIfExists('visma_invoices');
    }
};
