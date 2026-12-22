<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Adres\Route\DrivingRoute;
use App\Domains\Adres\Route\RouteUnavailable;
use App\Domains\Quotes\QuoteSettings;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/quotes/travel-time: kilometres and minutes by road from the departure address to the work address, there
 * and back (Melding: TAK-0364). Without an answer `travel` is null and `message` says why; the editor then lets the
 * user type both.
 */
final class TravelTimeController
{
    public function __invoke(TravelTimeRequest $request, DrivingRoute $route, QuoteSettings $settings): JsonResponse
    {
        try {
            $travel = $route->roundTrip($settings->get()['departure_address'], $request->string('address')->value());
        } catch (RouteUnavailable $exception) {
            return new JsonResponse(['travel' => null, 'message' => $exception->getMessage()]);
        }

        return new JsonResponse(['travel' => $travel, 'message' => '']);
    }
}
