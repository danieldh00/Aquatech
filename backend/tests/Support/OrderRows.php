<?php

namespace Tests\Support;

use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Bare work order, web order, shipment, quote and plan rows for tests that only need the parent of a link to exist
 * (reservations, stock movements, invoices, purchase orders and work orders have foreign keys to them, Melding: TAK-0199).
 */
trait OrderRows
{
    /** Inserts a minimal open work order and returns its id. */
    private function workOrderRow(?string $id = null): string
    {
        $id ??= (string) Str::uuid();
        DB::table('work_orders')->insert([
            'id' => $id, 'tenant_id' => app(Tenancy::class)->id(), 'number' => 'WO-'.Str::random(10), 'status' => 'open',
            'customer' => '{}', 'data' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    /** Inserts a minimal new web order and returns its id. */
    private function webOrderRow(?string $id = null): string
    {
        $id ??= (string) Str::uuid();
        DB::table('web_orders')->insert([
            'id' => $id, 'tenant_id' => app(Tenancy::class)->id(), 'number' => 'WEB-'.Str::random(10), 'status' => 'nieuw', 'customer_group' => 'particulier',
            'payment_method' => 'online', 'name' => 'Test', 'email' => 'test@example.com', 'address' => '{}', 'shipping_method' => 'dpd', 'prices_excl' => false,
            'excl_cents' => 0, 'vat_cents' => 0, 'total_incl_cents' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    /** Inserts a minimal shipment of a web order and returns its id. */
    private function shipmentRow(string $webOrderId, int $number = 1): string
    {
        $id = (string) Str::uuid();
        DB::table('web_order_shipments')->insert([
            'id' => $id, 'tenant_id' => app(Tenancy::class)->id(), 'web_order_id' => $webOrderId, 'number' => $number, 'carrier' => 'dpd',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    /** Inserts a minimal concept quote and returns its id. */
    private function quoteRow(): string
    {
        $id = (string) Str::uuid();
        DB::table('quotes')->insert([
            'id' => $id, 'tenant_id' => app(Tenancy::class)->id(), 'number' => 'O-'.Str::random(10), 'status' => 'concept', 'customer' => '{}',
            'vat_breakdown' => '[]', 'quote_date' => '2026-12-01', 'valid_until' => '2026-12-31', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    /** Inserts a minimal plan and returns its id. */
    private function planRow(): string
    {
        $id = (string) Str::uuid();
        DB::table('plans')->insert([
            'id' => $id, 'tenant_id' => app(Tenancy::class)->id(), 'title' => 'Tuin', 'data' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }
}
