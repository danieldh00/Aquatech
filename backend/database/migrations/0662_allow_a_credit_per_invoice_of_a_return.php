<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A return of an order with an invoice per delivery gets one credit note per invoice (Melding: TAK-0382): the unique
 * index of 0411 goes from the return to the return and the credited invoice. The previous app version keeps working.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE UNIQUE INDEX invoices_web_return_invoice_once ON invoices (tenant_id, web_return_id, credit_of_id) WHERE web_return_id IS NOT NULL');
        DB::statement('DROP INDEX IF EXISTS invoices_web_return_once');
    }

    public function down(): void
    {
        DB::statement('CREATE UNIQUE INDEX invoices_web_return_once ON invoices (tenant_id, web_return_id) WHERE web_return_id IS NOT NULL');
        DB::statement('DROP INDEX IF EXISTS invoices_web_return_invoice_once');
    }
};
