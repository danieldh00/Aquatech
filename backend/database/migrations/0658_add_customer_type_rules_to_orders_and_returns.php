<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rules per customer type (ADR 0173, Melding: TAK-0370, TAK-0371, TAK-0372):
 * - a customer may order on account only when an administrator allowed it (off for everybody, also existing customers),
 *   with an optional maximum outstanding amount;
 * - an order remembers that a private buyer ordered as a business (no cooling-off period), when the terms were
 *   accepted and which version of the texts applied, and who registered a bank payment;
 * - a return can be entered by an employee (`entered_by`);
 * - `shop_terms_versions` keeps the texts (terms, shipping and returns, withdrawal, privacy) as they were at ordering.
 * Only adds, so the previous version still runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('on_account_allowed')->default(false);
            $table->bigInteger('on_account_limit_cents')->nullable();
        });
        DB::statement('ALTER TABLE customers ADD CONSTRAINT customers_on_account_limit_check CHECK (on_account_limit_cents IS NULL OR on_account_limit_cents >= 0)');

        Schema::create('shop_terms_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->integer('number');
            $table->char('hash', 64);
            $table->jsonb('texts');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'number']);
            $table->unique(['tenant_id', 'hash']);
        });
        DB::statement('ALTER TABLE shop_terms_versions ENABLE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON shop_terms_versions USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid) WITH CHECK (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid)");

        Schema::table('web_orders', function (Blueprint $table) {
            $table->boolean('ordered_as_business')->default(false);
            $table->timestampTz('terms_accepted_at')->nullable();
            $table->foreignUuid('terms_version_id')->nullable()->constrained('shop_terms_versions')->nullOnDelete();
            $table->foreignUuid('payment_registered_by')->nullable()->constrained('users')->nullOnDelete();
            // The part of the quote deposit that is taken off this prepaid order: cents incl. VAT per VAT rate.
            $table->jsonb('deposit_deduction')->nullable();
        });

        Schema::table('web_returns', function (Blueprint $table) {
            $table->foreignUuid('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('entered_by_name', 200)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('web_returns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('entered_by');
            $table->dropColumn('entered_by_name');
        });
        Schema::table('web_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payment_registered_by');
            $table->dropConstrainedForeignId('terms_version_id');
            $table->dropColumn(['ordered_as_business', 'terms_accepted_at', 'deposit_deduction']);
        });
        Schema::dropIfExists('shop_terms_versions');
        DB::statement('ALTER TABLE customers DROP CONSTRAINT IF EXISTS customers_on_account_limit_check');
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['on_account_allowed', 'on_account_limit_cents']);
        });
    }
};
