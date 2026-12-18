<?php

namespace App\Domains\Webshop\Storefront;

use Illuminate\Http\Request;
use Inertia\Ssr\Gateway;
use Symfony\Component\HttpFoundation\Response;

/**
 * Draws a shop page with Vue and Inertia SSR (ADR 0154): this app builds the view model (Models\NativeShopPages,
 * Melding: TAK-0183) and the Inertia SSR server renders the Vue page from it. No page data goes to the browser (no
 * hydration), so the HTML equals the old storefront's page.
 */
final class ShopPageRenderer
{
    public function __construct(private readonly Gateway $ssr) {}

    /**
     * Draws a view model with Inertia SSR into a whole page (Melding: TAK-0183: also for a model this app builds itself).
     *
     * @param  Request  $request  The visitor's request.
     * @param  array<mixed>  $model  The view model (frontend/shop/model.ts).
     * @param  string  $component  The Vue page, e.g. Shop/ContactPage.
     * @param  string  $rootPrefix  Extra steps up for relative links: '../' on the test address, '' on the real one.
     * @param  int  $status  The HTTP status of the page: a form shown again after an error keeps its 4xx (Melding: TAK-0179).
     * @param  float  $modelMs  What building or fetching the model cost (milliseconds), for Server-Timing.
     * @return Response|null The page; null when the SSR server could not draw it.
     */
    public function draw(Request $request, array $model, string $component, string $rootPrefix, int $status, float $modelMs): ?Response
    {
        $started = hrtime(true);
        $page = ['component' => $component, 'props' => ['model' => $model, 'rootPrefix' => $rootPrefix], 'url' => $request->getRequestUri(), 'version' => ''];
        $rendered = $this->ssr->dispatch($page);
        if ($rendered === null) {
            return null;
        }
        $html = "<!doctype html>\n<html lang=\"nl\">\n<head>{$rendered->head}</head>\n{$rendered->body}\n</html>\n";
        $response = response($html, $status, ['Content-Type' => 'text/html; charset=utf-8']);
        // Server-Timing (milliseconds): what the view model and the SSR render cost, so the new path can be compared
        // with the old one on the live server (curl -w '%{time_starttransfer}' or the browser's network panel).
        $response->headers->set('Server-Timing', sprintf('model;dur=%.1f, ssr;dur=%.1f', $modelMs, (hrtime(true) - $started) / 1e6));
        // Like the old page (Express): a weak ETag, so a revisit of an unchanged page is a 304 without a body. Not for the
        // answer to a form: that is never a revisit.
        if ($request->isMethodCacheable() && $status === 200) {
            $response->setEtag(hash('xxh128', $html), true);
            $response->isNotModified($request);
        }

        return $response;
    }

    /**
     * The query string exactly as the visitor sent it. Request::getQueryString() sorts and re-encodes it, which the
     * old storefront never does, so an address with the same parameters in another order must stay as it was.
     *
     * @param  Request  $request  The visitor's request.
     * @return string|null The raw query string, null when there is none.
     */
    public static function rawQuery(Request $request): ?string
    {
        $query = $request->server->getString('QUERY_STRING');

        return $query === '' ? null : $query;
    }
}
