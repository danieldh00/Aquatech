<?php

namespace App\Domains\Webshop\Storefront\Forms;

use App\Domains\Webshop\Storefront\ProfilePageController;
use App\Domains\Webshop\Storefront\ShopPageRenderer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * The pages a shop form handled by Laravel can answer instead of a redirect (Melding: TAK-0176): "Pagina niet gevonden"
 * (404) and the neutral page for an order the visitor has no access to, drawn by the Vue account page with the shop's
 * layout, word for word as the old storefront (notFoundPage in storefront-pages.js, guestNoAccessPage in
 * storefront-order-pages.js).
 */
final class ShopFormPages
{
    public function __construct(private readonly ShopPageRenderer $renderer) {}

    /**
     * "Pagina niet gevonden" with status 404.
     *
     * @param  string  $root  Relative path from the address to the shop root.
     */
    public function notFound(Request $request, string $root): Response
    {
        return ProfilePageController::draw($this->renderer, $request, $root, 'Pagina niet gevonden', 'Deze pagina bestaat niet.', ['kind' => 'not-found', 'home' => $root !== '' ? $root : './'], 404, true);
    }

    /**
     * The neutral page for an order without access (the customer paid in another browser, or it is not theirs), status 200.
     *
     * @param  string  $root  Relative path from the address to the shop root.
     */
    public function noOrderAccess(Request $request, string $root): Response
    {
        return ProfilePageController::draw($this->renderer, $request, $root, 'Je bestelling', 'Je bestelling bij', ['kind' => 'no-order-access', 'home' => $root]);
    }

    /**
     * A plain refusal of a form from another site, as the storefront answers it.
     */
    public static function crossSite(): Response
    {
        return response('Verzoek van een andere site geweigerd.', 403, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
    }

    /** Requests per visitor per minute on a shop form without its own limit (the storefront's router-wide limiter). */
    public const VISITOR_MAX_PER_MINUTE = 240;

    /**
     * The storefront's router-wide limit (240 requests per visitor per minute) for a shop form that has no limit of its
     * own; answers as that limiter did (429 JSON with Retry-After).
     *
     * @param  Request  $request  The form request.
     * @param  string  $scope  The form, so the count is kept per form.
     * @return Response|null The refusal, or null when the request may go on.
     */
    public static function visitorLimited(Request $request, string $scope): ?Response
    {
        $key = 'shop-form:'.$scope.':'.ShopFormInput::clientKey((string) $request->ip());
        if (RateLimiter::tooManyAttempts($key, self::VISITOR_MAX_PER_MINUTE)) {
            return response()->json(['error' => 'rate_limited', 'message' => 'Te veel verzoeken, probeer het zo opnieuw.'], 429, [
                'Retry-After' => (string) max(1, RateLimiter::availableIn($key)),
                'Cache-Control' => 'no-store',
            ]);
        }
        RateLimiter::hit($key, 60);

        return null;
    }
}
