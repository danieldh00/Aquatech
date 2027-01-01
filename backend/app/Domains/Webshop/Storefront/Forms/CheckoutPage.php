<?php

namespace App\Domains\Webshop\Storefront\Forms;

use App\Domains\Klanten\AddressParser;
use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Klanten\VatNumber;
use App\Domains\Settings\Modules;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\Checkout\CheckoutCarts;
use App\Domains\Webshop\Checkout\CheckoutFields;
use App\Domains\Webshop\Checkout\CheckoutView;
use App\Domains\Webshop\Insights\ShopFunnel;
use App\Domains\Webshop\OnAccount\OnAccount;
use App\Domains\Webshop\Orders\PaymentGateway;
use App\Domains\Webshop\Orders\PrepaymentInstructions;
use App\Domains\Webshop\PaymentOptions;
use App\Domains\Webshop\ShippingSettings;
use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use App\Domains\Webshop\Storefront\Models\ShopPageState;
use App\Domains\Webshop\Storefront\ProfilePageController;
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
 * @phpstan-type Who array{user: User|null, customer: array{id: string, buyer: Buyer}|null, guest: bool, buyer: Buyer, approved_vat: string, payment_options: list<string>, payment_note: string}
 */
final class CheckoutPage
{
    /** The storefront path of the checkout page. */
    public const string PATH = 'afrekenen/';

    /** Why a customer who may order on account pays this order up front. */
    public const array ON_ACCOUNT_NOTES = [
        OnAccount::OVERDUE => 'Op rekening bestellen kan nu niet: er staat nog een factuur open waarvan de betaaltermijn is verstreken. Je betaalt deze bestelling vooraf.',
        OnAccount::LIMIT => 'Op rekening bestellen kan nu niet: met deze bestelling kom je boven het afgesproken maximale openstaande bedrag. Je betaalt deze bestelling vooraf.',
    ];

    /** The choice to pay up front by bank transfer (Melding: TAK-0660). */
    public const string TRANSFER = 'overboeking';

    /** There is no way to pay at the moment. */
    private const string NO_PAYMENT = 'Betalen is op dit moment niet mogelijk. Probeer het later opnieuw of neem contact met ons op.';

    /**
     * The services are resolved per request (app()): the router keeps controller instances, and these read settings.
     */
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
            'payment_options' => self::paymentOptions($customer['id'] ?? null, 0),
            'payment_note' => '',
        ];
    }

    /**
     * The payment methods of a customer for an order of this amount: on account only when an administrator allowed it for
     * this customer and nothing stands in the way (OnAccount, Melding: TAK-0371), online when it is on and the provider is
     * set up, and by bank transfer for everyone while the bank details are filled in (Melding: TAK-0660). Online payment
     * being off never opens on account.
     *
     * @param  string|null  $customerId  The customer, or null for a visitor.
     * @param  int  $cents  The total of the order incl. VAT.
     * @return list<string> 'rekening', 'online' and/or 'overboeking'.
     */
    public static function paymentOptions(?string $customerId, int $cents): array
    {
        return self::payment($customerId, $cents)['options'];
    }

    /**
     * The payment methods with the reason when the customer normally orders on account but not now, or cannot pay at all.
     *
     * @return array{options: list<string>, note: string}
     */
    private static function payment(?string $customerId, int $cents): array
    {
        $decision = app(OnAccount::class)->decide($customerId, $cents);
        $options = [...($decision['allowed'] ? ['rekening'] : []), ...(self::onlineAvailable() ? ['online'] : []), ...(self::transferAvailable() ? [self::TRANSFER] : [])];

        return ['options' => $options, 'note' => self::ON_ACCOUNT_NOTES[$decision['reason'] ?? ''] ?? ($options === [] ? self::NO_PAYMENT : '')];
    }

    /**
     * Whether a visitor without account may check out as a guest: there is a way to pay up front and ordering as a guest is
     * on (module webshop-gast).
     */
    public static function guestAllowed(): bool
    {
        return (self::onlineAvailable() || self::transferAvailable()) && app(Modules::class)->isOn('webshop-gast');
    }

    /**
     * Whether a customer can pay by bank transfer: the IBAN and the account holder are filled in.
     */
    public static function transferAvailable(): bool
    {
        return app(PrepaymentInstructions::class)->transferReady();
    }

    /**
     * Whether online payment is on and the payment provider is set up (key and web address).
     */
    public static function onlineAvailable(): bool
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
     * @return Response|null The page, the shop's own answer (not found, back to the cart), or null when nothing could be drawn.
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

        // checkoutHandler in storefront.js: no page while ordering is off, back to the cart when it cannot be ordered,
        // a visitor without account chooses first (log in, make an account or order as a guest).
        if (! app(ShopVisitor::class)->orderingOn()) {
            return app(ShopFormPages::class)->notFound($request, '../');
        }
        $known = CheckoutView::country(app(ShippingSettings::class)->config(), $query) === 'NL' ? self::knownAddress($who) : null;
        // Priced for the address that is filled in (Wadden Islands), so the first click does not ask to confirm another total.
        $cart = self::cart($request, $who, $known === null ? null : ['country' => 'NL', 'postcode' => $known['postcode']]);
        if ($cart['lines'] === [] || ! $cart['ok']) {
            $back = ProfilePageController::relative('../winkelwagen/', 302);
            $back->headers->set('Cache-Control', 'no-store');

            return $back;
        }
        $asGuest = $who['user'] === null && $who['guest'] && self::guestAllowed();
        if ($who['user'] === null && ! $asGuest) {
            return self::counted($request, $native->checkoutLogin($request, $cart, $rootPrefix), 'checkout_login', $test);
        }

        return self::counted($request, $this->draw($request, $who, $cart, $input, null, $rootPrefix, $known), 'checkout', $test);
    }

    /**
     * The address on the customer card, to start the form with (Melding: TAK-0425). Only a complete Dutch address: the
     * form reads the house number from the street line, and a half address would look right but be refused.
     *
     * @param  Who  $who  The visitor.
     * @return array{postcode: string, street: string, city: string}|null
     */
    private static function knownAddress(array $who): ?array
    {
        $profile = $who['customer'] === null ? null : app(CustomerDirectory::class)->invoiceProfile($who['customer']['id']);
        $address = AddressParser::parse($profile['address'] ?? '', '', null);
        if ($address['country'] !== 'NL' || $address['postcode'] === '' || $address['house_number'] === '' || $address['city'] === '') {
            return null;
        }

        return ['postcode' => $address['postcode'], 'street' => $address['street'].' '.$address['house_number'], 'city' => $address['city']];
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
     * @param  array{postcode: string, street: string, city: string}|null  $known  The address to start the form with.
     * @return Response|null The page, or null when nothing could be drawn.
     */
    public function draw(Request $request, array $who, array $cart, array $input, ?array $form, string $rootPrefix, ?array $known = null): ?Response
    {
        $choice = CheckoutView::choice($cart, app(ShippingSettings::class)->config(), $input, $who['approved_vat']);
        if ($who['user'] !== null) {
            $total = $choice['summary'] !== null ? $choice['summary']['total'] : $cart['total'];
            $payment = self::payment($who['customer']['id'] ?? null, (int) round($total * 100));
            $who = [...$who, 'payment_options' => $payment['options'], 'payment_note' => $payment['note']];
        }

        return app(NativeShopPages::class)->checkout($request, $who, $cart, $choice, $form, $rootPrefix, $known);
    }
}
