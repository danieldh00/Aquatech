<?php

namespace App\Domains\Webshop\Storefront;

use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The test address /test/contact/ of the contact page in Vue (ADR 0154, Melding: TAK-0171): always drawn with SSR,
 * whatever the switch of the real page says.
 * The view model is built by this app (Melding: TAK-0183) unless its emergency switch is off or this is a preview.
 * When drawing fails the visitor goes to the old page.
 */
final class ContactPageController
{
    /** The test page is one folder deeper than the real address: relative links get one extra step up. */
    private const ROOT_PREFIX = '../';

    /** The path of the old page below the shop root. */
    public const PATH = 'contact/';

    public function __construct(private readonly ShopPageRenderer $renderer, private readonly NativeShopPages $native) {}

    /**
     * Renders the test page.
     *
     * @param  Request  $request  The visitor's request.
     * @return Response The page, the storefront's own answer, or a redirect to the old page.
     */
    public function __invoke(Request $request): Response
    {
        $query = ShopPageRenderer::rawQuery($request);

        $page = $this->native->handles($request)
            ? $this->native->contact($request, self::ROOT_PREFIX)
            : $this->renderer->render($request, self::PATH, 'Shop/ContactPage', self::ROOT_PREFIX, true);

        return $page ?? redirect('/'.self::PATH.($query !== null ? '?'.$query : ''), 302);
    }
}
