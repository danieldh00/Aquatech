<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The payment moments of a quote (ADR 0176, Melding: TAK-0402): one row per instalment. Existing rows do not change: a quote
 * without rows keeps its deposit columns and behaves as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quote_instalments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('quote_id')->constrained('quotes')->cascadeOnDelete();
            $table->smallInteger('position');
            $table->integer('pct_bp');
            $table->string('moment', 40);
            // The name as it was chosen: an own moment can be removed from the settings later.
            $table->string('moment_name', 80);
            $table->date('due_on')->nullable();
            $table->string('description', 120)->nullable();
            $table->jsonb('events');
            $table->foreignUuid('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->timestampTz('reached_at')->nullable();
            $table->timestampTz('noticed_at')->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'quote_id', 'position']);
            $table->index('invoice_id');
        });
        DB::statement('ALTER TABLE quote_instalments ADD CONSTRAINT quote_instalments_values_check CHECK (pct_bp BETWEEN 1 AND 10000 AND position > 0)');
        DB::statement('ALTER TABLE quote_instalments ENABLE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON quote_instalments USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid) WITH CHECK (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid)");

        Schema::table('quotes', function (Blueprint $table) {
            $table->string('payment_schedule', 80)->nullable();
            $table->string('payment_method', 20)->nullable();
        });
        DB::statement("ALTER TABLE quotes ADD CONSTRAINT quotes_payment_method_check CHECK (payment_method IS NULL OR payment_method IN ('overschrijving', 'online'))");

        // One live deposit invoice per quote stays the rule; with payment moments it is one per instalment.
        // contract: only allows more rows; the previous version still runs.
        DB::statement('DROP INDEX invoices_deposit_once');
        DB::statement("CREATE UNIQUE INDEX invoices_deposit_once ON invoices (tenant_id, quote_id, (COALESCE(deposit->>'instalment_id', ''))) WHERE deposit IS NOT NULL AND kind = 'factuur' AND credited_at IS NULL");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX invoices_deposit_once');
        DB::statement("CREATE UNIQUE INDEX invoices_deposit_once ON invoices (tenant_id, quote_id) WHERE deposit IS NOT NULL AND kind = 'factuur' AND credited_at IS NULL");
        Schema::dropIfExists('quote_instalments');
        DB::statement('ALTER TABLE quotes DROP CONSTRAINT IF EXISTS quotes_payment_method_check');
        Schema::table('quotes', function (Blueprint $table) {
            $table->dropColumn(['payment_schedule', 'payment_method']);
        });
    }
};
