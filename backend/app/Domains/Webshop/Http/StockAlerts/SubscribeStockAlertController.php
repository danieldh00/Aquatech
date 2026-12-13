<?php

namespace App\Domains\Webshop\Http\StockAlerts;

use App\Domains\Webshop\StockAlerts\StockAlerts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/shop/stock-alerts: a visitor asks for a mail when an article is back in stock. A second request for the same
 * article and address counts as done.
 */
final class SubscribeStockAlertController
{
    public function __invoke(Request $request, StockAlerts $alerts): JsonResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:64'], 'email' => ['required', 'email:rfc', 'max:200']]);

        return match ($alerts->subscribe($request->string('code')->toString(), $request->string('email')->toString())) {
            'ok' => new JsonResponse(null, 204),
            'unknown_article' => new JsonResponse(['error' => 'unknown_article'], 404),
            'in_stock' => new JsonResponse(['error' => 'in_stock'], 409),
            default => new JsonResponse(['error' => 'too_many'], 429),
        };
    }
}
