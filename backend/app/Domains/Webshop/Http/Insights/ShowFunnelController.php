<?php

namespace App\Domains\Webshop\Http\Insights;

use App\Domains\Webshop\Insights\ShopFunnel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/webshop/funnel?days=: the purchase funnel of the last days (1 to 366, default 30; right beheer).
 */
final class ShowFunnelController
{
    public function __invoke(Request $request, ShopFunnel $funnel): JsonResponse
    {
        $input = $request->validate(['days' => ['nullable', 'integer', 'min:1', 'max:'.ShopFunnel::MAX_RANGE_DAYS]]);

        return new JsonResponse($funnel->report((int) ($input['days'] ?? 30)), 200, ['Cache-Control' => 'no-store']);
    }
}
