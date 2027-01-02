<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Webshop\Orders\WebOrder;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Customer orders for the purchasing tests.
 */
trait CustomerOrderHelpers
{
    private int $orders = 0;

    /**
     * A web order with these lines (article id, ordered quantity, packaging factor).
     *
     * @param  list<array{0: string, 1: int, 2?: int}>  $lines
     */
    private function webOrder(array $lines, string $shipping = 'dpd'): string
    {
        $this->orders++;
        $order = new WebOrder;
        $order->forceFill([
            'number' => 'WEB-2026-'.str_pad((string) $this->orders, 4, '0', STR_PAD_LEFT), 'customer_group' => 'particulier', 'payment_method' => 'rekening',
            'name' => 'Jan Tuin', 'email' => 'jan@example.nl', 'shipping_method' => $shipping, 'prices_excl' => false,
            'address' => ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071AA', 'city' => 'Nunspeet', 'country' => 'NL'],
            'excl_cents' => 1000, 'vat_cents' => 210, 'total_incl_cents' => 1210, 'status' => WebOrder::NEW,
        ])->save();
        foreach ($lines as $index => [$articleId, $qty]) {
            DB::table('web_order_lines')->insert([
                'id' => (string) Str::uuid(), 'tenant_id' => app(Tenancy::class)->id(), 'web_order_id' => $order->id, 'position' => $index + 1,
                'article_id' => $articleId, 'code' => 'C'.$index, 'base_code' => 'C'.$index, 'name' => 'Regel '.$index, 'unit' => 'st', 'qty' => $qty,
                'stock_per' => $lines[$index][2] ?? 1, 'vat_rate' => 21, 'unit_excl_cents' => 100, 'unit_incl_cents' => 121, 'line_excl_cents' => 100 * $qty,
                'line_incl_cents' => 121 * $qty, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $order->id;
    }

    /** Ticks "Laten leveren door leverancier" on an article (the article API itself has its own test below). */
    private function supplierDelivers(string $articleId): void
    {
        DB::table('articles')->where('id', $articleId)->update(['supplier_delivers' => true]);
    }
}
