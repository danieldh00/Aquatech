<?php

namespace App\Domains\Webshop\Storefront;

use App\Domains\Webshop\Storefront\Forms\CheckoutPage;
use App\Domains\Webshop\Storefront\Forms\ShopCaptcha;
use App\Domains\Webshop\Storefront\Models\NativeShopPages;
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
        // Without trailing slash: the address with slash, as the old storefront redirected it (Melding: TAK-0183).
        if (! str_ends_with((string) parse_url($request->getRequestUri(), PHP_URL_PATH), '/')) {
            return ShopFallback::answer($request);
        }
        // Only the emergency switches still send a page back to the old storefront.
        if (! $this->switch->on(self::switchOf($request))) {
            return OldShopPage::handOver();
        }

        $path = CmsPageController::pathOf($request, false);
        if ($path === CheckoutPage::PATH) {
            return app(CheckoutPage::class)->show($request, '', false) ?? ShopFallback::unavailable();
        }

        $id = self::orderIdOf($path);
        if ($id !== null) {
            return self::orderPage($this->renderer, $request, $id, '', false) ?? ShopFallback::unavailable();
        }

        // The planner sign-up page (an account page) is built here too, unless the emergency switch is off.
        $native = app(NativeShopPages::class);
        if ($native->handles($request)) {
            return $native->account($request, $path, '') ?? ShopFallback::unavailable();
        }

        return $this->renderer->render($request, $path, self::componentOf($request), '', false, null, true, self::captchaOf($request)) ?? OldShopPage::handOver();
    }

    /**
     * The order id of an order page path (bestelling/<id>/), or null for another page.
     */
    public static function orderIdOf(string $path): ?string
    {
        return preg_match('#^bestelling/([^/]+)/$#', $path, $match) === 1 ? rawurldecode($match[1]) : null;
    }

    /**
     * The order page: built in this app (NativeShopPages::order), or with the switch `shopPhpModels` off or on a
     * preview from the storefront's view model as before.
     *
     * @param  ShopPageRenderer  $renderer  The renderer of the storefront path.
     * @param  Request  $request  The visitor's request (always read as GET).
     * @param  string  $id  The order id.
     * @param  string  $rootPrefix  '../' on the test address, '' on the real one.
     * @param  bool  $test  Whether this is the test address.
     * @param  (callable(array<mixed>): array<mixed>)|null  $transform  Changes the model before it is drawn.
     * @return Response|null The page; null when it could not be drawn.
     */
    public static function orderPage(ShopPageRenderer $renderer, Request $request, string $id, string $rootPrefix, bool $test, ?callable $transform = null): ?Response
    {
        $native = app(NativeShopPages::class);
        if ($native->handles($request)) {
            return $native->order($request, $id, $rootPrefix, $transform);
        }

        return $renderer->render($request, 'bestelling/'.rawurlencode($id).'/', self::COMPONENT, $rootPrefix, $test, $transform, true, app(ShopCaptcha::class));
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
