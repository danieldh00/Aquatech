<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Aanvragen (Melding: TAK-0620, ADR 0191): what visitors ask through the contact form of a site, kept so staff can
 * handle it in the app. Per site with its own number. Removed twelve months after it was closed. Only adds, so the
 * previous version still runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inquiries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('site', 30);
            $table->unsignedInteger('sequence');
            $table->string('kind', 30);
            $table->string('name', 120);
            $table->string('email', 254);
            $table->string('phone', 40)->default('');
            $table->string('reference', 40)->default('');
            $table->text('message');
            $table->string('status', 20)->default('nieuw');
            $table->foreignUuid('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignUuid('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->default('');
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'site', 'sequence']);
            $table->index(['tenant_id', 'site', 'status', 'created_at']);
            $table->index(['tenant_id', 'customer_id']);
            $table->index(['tenant_id', 'closed_at']);
        });

        // The last number given out per site. It stays when aanvragen are deleted, so a number never comes back for somebody else.
        Schema::create('inquiry_numbers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('site', 30);
            $table->unsignedInteger('last_number');
            $table->unique(['tenant_id', 'site']);
        });

        DB::statement("ALTER TABLE inquiries ADD CONSTRAINT inquiries_values_check CHECK (site IN ('aquatechshop', 'aquatechservice') AND status IN ('nieuw', 'in_behandeling', 'wacht_op_klant', 'afgehandeld'))");
        DB::statement('CREATE INDEX inquiries_tenant_email_index ON inquiries (tenant_id, lower(email))');
        foreach (['inquiries', 'inquiry_numbers'] as $table) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("CREATE POLICY tenant_isolation ON {$table} USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid) WITH CHECK (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inquiry_numbers');
        Schema::dropIfExists('inquiries');
    }
};
