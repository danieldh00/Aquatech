<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Customers (domain Klanten, ADR 0022): a light customer list, no CRM. A customer is its own row, not a user;
 * a customer who may sign in (webshop, portal) has a linked account in `users` via user_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('name', 120);
            $table->string('company_name', 120)->nullable();
            $table->string('email', 200)->nullable();
            $table->string('phone', 40)->nullable();
            $table->text('address')->nullable();
            $table->string('customer_group', 20)->default('particulier');
            $table->string('kvk_number', 8)->nullable();
            $table->string('vat_number', 20)->nullable();
            // Last VIES check of vat_number: geldig, ongeldig or onbereikbaar, with the moment and the name VIES knows.
            $table->string('vat_status', 20)->nullable();
            $table->timestampTz('vat_checked_at')->nullable();
            $table->string('vat_name', 200)->nullable();
            // Set when a webshop customer asks to become a business customer; cleared when the group is decided.
            $table->timestampTz('business_requested_at')->nullable();
            $table->boolean('wholesale')->default(false);
            // Fixed wholesale discount in basis points (1250 = 12,50%), 0 to 5000.
            $table->integer('wholesale_discount_bp')->default(0);
            // Payment term in days; null = the default of the invoice settings.
            $table->smallInteger('payment_days')->nullable();
            $table->string('document_language', 2)->default('nl');
            $table->boolean('reminders_off')->default(false);
            $table->foreignUuid('user_id')->nullable()->unique()->constrained('users')->restrictOnDelete();
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'name']);
        });

        DB::statement("alter table customers add constraint customers_group_check check (customer_group in ('particulier', 'zakelijk'))");
        DB::statement("alter table customers add constraint customers_vat_status_check check (vat_status in ('geldig', 'ongeldig', 'onbereikbaar'))");
        DB::statement('alter table customers add constraint customers_wholesale_discount_check check (wholesale_discount_bp between 0 and 5000)');
        DB::statement('alter table customers add constraint customers_payment_days_check check (payment_days between 0 and 365)');
        DB::statement("alter table customers add constraint customers_language_check check (document_language in ('nl', 'en'))");
        // One customer per e-mail address within the organisation; case does not matter.
        DB::statement('create unique index customers_tenant_email_unique on customers (tenant_id, lower(email)) where email is not null');
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
