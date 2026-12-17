<?php

namespace App\Domains\Webshop\Storefront\Forms;

use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Klanten\VatNumber;
use App\Domains\Settings\Modules;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\Checkout\CheckoutCarts;
use App\Domains\Webshop\Checkout\CheckoutFields;
use App\Domains\Webshop\Checkout\CheckoutView;
use App\Domains\Webshop\Insights\ShopFunnel;
use App\Domains\Webshop\Orders\PaymentGateway;
use App\Domains\Webshop\PaymentOptions;
use App\Domains\Webshop\ShippingSettings;
use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use App\Domains\Webshop\Storefront\Models\ShopPageState;
use App\Domains\Webshop\Storefront\ProfilePageController;
use App\Domains\Webshop\Storefront\ShopPageRenderer;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The checkout page /afrekenen/ with its money worked out in PHP (Melding: TAK-0181). The layout, the texts and the
 * filled-in profile still come from the storefront's view model (always read with GET, the form body never goes there);
 * the shipping options, prices, totals, payment methods and the total the visitor confirms are put over it here
 * (CheckoutView), so what the page shows is what CheckoutFormController checks and places. Used for the page itself
 * (GET) and for the form shown again after an update of the totals or an error.
 *
 * @phpstan-import-type CheckoutCart from CheckoutCarts
 *
 * @phpstan-type Who array{user: User|null, customer: array{id: string, buyer: Buyer}|null, guest: bool, buyer: Buyer, approved_vat: string, payment_options: list<string>}
 */
final class CheckoutPage
{
    /** The storefront path of the checkout page. */
    public const string PATH = 'afrekenen/';

    /**
     * The services are resolved per request (app()): the router keeps controller instances, and these read settings.
     */
    public function __construct(private readonly ShopPageRenderer $renderer) {}

    /**
     * Who is checking out: the signed-in account (with its customer, if any) or a guest, the prices they get, the
     * approved VAT number of a business account and the payment methods they may choose.
     *
     * @param  Request  $request  The visitor's request.
     * @param  bool  $guest  Whether a visitor without account checks out as a guest.
     * @return Who
     */
    public static function who(Request $request, bool $guest): array
    {
        $visitor = app(ShopVisitor::class);
        $user = $visitor->user($request);
        $customer = $user === null ? null : $visitor->customer($user);
        $buyer = $customer['buyer'] ?? Buyer::guest();
        $approved = '';
        if ($customer !== null && $buyer->isBusiness()) {
            $profile = app(CustomerDirectory::class)->invoiceProfile($customer['id']);
            $approved = VatNumber::normalize($profile['vat_number'] ?? '');
        }
        $asGuest = $user === null && $guest;

        return [
            'user' => $user,
            'customer' => $customer,
            'guest' => $asGuest,
            'buyer' => $buyer,
            'approved_vat' => $approved,
            'payment_options' => $user === null ? ['online'] : self::paymentOptions($buyer->isBusiness()),
        ];
    }

    /**
     * The payment methods of a signed-in customer, in the order of the old storefront: on account (when online payment
     * is off, or the setting allows it for this kind of customer) and online (when it is on and the provider is set up).
     *
     * @param  bool  $business  Whether the customer is a business customer.
     * @return list<string> 'rekening' and/or 'online'.
     */
    public static function paymentOptions(bool $business): array
    {
        $options = app(PaymentOptions::class);
        $online = self::onlineAvailable();
        $list = [];
        if (! $options->onlineOn() || $options->onAccountFor($business)) {
            $list[] = 'rekening';
        }
        if ($online) {
            $list[] = 'online';
        }

        return $list;
    }

    /**
     * Whether a visitor without account may check out as a guest: online payment works and ordering as a guest is on
     * (module webshop-gast), as the storefront decided it (guestCheckoutAllowed).
     */
    public static function guestAllowed(): bool
    {
        return self::onlineAvailable() && app(Modules::class)->isOn('webshop-gast');
    }

    /**
     * Whether online payment is on and the payment provider is set up (key and web address).
     */
    private static function onlineAvailable(): bool
    {
        return app(PaymentOptions::class)->onlineOn() && app(PaymentGateway::class)->available();
    }

    /**
     * The delivery country and postcode the cart is priced for (shipping classes, Wadden Islands), as the storefront
     * read them from the form (checkoutPriceOptionsOf).
     *
     * @param  array<string, string>  $fields  The form.
     * @return array{country: string, postcode: string|null}
     */
    public static function destination(array $fields): array
    {
        $postcode = mb_substr(trim(CheckoutFields::deliverySame($fields) ? ($fields['postcode'] ?? '') : ($fields['deliveryPostcode'] ?? '')), 0, 10);

        return ['country' => strtoupper(($fields['country'] ?? '') !== '' ? $fields['country'] : 'NL'), 'postcode' => $postcode === '' ? null : $postcode];
    }

