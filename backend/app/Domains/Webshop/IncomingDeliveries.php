<?php

namespace App\Domains\Webshop;

use App\Domains\Purchasing\ShopIncomingDeliveries;
use Illuminate\Container\Attributes\Bind;

/**
 * When ordered goods are expected (ADR 0093): the earliest expected date of an open purchase order (ordered or partly
 * received) with something still to come, per article. The domain Inkoop implements it; the shop uses it for the
 * indicative lead time of an article that is not in stock.
 */
#[Bind(ShopIncomingDeliveries::class)]
interface IncomingDeliveries
{
    /**
     * @param  list<string>  $articleIds
     * @param  bool  $atCustomer  for goods a customer already ordered: with the extra working days of the location they arrive at (Melding: TAK-0651)
     * @return array<string, string> the expected date (YYYY-MM-DD) per article id; an article without one is missing
     */
    public function expectedOn(array $articleIds, bool $atCustomer = false): array;
}
