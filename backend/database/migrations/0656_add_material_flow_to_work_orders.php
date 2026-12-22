<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The material flow of ADR 0170 (Melding: TAK-0353, TAK-0354, TAK-0356):
 * - a work order can come from a sales order (`web_order_id`, one live work order per order); `order_material` says that
 *   it took the material over, and the order then has the status `werkorder`;
 * - `completed_at`: when it became Gereed, for the result per project;
 * - a registered material line can carry its own price;
 * - `work_order_extras`: the Meerwerk lines with their approval and the invoice they are on;
 * - `work_order_costings`: the nacalculatie, as a concept (changes only) or final (frozen lines);
 * - an invoice with only Meerwerk has the source `meerwerk`.
 * Only adds and widens, so the previous version still runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            $table->foreignUuid('web_order_id')->nullable()->constrained('web_orders')->nullOnDelete();
            $table->string('web_order_number', 40)->nullable();
            $table->boolean('order_material')->default(false);
            $table->timestampTz('completed_at')->nullable();
        });
        // The day an earlier work order became Gereed was never kept: its last change is the best guess.
        DB::statement("UPDATE work_orders SET completed_at = updated_at WHERE status = 'gereed'");
        DB::statement('CREATE UNIQUE INDEX work_orders_web_order_live ON work_orders (web_order_id) WHERE web_order_id IS NOT NULL AND deleted_at IS NULL');

        Schema::table('work_order_materials', function (Blueprint $table) {
            $table->integer('unit_price_cents')->nullable();
            $table->smallInteger('vat_rate')->nullable();
        });

        DB::statement('CREATE INDEX work_orders_completed ON work_orders (tenant_id, completed_at) WHERE completed_at IS NOT NULL');

        // contract: only widens the check; the previous version never writes the new value.
        DB::statement('ALTER TABLE web_orders DROP CONSTRAINT web_orders_status_check');
        DB::statement("ALTER TABLE web_orders ADD CONSTRAINT web_orders_status_check CHECK (status IN ('nieuw', 'werkorder', 'verzonden', 'geannuleerd'))");
        // contract: only widens the check; the previous version never writes the new value.
        DB::statement('ALTER TABLE invoices DROP CONSTRAINT invoices_source_check');
        DB::statement("ALTER TABLE invoices ADD CONSTRAINT invoices_source_check CHECK (source IN ('handmatig', 'webshop', 'offerte', 'werkorder', 'meerwerk', 'import'))");

        Schema::create('work_order_extras', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('work_order_id')->constrained('work_orders')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->string('status', 20)->default('concept');
            $table->foreignUuid('article_id')->nullable()->constrained('articles')->nullOnDelete();
            $table->string('code', 40)->default('');
            $table->string('description', 500);
            $table->string('unit', 12)->default('');
            $table->integer('quantity_hundredths');
            $table->integer('unit_price_cents')->nullable();
            $table->smallInteger('vat_rate')->default(21);
            $table->string('client_id', 64)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('created_by_name', 200)->default('');
            $table->timestampTz('submitted_at')->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->foreignUuid('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['tenant_id', 'work_order_id', 'created_at']);
            $table->index('invoice_id');
            $table->unique(['tenant_id', 'client_id']);
        });
        DB::statement("ALTER TABLE work_order_extras ADD CONSTRAINT work_order_extras_values_check CHECK (kind IN ('artikel', 'uren') AND status IN ('concept', 'verstuurd', 'goedgekeurd', 'niet_doorberekend') AND quantity_hundredths > 0)");
        self::protect('work_order_extras');

        Schema::create('work_order_costings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('work_order_id')->unique()->constrained('work_orders')->cascadeOnDelete();
            $table->string('status', 12)->default('concept');
            $table->integer('revision')->default(1);
            $table->jsonb('lines')->default(DB::raw("'[]'::jsonb"));
            $table->timestampTz('finalized_at')->nullable();
            $table->foreignUuid('finalized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('finalized_by_name', 200)->default('');
            $table->timestampsTz();

            $table->index(['tenant_id', 'status']);
        });
        DB::statement("ALTER TABLE work_order_costings ADD CONSTRAINT work_order_costings_values_check CHECK (status IN ('concept', 'definitief') AND jsonb_typeof(lines) = 'array')");
        self::protect('work_order_costings');
    }

    public function down(): void
    {
        Schema::dropIfExists('work_order_costings');
        Schema::dropIfExists('work_order_extras');
        DB::statement("UPDATE invoices SET source = 'werkorder' WHERE source = 'meerwerk'");
        DB::statement('ALTER TABLE invoices DROP CONSTRAINT invoices_source_check');
        DB::statement("ALTER TABLE invoices ADD CONSTRAINT invoices_source_check CHECK (source IN ('handmatig', 'webshop', 'offerte', 'werkorder', 'import'))");
        DB::statement("UPDATE web_orders SET status = 'nieuw' WHERE status = 'werkorder'");
        DB::statement('ALTER TABLE web_orders DROP CONSTRAINT web_orders_status_check');
        DB::statement("ALTER TABLE web_orders ADD CONSTRAINT web_orders_status_check CHECK (status IN ('nieuw', 'verzonden', 'geannuleerd'))");
        Schema::table('work_order_materials', function (Blueprint $table) {
            $table->dropColumn(['unit_price_cents', 'vat_rate']);
        });
        DB::statement('DROP INDEX IF EXISTS work_orders_web_order_live');
        Schema::table('work_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('web_order_id');
            $table->dropColumn(['web_order_number', 'order_material', 'completed_at']);
        });
    }

    /** Row-level security per organisation (ADR 0162). */
    private static function protect(string $table): void
    {
        DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
        DB::statement("CREATE POLICY tenant_isolation ON {$table} USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid) WITH CHECK (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid)");
    }
};
