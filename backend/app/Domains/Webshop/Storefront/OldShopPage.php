<?php

namespace App\Domains\Webshop\Storefront;

use Symfony\Component\HttpFoundation\Response;

/**
 * Hands a shop request back to the old Node storefront (ADR 0154, Melding: TAK-0154). nginx answers the header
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
     * Route action for every other address under /product/ (other methods, deeper paths): always the old storefront.
     *
     * @return Response The hand-over answer.
     */
    public function __invoke(): Response
    {
        return self::handOver();
    }
}
