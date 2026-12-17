<?php

namespace App\Domains\Webshop\Storefront;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The test addresses of the shop's account pages in Vue (ADR 0154, Melding: TAK-0168): /test/inloggen/,
 * /test/registreren/, /test/wachtwoord-vergeten/, /test/wachtwoord-herstellen/, /test/e-mail-bevestigen/,
 * /test/account/ (with its project lists and quotes) and /test/bestellingen/. Always drawn with SSR, whatever the
 * switch of the real pages says. When drawing fails the visitor goes to the old page.
 */
final class AccountPageController
{
    /** The test page is one folder deeper than the real address: relative links get one extra step up. */
    private const ROOT_PREFIX = '../';

    public function __construct(private readonly ShopPageRenderer $renderer) {}

    /**
     * Renders the test page.
     *
     * @param  Request  $request  The visitor's request.
     * @return Response The page, the storefront's own answer, or a redirect to the old page.
     */
    public function __invoke(Request $request): Response
    {
        $path = CmsPageController::pathOf($request, true);
        $query = ShopPageRenderer::rawQuery($request);

        return $this->renderer->render($request, $path, 'Shop/AccountPage', self::ROOT_PREFIX, true)
            ?? redirect('/'.$path.($query !== null ? '?'.$query : ''), 302);
    }
}
