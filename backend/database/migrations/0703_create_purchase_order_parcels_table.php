<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The parcels of a purchase order for a customer order (Melding: TAK-0649): the track & trace link, what the carrier
 * says, and what somebody set by hand. Never shown to the customer. The tracking codes that were typed so far become
 * parcels; their old columns stay for the previous version.
 * And the personal link with which the supplier enters those links (Melding: TAK-0650): only the hash is searched on, the
 * token itself is encrypted. Only adds.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_order_parcels', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->string('source', 12)->default('intern');
            $table->string('url', 500)->default('');
            $table->string('number', 50)->default('');
            $table->string('carrier', 20)->default('');
            $table->timestampTz('registered_at')->nullable();
            $table->string('status', 12)->default('');
            $table->string('detail', 80)->default('');
            $table->timestampTz('status_at')->nullable();
            $table->timestampTz('underway_at')->nullable();
            $table->date('expected_on')->nullable();
            $table->string('expected_from', 5)->default('');
            $table->string('expected_to', 5)->default('');
            $table->string('manual_status', 12)->nullable();
            $table->timestampTz('manual_at')->nullable();
            $table->date('manual_expected_on')->nullable();
            $table->timestampTz('checked_at')->nullable();
            $table->string('error', 20)->default('');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['tenant_id', 'order_id']);
            $table->index('order_id');
            $table->index('created_by');
        });
        DB::statement("ALTER TABLE purchase_order_parcels ADD CONSTRAINT purchase_order_parcels_source_check CHECK (source IN ('intern', 'leverancier'))");
        DB::statement("ALTER TABLE purchase_order_parcels ADD CONSTRAINT purchase_order_parcels_status_check CHECK (status IN ('', 'aangemeld', 'onderweg', 'bezorging', 'afhaalpunt', 'bezorgd', 'probleem'))");
        DB::statement("ALTER TABLE purchase_order_parcels ADD CONSTRAINT purchase_order_parcels_manual_check CHECK (manual_status IN ('besteld', 'onderweg', 'bezorgd'))");
        DB::statement("CREATE UNIQUE INDEX purchase_order_parcels_number_unique ON purchase_order_parcels (order_id, number) WHERE number <> ''");
        DB::statement('ALTER TABLE purchase_order_parcels ENABLE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON purchase_order_parcels USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid) WITH CHECK (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid)");

        DB::statement("INSERT INTO purchase_order_parcels (tenant_id, order_id, number, created_at, updated_at)
            SELECT tenant_id, id, upper(regexp_replace(tracking_code, '[^A-Za-z0-9-]', '', 'g')), coalesce(tracking_at, now()), now() FROM purchase_orders
            WHERE web_order_id IS NOT NULL AND status IN ('besteld', 'deels_ontvangen') AND length(regexp_replace(tracking_code, '[^A-Za-z0-9-]', '', 'g')) BETWEEN 5 AND 50");

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->string('supplier_link_hash', 64)->nullable()->unique();
            $table->text('supplier_link_sealed')->nullable();
            $table->timestampTz('supplier_link_expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', fn (Blueprint $table) => $table->dropColumn(['supplier_link_hash', 'supplier_link_sealed', 'supplier_link_expires_at']));
        Schema::dropIfExists('purchase_order_parcels');
    }
};
