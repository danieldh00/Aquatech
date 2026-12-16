<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Project lists of business customers in the webshop (Melding: TAK-0044): a named, saved cart per customer with a
 * note. Only article code and quantity are kept; prices are always the current customer price. New tables only, so
 * the previous version is not affected.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Renamed from 0618 after a release already ran it: do nothing when the tables exist.
        if (Schema::hasTable('shop_project_lists')) {
            return;
        }

        Schema::create('shop_project_lists', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('note', 1000)->nullable();
            $table->string('status', 20)->default('concept');
            $table->timestampsTz();

            $table->index(['tenant_id', 'customer_id', 'updated_at']);
        });
        DB::statement("alter table shop_project_lists add constraint shop_project_lists_status_check check (status in ('concept', 'offerte_aangevraagd'))");

        Schema::create('shop_project_list_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('project_list_id')->constrained('shop_project_lists')->cascadeOnDelete();
            $table->integer('position');
            $table->string('code', 60);
            $table->integer('qty');
            $table->timestampsTz();

            $table->unique(['project_list_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_project_list_lines');
        Schema::dropIfExists('shop_project_lists');
    }
};
