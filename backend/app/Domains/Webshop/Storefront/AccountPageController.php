<?php

namespace App\Domains\Webshop\Storefront;

use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The test addresses of the shop's account pages in Vue (ADR 0154, Melding: TAK-0168): /test/inloggen/,
 * /test/registreren/, /test/wachtwoord-vergeten/, /test/wachtwoord-herstellen/, /test/e-mail-bevestigen/,
 * /test/account/ (with its project lists and quotes) and /test/bestellingen/. Always drawn with SSR. When drawing fails
 * the visitor goes to the real page.
 */
final class AccountPageController
{
    /** The test page is one folder deeper than the real address: relative links get one extra step up. */
    private const ROOT_PREFIX = '../';

    public function __construct(private readonly NativeShopPages $native) {}

    /**
     * Renders the test page.
     *
     * @param  Request  $request  The visitor's request.
     * @return Response The page, the shop's own answer, or a redirect to the real page.
     */
    public function __invoke(Request $request): Response
    {
        $path = CmsPageController::pathOf($request, true);
        $query = ShopPageRenderer::rawQuery($request);

        $page = $this->native->account($request, $path, self::ROOT_PREFIX);

        return $page ?? redirect('/'.$path.($query !== null ? '?'.$query : ''), 302);
    }
}
