<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Files with a receipt, a purchase order or a freight invoice (Melding: TAK-0677): supplier invoice, packing list, freight
 * invoice, stored encrypted like the other uploads, purchase and freight apart (`block`).
 *
 * A file has exactly one owner. A receipt of "Voorraad boeken" has no row of its own: its movements share the source
 * `bulk-boeken:<batch>`, so that key is the owner (`batch`). Any other receipt without an order is one movement.
 *
 * The single document per order (purchase_order_documents, Melding: TAK-0021) is copied, so every file is in one list.
 * The old table stays for the previous version and can be dropped later.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('batch', 64)->nullable();
            $table->foreignUuid('movement_id')->nullable()->constrained('stock_movements')->cascadeOnDelete();
            $table->foreignUuid('order_id')->nullable()->constrained('purchase_orders')->cascadeOnDelete();
            $table->foreignUuid('freight_invoice_id')->nullable()->constrained('freight_invoices')->cascadeOnDelete();
            $table->string('block', 10);
            $table->string('kind', 20);
            $table->string('name', 200);
            $table->string('mime', 100);
            $table->integer('size');
            $table->string('content_hash', 64);
            $table->text('data');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['tenant_id', 'batch']);
            $table->index(['tenant_id', 'movement_id']);
            $table->index(['tenant_id', 'order_id']);
            $table->index(['tenant_id', 'freight_invoice_id']);
        });
        DB::statement('alter table stock_files add constraint stock_files_owner_check check (num_nonnulls(batch, movement_id, order_id, freight_invoice_id) = 1)');
        DB::statement("alter table stock_files add constraint stock_files_block_check check (block in ('inkoop', 'vracht'))");
        DB::statement('create unique index stock_files_content_unique on stock_files (tenant_id, block, content_hash, coalesce(batch, movement_id::text, order_id::text, freight_invoice_id::text))');
        DB::statement('ALTER TABLE stock_files ENABLE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON stock_files USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid) WITH CHECK (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid)");

        DB::statement("insert into stock_files (id, tenant_id, order_id, block, kind, name, mime, size, content_hash, data, created_by, created_at, updated_at)
            select gen_random_uuid(), tenant_id, order_id, 'inkoop', 'overig', name, 'application/pdf', size, content_hash, data, created_by, created_at, updated_at from purchase_order_documents");
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_files');
    }
};
