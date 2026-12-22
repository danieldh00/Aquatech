<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Notes about a customer, recorded in the mobile app and handled by a colleague (Melding: TAK-0343): a kind
 * (gesprek, afspraak, klacht, overig), a text (typed or spoken), who wrote it, for which colleague (optional) and
 * whether it is handled. Internal only: customers never see them. Erasing a customer deletes its notes (AVG). Only
 * adds, so the previous version still runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 10);
            $table->string('body', 2000);
            $table->foreignUuid('for_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 12)->default('nieuw');
            $table->timestampTz('handled_at')->nullable();
            $table->foreignUuid('handled_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['tenant_id', 'customer_id', 'created_at']);
            $table->index(['tenant_id', 'status', 'for_user_id', 'created_at']);
        });

        DB::statement("ALTER TABLE customer_notes ADD CONSTRAINT customer_notes_values_check CHECK (kind IN ('gesprek', 'afspraak', 'klacht', 'overig') AND status IN ('nieuw', 'afgehandeld'))");
        DB::statement('ALTER TABLE customer_notes ENABLE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON customer_notes USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid) WITH CHECK (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid)");
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_notes');
    }
};
