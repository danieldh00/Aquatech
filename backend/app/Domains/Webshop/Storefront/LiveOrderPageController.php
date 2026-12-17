<?php

namespace App\Domains\Webshop\Storefront;

use App\Domains\Webshop\Storefront\Forms\CheckoutPage;
use App\Domains\Webshop\Storefront\Forms\ShopCaptcha;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The real checkout and order pages of the shop (ADR 0154, Melding: TAK-0179): /afrekenen/ and /bestelling/<id>/.
 * They are drawn with Vue and SSR while the switch `shopVueCheckout` is on (the default; the switch is only an emergency
 * stop). The page itself (GET) with the switch off, an address without trailing slash (the old storefront redirects it)
 * or a failure goes to the old storefront for the same request (OldShopPage).
 *
 * The checkout page gets its money (shipping options, totals, payment methods) from PHP (Forms\CheckoutPage) and its
 * form is handled by Forms\CheckoutFormController (Melding: TAK-0181), like the other order forms in Storefront/Forms.
 *
 * The planner sign-up page /planner/ and its form use the same flow as an account page: their routes pass the Vue page
 * and the switch (`shopVueAccount`) as route defaults `component` and `switch`.
 */
final class LiveOrderPageController
{
    /** The Vue page of the checkout and order addresses, unless the route names another (route default `component`). */
    private const COMPONENT = 'Shop/OrderPage';

    /** The switch of the checkout and order addresses, unless the route names another (route default `switch`). */
    private const SWITCH = 'shopVueCheckout';

    public function __construct(private readonly ShopPageRenderer $renderer, private readonly ShopSwitch $switch) {}

    /**
     * Renders the page, or hands the request to the old storefront.
     *
     * @param  Request  $request  The visitor's request.
     * @return Response The page, the storefront's own answer, or the hand-over to the old page.
     */
    public function show(Request $request): Response
    {
        if (! str_ends_with((string) parse_url($request->getRequestUri(), PHP_URL_PATH), '/') || ! $this->switch->on(self::switchOf($request))) {
            return OldShopPage::handOver();
        }

        $path = CmsPageController::pathOf($request, false);
        if ($path === CheckoutPage::PATH) {
            return app(CheckoutPage::class)->show($request, '', false) ?? OldShopPage::handOver();
        }

        return $this->renderer->render($request, $path, self::componentOf($request), '', false, null, true, self::captchaOf($request)) ?? OldShopPage::handOver();
    }

    /**
     * The Vue page of this route.
     *
     * @param  Request  $request  The visitor's request.
     * @return string The component, e.g. Shop/OrderPage.
     */
    public static function componentOf(Request $request): string
    {
        $component = $request->route('component');

        return is_string($component) ? $component : self::COMPONENT;
    }

    /**
     * The captcha whose site key the page's form carries: the new stack's for a page whose form Laravel handles itself
     * (route default `captcha` = own, Melding: TAK-0181), else null (the storefront's, which checks its own forms).
     *
     * @param  Request  $request  The visitor's request.
     */
    public static function captchaOf(Request $request): ?ShopCaptcha
    {
        return $request->route('captcha') === 'own' ? app(ShopCaptcha::class) : null;
    }

    /**
     * The switch of this route.
     *
     * @param  Request  $request  The visitor's request.
     * @return string The setting key, e.g. shopVueCheckout.
     */
    private static function switchOf(Request $request): string
    {
        $switch = $request->route('switch');

        return is_string($switch) ? $switch : self::SWITCH;
    }
}
