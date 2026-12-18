<?php

namespace App\Domains\Webshop\Http\StockAlerts;

use App\Domains\Webshop\StockAlerts\StockAlerts;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/shop/stock-alerts: a visitor asks for a mail when an article is back in stock. A second request for the same
 * article and address counts as done.
 */
final class SubscribeStockAlertController
{
    public function __invoke(SubscribeStockAlertRequest $request, StockAlerts $alerts): JsonResponse
    {

        return match ($alerts->subscribe($request->string('code')->toString(), $request->string('email')->toString())) {
            'ok' => new JsonResponse(null, 204),
            'unknown_article' => new JsonResponse(['error' => 'unknown_article'], 404),
            'in_stock' => new JsonResponse(['error' => 'in_stock'], 409),
            default => new JsonResponse(['error' => 'too_many'], 429),
        };
    }
}
