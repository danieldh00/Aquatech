<?php

namespace App\Domains\Webshop\Storefront;

use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The test address /test/contact/ of the contact page in Vue (ADR 0154, Melding: TAK-0171). The view model is built by
 * this app (Melding: TAK-0183). When drawing fails the visitor goes to the real page.
 */
final class ContactPageController
{
    /** The test page is one folder deeper than the real address: relative links get one extra step up. */
    private const ROOT_PREFIX = '../';

    /** The path of the real page below the shop root. */
    public const PATH = 'contact/';

    public function __construct(private readonly NativeShopPages $native) {}

    /**
     * Renders the test page.
     *
     * @param  Request  $request  The visitor's request.
     * @return Response The page, the shop's own answer, or a redirect to the real page.
     */
    public function __invoke(Request $request): Response
    {
        $query = ShopPageRenderer::rawQuery($request);

        $page = $this->native->contact($request, self::ROOT_PREFIX);

        return $page ?? redirect('/'.self::PATH.($query !== null ? '?'.$query : ''), 302);
    }
}
