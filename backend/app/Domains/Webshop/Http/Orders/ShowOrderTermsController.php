<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Terms\ShopTermsVersion;
use App\Domains\Webshop\Terms\ShopTermsVersions;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/webshop/orders/{order}/terms: the texts the customer agreed to when ordering, as they were then
 * (Melding: TAK-0372). 404 for an order without such a record (entered by staff, or from before).
 */
final class ShowOrderTermsController
{
    public function __invoke(string $order): JsonResponse
    {
        $versionId = WebOrder::query()->whereKey($order)->value('terms_version_id');
        $version = is_string($versionId) ? ShopTermsVersion::query()->find($versionId) : null;
        if ($version === null) {
            return new JsonResponse(['message' => __('webshop.order_not_found'), 'code' => 'not_found'], 404);
        }

        return new JsonResponse(ShopTermsVersions::readable($version));
    }
}
