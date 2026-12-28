<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Klanten\CustomerFinder;
use App\Domains\Webshop\Orders\OrderChangeTerms;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\OrderRefused;
use App\Domains\Webshop\Orders\WebOrder;
use Illuminate\Http\JsonResponse;

/**
 * What Nieuwe bestelling fills in from an earlier order (Melding: TAK-0544): the customer, the delivery and the lines. Articles come
 * without a price, so the customer pays today's; `gone` lists what can no longer be ordered. A free text line keeps its
 * price, there is no other. An order of a guest, or of a customer that was archived, comes without a customer.
 */
final class ReorderController
{
    public function __invoke(string $order, OrderChangeTerms $terms, CustomerFinder $customers): JsonResponse
    {
        $found = OrderData::find($order) ?? throw new OrderRefused(404, 'order_not_found');
        $articles = [];
        $free = [];
        foreach ($found->lines->sortBy('position') as $line) {
            if ($line->code === '') {
                // With the VAT shifted every line is stored at 0%; the new order starts without the shift, so at the normal rate.
                $free[] = ['name' => $line->name, 'qty' => $line->qty, 'unit_excl_cents' => $line->unit_excl_cents, 'vat_rate' => $found->vat_shifted ? WebOrder::SHIPPING_VAT_RATE : $line->vat_rate];

                continue;
            }
            // An article added later has a line of its own; the form takes a code once.
            $code = mb_strtoupper($line->code);
            $articles[$code] = ['code' => $line->code, 'name' => $line->name, 'qty' => ($articles[$code]['qty'] ?? 0) + $line->qty];
        }
        $priced = array_change_key_case($articles === [] ? [] : $terms->price(array_map(static fn (array $line): int => $line['qty'], $articles), $terms->buyerOf($found)), CASE_UPPER);
        $customer = $found->customer_id === null ? null : $customers->find($found->customer_id);

        return new JsonResponse([
            'number' => $found->number,
            'customer' => $customer === null ? null : OrderEntryLookupController::customer($customer),
            'address' => $found->address,
            'shipping_method' => $found->shipping_method,
            'lines' => [...array_values(array_intersect_key($articles, $priced)), ...$free],
            'gone' => array_values(array_diff_key($articles, $priced)),
        ]);
    }
}