    /**
     * Prices the cart of this visitor.
     *
     * @param  Request  $request  The visitor's request (cart cookie).
     * @param  Who  $who  The visitor.
     * @param  array{country: string, postcode: string|null}|null  $destination  Where it goes; null on the page itself.
     * @return CheckoutCart
     */
    public static function cart(Request $request, array $who, ?array $destination): array
    {
        return app(CheckoutCarts::class)->price(ShopCart::read($request), $who['buyer'], $destination['country'] ?? null, $destination['postcode'] ?? null);
    }

    /**
     * Draws the checkout page itself (GET) with the money of this visitor: the country, method and VAT number come from
     * the query, as the storefront read them (checkoutHandler); a business account starts with its approved VAT number.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $rootPrefix  '../' on the test address, '' on the real one.
     * @param  bool  $test  Whether this is the test address.
     * @return Response|null The page, the storefront's own answer, or null when nothing could be drawn.
     */
    public function show(Request $request, string $rootPrefix, bool $test): ?Response
    {
        $query = [];
        foreach ($request->query->all() as $name => $value) {
            if (is_string($value)) {
                $query[(string) $name] = $value;
            }
        }
        $who = self::who($request, ($query['gast'] ?? '') === '1');
        $input = $who['approved_vat'] !== '' ? ['vatNumber' => $who['approved_vat'], ...$query] : $query;
        $native = app(NativeShopPages::class);
        if (! $native->handles($request)) {
            return $this->draw($request, $who, self::cart($request, $who, null), $input, null, $rootPrefix, $test, ShopPageRenderer::rawQuery($request));
        }

        // checkoutHandler in storefront.js: no page while ordering is off, back to the cart when it cannot be ordered,
        // a visitor without account chooses first (log in, make an account or order as a guest).
        if (! app(ShopVisitor::class)->orderingOn()) {
            return app(ShopFormPages::class)->notFound($request, '../');
        }
        $cart = self::cart($request, $who, null);
        if ($cart['lines'] === [] || ! $cart['ok']) {
            $back = ProfilePageController::relative('../winkelwagen/', 302);
            $back->headers->set('Cache-Control', 'no-store');

            return $back;
        }
        $asGuest = $who['user'] === null && $who['guest'] && self::guestAllowed();
        if ($who['user'] === null && ! $asGuest) {
            return self::counted($request, $native->checkoutLogin($request, $cart, $rootPrefix), 'checkout_login', $test);
        }

        return self::counted($request, $this->draw($request, $who, $cart, $input, null, $rootPrefix, $test, null), 'checkout', $test);
    }

    /**
     * Counts a funnel step for a drawn page of a real visit (track in storefront.js): not on the test address, not for
     * staff or a bot.
     */
    private static function counted(Request $request, ?Response $response, string $step, bool $test): ?Response
    {
        if ($response !== null && ! $test && ! app(ShopPageState::class)->flags($request)['staff'] && ! NativeShopPages::looksLikeBot($request)) {
            app(ShopFunnel::class)->count($step);
        }

        return $response;
    }

    /**
     * Draws the checkout page with the money of this visitor.
     *
     * @param  Request  $request  The visitor's request.
     * @param  Who  $who  The visitor.
     * @param  CheckoutCart  $cart  The priced cart.
     * @param  array<string, string>  $input  The country, method and VAT number the page is drawn for (form or query).
     * @param  array{values: array<string, string>, error: string}|null  $form  A form shown again: the values and the error; null for the page itself.
     * @param  string  $rootPrefix  '../' on the test address, '' on the real one.
     * @param  bool  $test  Whether this is not a real visit (a re-render or the test address): the storefront then counts no funnel step.
     * @param  string|null  $query  The query the storefront gets (gast=1 for a guest), as the visitor's own on the page itself.
     * @return Response|null The page, the storefront's own answer (a redirect), or null when nothing could be drawn.
     */
    public function draw(Request $request, array $who, array $cart, array $input, ?array $form, string $rootPrefix, bool $test, ?string $query): ?Response
    {
        $choice = CheckoutView::choice($cart, app(ShippingSettings::class)->config(), $input, $who['approved_vat']);
        $native = app(NativeShopPages::class);
        if ($native->handles($request)) {
            return $native->checkout($request, $who, $cart, $choice, $form, $rootPrefix);
        }
        $options = $who['payment_options'];
        $transform = static fn (array $model): array => CheckoutView::apply($model, $cart, $choice, $options, $form === null ? null : [...$form, 'analytics' => true]);
        // The view model is always read with GET: the form body (addresses) never goes to the storefront.
        $layout = $request;
        if (! $request->isMethod('GET')) {
            $layout = $request->duplicate();
            $layout->setMethod('GET');
        }

        return $this->renderer->render($layout, self::PATH, 'Shop/OrderPage', $rootPrefix, $test, $transform, true, app(ShopCaptcha::class), $query);
    }
}
