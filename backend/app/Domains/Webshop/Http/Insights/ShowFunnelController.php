<?php

namespace App\Domains\Webshop\Http\Insights;

use App\Domains\Webshop\Insights\ShopFunnel;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/webshop/funnel?days=: the purchase funnel of the last days (1 to 366, default 30; right beheer).
 */
final class ShowFunnelController
{
    public function __invoke(ShowFunnelRequest $request, ShopFunnel $funnel): JsonResponse
    {

        return new JsonResponse($funnel->report(($request->integer('days') ?: 30)), 200, ['Cache-Control' => 'no-store']);
    }
}
