<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the sortable columns of the quote list that had none, each with the tenant first (number, status and
 * the update time already have one). Sorting then reads the index in order instead of sorting the whole tenant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->index(['tenant_id', 'title'], 'quotes_tenant_title_sort');
            $table->index(['tenant_id', 'valid_until'], 'quotes_tenant_valid_sort');
            $table->index(['tenant_id', 'total_cents'], 'quotes_tenant_total_sort');
        });
    }

    public function down(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->dropIndex('quotes_tenant_title_sort');
            $table->dropIndex('quotes_tenant_valid_sort');
            $table->dropIndex('quotes_tenant_total_sort');
        });
    }
};
