<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the sortable columns of the invoice list, each with the tenant first. Sorting on a column then reads the
 * index in order instead of sorting the whole tenant, which matters once a tenant has many thousands of invoices.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->index(['tenant_id', 'number_year', 'number_sequence'], 'invoices_tenant_number_sort');
            $table->index(['tenant_id', 'customer_name'], 'invoices_tenant_customer_sort');
            $table->index(['tenant_id', 'due_date'], 'invoices_tenant_due_sort');
            $table->index(['tenant_id', 'total_cents'], 'invoices_tenant_total_sort');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex('invoices_tenant_number_sort');
            $table->dropIndex('invoices_tenant_customer_sort');
            $table->dropIndex('invoices_tenant_due_sort');
            $table->dropIndex('invoices_tenant_total_sort');
        });
    }
};
