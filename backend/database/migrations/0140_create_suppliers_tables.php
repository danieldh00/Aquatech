<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Suppliers and their contact persons (domain Suppliers, ADR 0023). Amounts in whole cents (ADR 0016).
 * A supplier with linked articles is archived instead of deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('name', 120);
            $table->string('code', 20)->default('');
            $table->string('contact_name', 120)->default('');
            $table->string('email', 160)->default('');
            // Address purchase orders are mailed to; empty = the general address.
            $table->string('order_email', 160)->default('');
            $table->string('phone', 40)->default('');
            $table->string('website', 200)->default('');
            $table->string('address', 200)->default('');
            $table->string('postal_code', 12)->default('');
            $table->string('city', 80)->default('');
            $table->string('country', 60)->default('Nederland');
            // Our customer number at the supplier.
            $table->string('customer_no', 40)->default('');
            $table->string('vat_no', 20)->default('');
            $table->string('chamber_no', 20)->default('');
            $table->string('iban', 34)->default('');
            $table->integer('payment_days')->nullable();
            $table->bigInteger('min_order_amount_cents')->nullable();
            $table->bigInteger('franco_amount_cents')->nullable();
            $table->decimal('default_discount_pct', 5, 2)->nullable();
            // Price factor of the preferred supplier (ADR 0023); only changed through the price settings.
            $table->decimal('price_factor', 8, 4)->nullable();
            $table->text('notes')->default('');
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'name']);
        });
        DB::statement('create unique index suppliers_tenant_name_unique on suppliers (tenant_id, lower(name))');
        DB::statement('alter table suppliers add constraint suppliers_payment_days_check check (payment_days is null or payment_days between 0 and 365)');
        DB::statement('alter table suppliers add constraint suppliers_discount_check check (default_discount_pct is null or default_discount_pct between 0 and 100)');

        Schema::create('supplier_contacts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('role', 20)->default('overig');
            $table->string('email', 160)->default('');
            $table->string('phone', 40)->default('');
            $table->integer('sort')->default(0);
            $table->timestampsTz();

            $table->index(['tenant_id', 'supplier_id']);
        });
        DB::statement("alter table supplier_contacts add constraint supplier_contacts_role_check check (role in ('inkoop', 'verkoop', 'administratie', 'overig'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_contacts');
        Schema::dropIfExists('suppliers');
    }
};
