<?php

namespace App\Domains\Webshop\Storefront;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hands a shop request back to the old Node storefront (ADR 0154, Melding: TAK-0154), since TAK-0183 only while an
 * emergency switch (shopVue*, shopPhpModels) is off or for a staff preview (?voorbeeld=1). nginx answers the header
 * X-Accel-Redirect with its named location @old_shop, which proxies the same request (address, query, method,
 * headers) to the old app; nothing of this answer reaches the visitor. Should nginx ever be bypassed, the answer
 * itself is a 503 that is never cached or indexed, not an empty page.
 */
final class OldShopPage
{
    /** The named nginx location of the old storefront (ops/docker/web/nginx.conf). */
    public const LOCATION = '@old_shop';

    /**
     * The hand-over answer.
     *
     * @return Response An empty 503 answer with the nginx redirect header.
     */
    public static function handOver(): Response
    {
        return response('', 503, ['X-Accel-Redirect' => self::LOCATION, 'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex']);
    }

    /**
     * Route action for every other address under a shop page prefix (other methods, deeper paths): answered here as the
     * old storefront answered it (Melding: TAK-0183): a redirect to the address with slash or the shop's 404 page.
     *
     * @param  Request  $request  The visitor's request.
     * @return Response The answer.
     */
    public function __invoke(Request $request): Response
    {
        return ShopFallback::answer($request);
    }
}
