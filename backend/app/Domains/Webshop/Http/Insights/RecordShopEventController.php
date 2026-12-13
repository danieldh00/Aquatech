<?php

namespace App\Domains\Webshop\Http\Insights;

use App\Domains\Webshop\Insights\ShopFunnel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * POST /api/shop/events: the shop counts a step of the funnel it sees itself (product page, cart, checkout). Only the step
 * is sent: no visitor, address or cookie. The shop reports only for visitors that gave consent and not for staff, previews
 * or robots.
 */
final class RecordShopEventController
{
    public function __invoke(Request $request, ShopFunnel $funnel): JsonResponse
    {
        $request->validate(['step' => ['required', 'string', Rule::in(ShopFunnel::SHOP_STEPS)]]);
        $funnel->count($request->string('step')->toString());

        return new JsonResponse(null, 204);
    }
}
