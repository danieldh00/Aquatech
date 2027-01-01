<?php

namespace App\Domains\Webshop\Storefront\Forms;

use App\Domains\Adres\AddressLookup;
use App\Domains\Adres\AddressText;
use App\Domains\Adres\AddressUnavailable;
use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\VatNumber;
use App\Domains\Settings\Spam\SpamGuard;
use App\Domains\Webshop\Checkout\CheckoutCarts;
use App\Domains\Webshop\Checkout\CheckoutFields;
use App\Domains\Webshop\Checkout\CheckoutTotals;
use App\Domains\Webshop\Checkout\CheckoutView;
use App\Domains\Webshop\Checkout\ShippingQuote;
use App\Domains\Webshop\Http\Orders\PlaceOrderRequest;
use App\Domains\Webshop\Orders\OrderPlacer;
use App\Domains\Webshop\Orders\OrderRefused;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\PaymentOptions;
use App\Domains\Webshop\ShippingSettings;
use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use App\Domains\Webshop\Storefront\ProfilePageController;
use App\Domains\Webshop\Terms\ShopTermsVersions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The checkout form (POST /afrekenen/), handled by Laravel instead of the old storefront (Melding: TAK-0181), step for
 * step as its handler (hub/backend/src/webshop/storefront.js, api-web-orders.js place): refuse another site, the module
 * "Bestellen en afrekenen", account or guest, the limits before any work, an update of the totals, the captcha, the
 * check of the confirmed total, the order limits, the Dutch addresses from postcode and house number (PDOK), the form
 * checks with the same messages, then OrderPlacer with the form's order key as idempotency key: a second click or a
 * retry gives the same order, never a second one. The shipping cost comes from the PHP port of the shop's shipping
 * rules (Checkout\ShippingQuote), never from the browser. An error shows the form again with everything filled in.
 *
 * @phpstan-import-type Who from CheckoutPage
 * @phpstan-import-type NewOrder from OrderPlacer
 * @phpstan-import-type CartLine from CheckoutCarts
 */
final class CheckoutFormController
{
    /** Updates of the total (also in the background on every change) per visitor per hour. */
    public const int UPDATES_PER_HOUR = 300;

    /** Order attempts per visitor per hour. */
    public const int ATTEMPTS_PER_HOUR = 40;

    /** Orders per signed-in customer per hour. */
    public const int ORDERS_PER_HOUR = 10;

    /** Guest orders per visitor per hour. */
    public const int GUEST_ORDERS_PER_HOUR = 10;

    /** Unpaid guest orders per visitor at a time (they hold stock). */
    public const int GUEST_OPEN_PER_VISITOR = 3;

    /** The answer to too many attempts. */
    private const string TOO_MANY_ATTEMPTS = 'Te veel bestelpogingen vanaf dit adres. Probeer het later opnieuw.';

    /** The answer to too many orders in an hour. */
    private const string TOO_MANY_ORDERS = 'Je hebt het afgelopen uur al veel bestellingen geplaatst. Probeer het later opnieuw of neem contact met ons op.';

    /** The answer to too many unpaid guest orders. */
    private const string OPEN_ORDERS = 'Je hebt nog bestellingen openstaan die niet betaald zijn. Reken die eerst af (via de bestelpagina of de link in je mail) of probeer het later opnieuw.';

    /** A guest never orders on account. */
    private const string GUEST_UP_FRONT = 'Een bestelling als gast betaal je vooraf.';

    /** The total on the page no longer fits the input. */
    private const string TOTAL_CHANGED = 'Het totaal is bijgewerkt voor je invoer. Controleer het bedrag en plaats je bestelling opnieuw.';

    /** The texts the customer agrees to changed after the page was opened. */
    private const string TERMS_CHANGED = 'Onze voorwaarden zijn intussen aangepast. Lees ze via de links bij het vinkje, vink aan dat je akkoord gaat en plaats je bestelling opnieuw.';

    /** The texts of the refusals of OrderPlacer, as the storefront showed them (api-web-orders.js REFUSALS). */
    private const array REFUSALS = [
        'customer_not_found' => 'Je account kon niet worden gevonden. Log opnieuw in en probeer het nog eens.',
        'guest_online_only' => self::GUEST_UP_FRONT,
        'payment_unavailable' => 'Online betalen is nu niet mogelijk. Kies een andere betaalwijze of probeer het later opnieuw.',
        'transfer_unavailable' => 'Vooraf overmaken per bank is nu niet mogelijk. Kies een andere betaalwijze of neem contact met ons op.',
        'open_transfers' => self::OPEN_ORDERS,
        'business_vat_invalid' => 'Dit btw-nummer is volgens VIES (de btw-database van de EU) niet geldig. Controleer het nummer, of laat het veld leeg en bestel als particulier.',
        'pickup_is_free' => 'Afhalen is gratis; vernieuw de pagina en probeer het opnieuw.',
        'guest_limit' => self::TOO_MANY_ORDERS,
        'guest_open_orders' => self::OPEN_ORDERS,
        'idempotency_conflict' => 'Deze bestelling is al geplaatst met andere gegevens. Vernieuw de pagina en probeer het opnieuw.',
        'vat_invalid' => 'Het btw-nummer van je account is volgens VIES (de btw-database van de EU) op dit moment niet geldig, dus de btw kan niet worden verlegd. Neem contact met ons op.',
        'vat_unverified' => 'VIES (de btw-database van de EU) is nu niet bereikbaar, dus de btw kan niet worden verlegd. Probeer het later opnieuw of neem contact met ons op.',
        'vat_shift_not_allowed' => 'De btw kan voor deze bestelling niet worden verlegd. Vernieuw de pagina en controleer het land en de verzendmethode.',
        'vat_shift_guest' => 'Btw verleggen kan alleen met een zakelijk account.',
        'shipping_method_not_allowed' => 'Deze bezorgmethode kan niet voor (het aantal van) een artikel in je winkelwagen. Kies een andere methode.',
        'dropshipping_needs_account' => 'Dropshipping kan alleen met een account. Log in en probeer het opnieuw.',
        'dropshipping_no_pickup' => 'Dropshipping kan alleen met bezorgen; kies een andere verzendmethode of schakel dropshipping uit.',
        'shipping_class_blocked' => 'Bezorgen kan niet voor een of meer artikelen in je winkelwagen (alleen afhalen, of niet naar de Waddeneilanden). Kies Afhalen of pas je winkelwagen aan.',
    ];

    /** The storefront parsed the checkout form with a 4 KB limit; a larger body never reaches the order logic. */
    private const int MAX_BODY_BYTES = 4 * 1024;

    /** The guest token cookie of the new shop (api-web-orders.js GUEST_COOKIE), kept 180 days. */
    private const string GUEST_COOKIE = 'aquatech_shopgast';

    private const int GUEST_COOKIE_MAX_AGE = 180 * 24 * 60 * 60;

    /** The answer when the form could not be shown again (never a second submit). */
    private const string FAILED_PAGE = "<!doctype html>\n<html lang=\"nl\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width, initial-scale=1\"><meta name=\"robots\" content=\"noindex\"><title>Even niet bereikbaar – Aquatechshop.nl</title></head><body><h1>Even niet bereikbaar</h1><p>Je gegevens konden nu niet worden verwerkt. Ga terug en probeer het over een paar minuten opnieuw. Controleer bij een bestelling eerst je e-mail of <a href=\"/bestellingen/\">Mijn bestellingen</a>, zodat je niet twee keer bestelt.</p></body></html>\n";

    /**
     * Services that read settings are resolved per request (app()): the router keeps controller instances.
     */
    public function __construct(private readonly CheckoutPage $page, private readonly ShopFormPages $pages) {}

    /**
     * Handles the checkout form.
     *
     * @param  Request  $request  The visitor's form.
     * @return Response A redirect to the order (or its payment), the form again, or a refusal.
     */
    public function __invoke(Request $request): Response
    {
        if (strlen($request->getContent()) > self::MAX_BODY_BYTES) {
            return response('Payload Too Large', 413, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
        }
        if (ProfilePageController::crossSite($request)) {
            return ShopFormPages::crossSite();
        }
        $visitor = app(ShopVisitor::class);
        if (! $visitor->orderingOn()) {
            return $this->pages->notFound($request, '../');
        }
        $fields = self::fieldsOf($request);
        $user = $visitor->user($request);
        // Without account only as a guest (hidden field `guest` of the guest form), and only while that is allowed.
        $guest = $user === null && ($fields['guest'] ?? '') === 'ja' && CheckoutPage::guestAllowed();
        if ($user === null && ! $guest) {
            return ProfilePageController::relative('./', 303);
        }
        $update = ($fields['action'] ?? '') === 'update';
        // The limits come before any work: updating the total has its own generous limit, an order attempt the stricter.
        if (self::limited($request, $update ? 'afrekentotaal' : 'bestelpoging', $update ? self::UPDATES_PER_HOUR : self::ATTEMPTS_PER_HOUR)) {
            return self::text(self::TOO_MANY_ATTEMPTS, 429);
        }
        $who = CheckoutPage::who($request, $guest);
        if ($update) {
            return $this->again($request, $who, $fields, '', 200);
        }
        // A second click or a form sent again after a lost answer: its order exists, so the used captcha and the stock that
        // order holds do not stand in the way (Melding: TAK-0533). OrderPlacer still refuses the key with other details.
        $replay = self::isReplay($who, $fields);
        $refusal = $replay ? null : app(ShopCaptcha::class)->refusal($request, 'checkout');
        if ($refusal !== null) {
            return $this->again($request, $who, $fields, $refusal['message'], $refusal['status']);
        }
        // Does the total on the page still belong to the input (VAT number, country, method)? Otherwise show it again first.
        $cart = CheckoutPage::cart($request, $who, CheckoutPage::destination($fields));
        if ($cart['lines'] !== [] && $cart['ok']) {
            $choice = CheckoutView::choice($cart, app(ShippingSettings::class)->config(), $fields, $who['approved_vat']);
            if ($choice['summary'] !== null && ! self::sameTotal($fields['expectedTotal'] ?? '', $choice['summary']['total'])) {
                return $this->again($request, $who, $fields, self::TOTAL_CHANGED, 200);
            }
        }
        $limit = $replay ? null : $this->orderLimit($request, $who);
        if ($limit !== null) {
            return self::text($limit, 429);
        }
        $addresses = $this->addresses($fields);
        if (isset($addresses['error'])) {
            return $this->again($request, $who, $fields, $addresses['error'], $addresses['status']);
        }
        $placed = $addresses['fields'];
        // The confirmation goes to the e-mail address of the account, never to a freely typed one.
        if ($who['user'] !== null) {
            $placed['email'] = (string) $who['user']->email;
        }

        return $this->place($request, $who, $fields, $placed);
    }

    /**
     * Checks the form and places the order (api-web-orders.js place).
     *
     * @param  Who  $who
     * @param  array<string, string>  $fields  The form as sent (shown again on an error).
     * @param  array<string, string>  $placed  The form with the addresses from PDOK and the account's e-mail address.
     */
    private function place(Request $request, array $who, array $fields, array $placed): Response
    {
        $config = app(ShippingSettings::class)->config();
        $method = $placed['shippingMethod'] ?? '';
        if (! in_array($method, ShippingQuote::METHODS, true)) {
            return $this->again($request, $who, $fields, 'Kies een verzendmethode.', 400);
        }
        $country = $method === 'ophalen' ? 'NL' : strtoupper(($placed['country'] ?? '') !== '' ? $placed['country'] : 'NL');
        $business = $who['buyer']->isBusiness();
        $same = CheckoutFields::deliverySame($placed);
        $billingCountry = $same ? $country : strtoupper(($placed['billingCountry'] ?? '') !== '' ? $placed['billingCountry'] : 'NL');
        if ($method !== 'ophalen' && $billingCountry !== $country && ! in_array($billingCountry, array_column(ShippingQuote::countries($config), 'code'), true)) {
            return $this->again($request, $who, $fields, 'Kies een land voor het factuuradres.', 400);
        }
        $checked = CheckoutFields::sanitize($placed, $method, $country, $billingCountry, $business);
        if (! isset($checked['value'])) {
            return $this->again($request, $who, $fields, $checked['error'], 400);
        }
        $values = $checked['value'];
        if ($method === 'ophalen') {
            // An order for pickup still needs the billing address: the order and its invoice carry it.
            $billing = CheckoutFields::addressProblem($values['street'], $values['postcode'], $values['city'], $billingCountry, false);
            if (isset($billing['error'])) {
                return $this->again($request, $who, $fields, $billing['error'], 400);
            }
            $values['postcode'] = $billing['postcode'];
        }
        $dropshipping = $who['guest'] ? ['value' => null] : CheckoutFields::dropshipping($placed, $method);
        if (! array_key_exists('value', $dropshipping)) {
            return $this->again($request, $who, $fields, $dropshipping['error'], 400);
        }
        // A VAT number of a private account means a business order, without cooling-off period (Melding: TAK-0370).
        $typed = $who['user'] !== null && ! $business ? VatNumber::normalize(mb_substr($placed['vatNumber'] ?? '', 0, 40)) : '';
        if ($typed !== '' && ! VatNumber::isValid($typed)) {
            return $this->again($request, $who, $fields, 'Vul een geldig btw-nummer in, bijvoorbeeld NL123456789B01, of laat het leeg.', 400);
        }
        if ($typed !== '' && ($placed['businessOrder'] ?? '') !== 'ja') {
            return $this->again($request, $who, $fields, 'Je hebt een btw-nummer ingevuld. Vink aan dat je zakelijk bestelt, zonder bedenktijd, of laat het btw-nummer leeg.', 400);
        }
        if (($placed['terms'] ?? '') !== 'ja') {
            return $this->again($request, $who, $fields, 'Vink aan dat je akkoord gaat met de algemene voorwaarden en de informatie over verzending en retourneren om te bestellen.', 400);
        }
        $terms = app(NativeShopPages::class)->termsTexts($request);
        if (($placed['termsVersion'] ?? '') !== ShopTermsVersions::mark($terms)) {
            return $this->again($request, $who, $fields, self::TERMS_CHANGED, 409);
        }
        $options = $who['payment_options'];
        $asked = $placed['paymentMethod'] ?? '';
        $payment = count($options) === 1 && $asked === '' ? $options[0] : $asked;
        if (! in_array($payment, $options, true)) {
            return $this->again($request, $who, $fields, 'Kies hoe je wilt betalen.', 400);
        }
        if ($who['guest'] && $payment === 'rekening') {
            return $this->again($request, $who, $fields, self::GUEST_UP_FRONT, 400);
        }
        $cart = CheckoutPage::cart($request, $who, $method === 'ophalen' ? null : ['country' => $country, 'postcode' => CheckoutPage::destination($placed)['postcode']]);
        if ($cart['lines'] === [] || (! $cart['ok'] && ! self::isReplay($who, $fields)) || in_array(true, array_column($cart['lines'], 'pack_problem'), true)) {
            return self::backToCart($cart['lines']);
        }
        $option = null;
        foreach (ShippingQuote::quote($cart, $config, $country)['options'] as $candidate) {
            if ($candidate['method'] === $method) {
                $option = $candidate;
            }
        }
        if ($option === null || ! $option['available']) {
            return $this->again($request, $who, $fields, $option !== null && $option['reason'] !== '' ? $option['reason'] : 'Deze verzendmethode is niet beschikbaar.', 400);
        }
        $totals = CheckoutTotals::of($cart, $option, $business, $country, $values['vat_number'], $who['guest'] ? '' : $who['approved_vat']);
        if (! self::sameTotal($fields['expectedTotal'] ?? '', $totals['total'])) {
            return $this->again($request, $who, $fields, self::TOTAL_CHANGED, 409);
        }

        $input = self::newOrder($who, $placed, $values, $method, $country, $billingCountry, $payment, $option, $totals, $dropshipping['value'], ShopCart::read($request));
        $rules = new PlaceOrderRequest;
        $validator = Validator::make([...$input, 'dropshipping' => isset($input['dropship_proof_email'])], $rules->rules(), [], $rules->attributes());
        if ($validator->fails()) {
            return $this->again($request, $who, $fields, 'Controleer je gegevens: '.(new ValidationException($validator))->getMessage(), 400);
        }
        $key = preg_match(CheckoutView::ORDER_KEY, $fields['orderKey'] ?? '') === 1 ? $fields['orderKey'] : (string) Str::uuid();
        $placer = app(OrderPlacer::class);
        if ($who['guest'] && ! $placer->isReplay($key)) {
            $spam = app(SpamGuard::class)->check(ShopFormInput::spamInput($request), 'checkout', ShopFormInput::visitor($request), null, true, false);
            if ($spam !== null) {
                return $this->again($request, $who, $fields, $spam['message'], $spam['status'] === 429 ? 429 : 400);
            }
        }
        try {
            $outcome = $placer->place([...$input, 'terms_version_id' => app(ShopTermsVersions::class)->current($terms)], $key);
        } catch (OrderRefused $refused) {
            if ($refused->reason === 'cart_not_orderable') {
                $short = $refused->extra['short'] ?? [];

                return self::backToCart(CheckoutPage::cart($request, $who, null)['lines'], is_array($short) ? $short : []);
            }
            $reason = $refused->extra['reason'] ?? null;
            $message = $refused->reason === 'on_account_not_allowed'
                ? (CheckoutPage::ON_ACCOUNT_NOTES[is_string($reason) ? $reason : ''] ?? 'Op rekening bestellen kan niet met dit account. Kies een andere betaalwijze.')
                : (self::REFUSALS[$refused->reason] ?? null);
            if ($message === null) {
                throw $refused;
            }

            return $this->again($request, $who, $fields, $message, $refused->status === 429 ? 429 : 409);
        }

        return $this->placed($request, $who, $outcome['order'], $outcome['guest_token'], $outcome['replayed']);
    }

    /**
     * Whether this buyer already has the order of this form.
     *
     * @param  Who  $who
     * @param  array<string, string>  $fields
     */
    private static function isReplay(array $who, array $fields): bool
    {
        $key = $fields['orderKey'] ?? '';
        $email = $who['user'] !== null ? (string) $who['user']->email : mb_strtolower(trim($fields['email'] ?? ''));

        return preg_match(CheckoutView::ORDER_KEY, $key) === 1 && app(OrderPlacer::class)->isReplayOf($key, $who['customer']['id'] ?? null, $email);
    }

    /**
     * Back to the cart, which names the articles that kept the order from being placed (Melding: TAK-0420).
     *
     * @param  list<CartLine>  $lines  the cart as it is now
     * @param  array<mixed>  $short  ids of the articles the stock refused
     */
    private static function backToCart(array $lines, array $short = []): Response
    {
        $codes = array_column(array_filter($lines, static fn (array $line): bool => ! $line['enough'] || in_array($line['article_id'], $short, true)), 'code');

        return ProfilePageController::relative('../winkelwagen/'.($codes === [] ? '' : '?tekort='.rawurlencode(implode(',', $codes))), 303);
    }

    /**
     * The answer after placing: the cart is emptied, a guest's browser remembers the order, and the visitor goes to the
     * payment (online) or the thank-you page (on account, or by bank transfer with the bank details).
     *
     * @param  Who  $who
     */
    private function placed(Request $request, array $who, WebOrder $order, ?string $guestToken, bool $replayed): Response
    {
        $id = (string) $order->id;
        $response = ProfilePageController::relative($order->payment_method === WebOrder::ONLINE && ! $order->bank_transfer ? "../bestelling/{$id}/?bedankt=1&betalen=1" : "../bestelling/{$id}/?bedankt=1", 303);
        $response->headers->set('Set-Cookie', ShopCart::header($request, []), false);
        // Also for an account without a customer card: its order belongs to no customer, so only the token opens it.
        if ($guestToken !== null && $guestToken !== '') {
            $response->headers->set('Set-Cookie', self::guestCookie($request, $id, $guestToken), false);
        }
        if ($who['guest']) {
            self::rememberGuestOrder($request, $id);
        }
        if (! $replayed) {
            // The order stands: a failing audit line must not send the customer to an error page.
            try {
                app(AuditLog::class)->record('webshop_bestelling_geplaatst', $who['user']?->id, ['number' => (string) $order->number, 'total' => (int) $order->total_incl_cents, 'gast' => $who['guest'] ? true : null]);
            } catch (\Throwable $error) {
                report($error);
            }
        }

        return $response;
    }

    /**
     * The order for OrderPlacer.
     *
     * @param  Who  $who
     * @param  array<string, string>  $placed
     * @param  array{name: string, company: string, email: string, phone: string, street: string, postcode: string, city: string, delivery_same: bool, note: string, vat_number: string, delivery_street: string, delivery_postcode: string, delivery_city: string}  $values
     * @param  array{method: string, lead: array{min: int, max: int}|null, lead_text: string}  $option
     * @param  array{shipping: array{price: float, price_excl: float}, shifted: bool}  $totals
     * @param  list<array{code: string, qty: int}>  $lines
     * @return NewOrder
     */
    private static function newOrder(array $who, array $placed, array $values, string $method, string $country, string $billingCountry, string $payment, array $option, array $totals, ?string $proofEmail, array $lines): array
    {
        $company = $values['company'] === '' ? null : $values['company'];
        $billing = ['name' => $values['name'], 'company' => $company, ...CheckoutFields::splitStreet($values['street']), 'postcode' => $values['postcode'], 'city' => $values['city'], 'country' => $billingCountry];
        $delivery = $values['delivery_same'] || $method === 'ophalen'
            ? [...$billing, 'country' => $method === 'ophalen' ? $billingCountry : $country]
            : ['name' => $values['name'], 'company' => $company, ...CheckoutFields::splitStreet($values['delivery_street']), 'postcode' => $values['delivery_postcode'], 'city' => $values['delivery_city'], 'country' => $country];
        $typed = VatNumber::normalize(mb_substr($placed['vatNumber'] ?? '', 0, 40));
        $input = [
            'customer_id' => $who['customer']['id'] ?? null,
            'name' => $values['name'],
            'email' => $values['email'],
            'phone' => $values['phone'] === '' ? null : $values['phone'],
            'address' => $delivery,
            'billing_address' => $method === 'ophalen' || $values['delivery_same'] ? null : $billing,
            'shipping_method' => $method,
            'shipping_excl_cents' => $method === 'ophalen' ? 0 : (int) round($totals['shipping']['price_excl'] * 100),
            'shipping_vat_cents' => $method === 'ophalen' ? 0 : (int) round(($totals['shipping']['price'] - $totals['shipping']['price_excl']) * 100),
            'payment_method' => $payment === 'rekening' ? WebOrder::ON_ACCOUNT : WebOrder::ONLINE,
            'note' => $values['note'] === '' ? null : $values['note'],
            'lines' => $lines,
            'eta' => ['text' => mb_substr($option['lead_text'], 0, 40), 'min' => $option['lead']['min'] ?? null, 'max' => $option['lead']['max'] ?? null, 'day_type' => $option['lead'] === null ? null : ShippingSettings::DAY_TYPE],
        ];
        if ($payment === CheckoutPage::TRANSFER) {
            $input['bank_transfer'] = true;
        }
        if ($proofEmail !== null) {
            $input['dropship_proof_email'] = $proofEmail;
        }
        if ($totals['shifted']) {
            $input['vat_shift'] = true;
        }
        // A VAT number typed by a signed-in private customer is checked and kept as evidence; the VAT stays 21%.
        if ($who['user'] !== null && ! $who['buyer']->isBusiness() && $typed !== '') {
            $input['vat_number'] = $typed;
            $input['ordered_as_business'] = ($placed['businessOrder'] ?? '') === 'ja';
        }

        return $input;
    }

    /**
     * The Dutch addresses from postcode and house number (PDOK): street and city from the browser are not trusted,
     * unless the visitor says the address is not found (then the typed address is used). For the billing address and,
     * when it differs, the delivery address (fields with prefix `delivery`). Only for a delivery method.
     *
     * @param  array<string, string>  $fields
     * @return array{fields: array<string, string>}|array{error: string, status: int}
     */
    private function addresses(array $fields): array
    {
        if (! in_array($fields['shippingMethod'] ?? '', ShippingSettings::CARRIERS, true)) {
            return ['fields' => $fields];
        }
        $country = strtoupper(($fields['country'] ?? '') !== '' ? $fields['country'] : 'NL');
        $same = CheckoutFields::deliverySame($fields);
        $parts = [['delivery' => false, 'country' => $same ? $country : strtoupper(($fields['billingCountry'] ?? '') !== '' ? $fields['billingCountry'] : 'NL')]];
        if (! $same) {
            $parts[] = ['delivery' => true, 'country' => $country];
        }
        foreach ($parts as $part) {
            if ($part['country'] !== 'NL') {
                continue;
            }
            $key = static fn (string $name): string => $part['delivery'] ? 'delivery'.ucfirst($name) : $name;
            $street = trim($fields[$key('street')] ?? '');
            $resolved = $this->resolve($street, trim($fields[$key('postcode')] ?? ''));
            if (! isset($resolved['street'])) {
                $manual = ($fields[$part['delivery'] ? 'deliveryAddressManual' : 'addressManual'] ?? '') === 'ja' && mb_strlen($street) >= 3
                    && mb_strlen(trim($fields[$key('city')] ?? '')) >= 2 && AddressText::postcode($fields[$key('postcode')] ?? '') !== '';
                if (! $manual) {
                    $which = $part['delivery'] ? 'het afleveradres' : 'je adres';

                    return ['error' => "{$resolved['message']} Wordt {$which} niet gevonden (bijvoorbeeld nieuwbouw)? Vink dan onder het adres aan dat je het zelf invult.", 'status' => $resolved['status']];
                }

                continue;
            }
            $fields[$key('street')] = $resolved['street'];
            $fields[$key('postcode')] = $resolved['postcode'];
            $fields[$key('city')] = $resolved['city'];
        }

        return ['fields' => $fields];
    }

    /**
     * Looks up street and city of a Dutch postcode and house number (address-lookup.js resolveParts).
     *
     * @return array{street: string, postcode: string, city: string}|array{message: string, status: int}
     */
    private function resolve(string $street, string $postcode): array
    {
        if (AddressText::postcode($postcode) === '') {
            return ['message' => 'Vul een geldige postcode in, bijvoorbeeld 8071 AB.', 'status' => 400];
        }
        if (mb_strlen($street) < 3) {
            return ['message' => 'Vul je straat en huisnummer in.', 'status' => 400];
        }
        $candidates = AddressText::candidates("{$street}, {$postcode}");
        try {
            $found = $candidates === [] ? [] : app(AddressLookup::class)->findMany($candidates);
        } catch (AddressUnavailable) {
            return ['message' => 'Het adres kon nu niet worden gecontroleerd. Probeer het later opnieuw.', 'status' => 503];
        }
        foreach ($found as $address) {
            if ($address !== null && AddressText::comparable($address->street.$address->houseNumber.$address->suffix) === AddressText::comparable($street)) {
                return ['street' => "{$address->street} {$address->houseNumber}{$address->suffix}", 'postcode' => $address->postcode, 'city' => $address->city];
            }
        }

        return ['message' => 'Het adres klopt niet met de postcode en het huisnummer. Vul postcode en huisnummer in; straat en woonplaats worden dan automatisch ingevuld.', 'status' => 400];
    }

    /**
     * The order limits: a signed-in customer at most ORDERS_PER_HOUR an hour; a guest at most GUEST_ORDERS_PER_HOUR an hour
     * and GUEST_OPEN_PER_VISITOR unpaid orders at a time from this address (the limits per e-mail address are in OrderPlacer).
     *
     * @param  Who  $who
     * @return string|null The refusal, or null.
     */
    private function orderLimit(Request $request, array $who): ?string
    {
        if (! $who['guest']) {
            $customerId = $who['customer']['id'] ?? null;
            $recent = $customerId === null ? 0 : WebOrder::query()->where('customer_id', $customerId)->where('created_at', '>', now()->subHour())->count();

            return $recent >= self::ORDERS_PER_HOUR ? self::TOO_MANY_ORDERS : null;
        }
        if (self::limited($request, 'gastbestelling', self::GUEST_ORDERS_PER_HOUR)) {
            return self::TOO_MANY_ORDERS;
        }
        $known = Cache::get(self::guestOrdersKey($request));
        $ids = is_array($known) ? array_values(array_filter($known, static fn (mixed $id): bool => is_string($id) && preg_match(ShopVisitor::ORDER_ID, $id) === 1)) : [];
        if ($ids === []) {
            return null;
        }
        $open = WebOrder::holdingUnpaid(WebOrder::query()->whereIn('id', $ids)->whereNull('customer_id'))->count();

        return $open >= self::GUEST_OPEN_PER_VISITOR ? self::OPEN_ORDERS : null;
    }

    /**
     * Remembers that this visitor placed a guest order (for the ceiling on unpaid guest orders per visitor), as
     * long as an order by bank transfer can hold its stock.
     */
    private static function rememberGuestOrder(Request $request, string $orderId): void
    {
        $key = self::guestOrdersKey($request);
        $known = Cache::get($key);
        $ids = is_array($known) ? array_values(array_filter($known, 'is_string')) : [];
        Cache::put($key, array_slice([...$ids, $orderId], -20), now()->addDays(PaymentOptions::MAX_ACCOUNT_HOLD_DAYS));
    }

    /** The cache key of the guest orders of this visitor. */
    private static function guestOrdersKey(Request $request): string
    {
        return 'shop-guest-orders:'.hash('sha256', ShopFormInput::clientKey((string) $request->ip()));
    }

    /**
     * Counts a request against a limit per visitor per hour.
     *
     * @return bool True when the limit is reached (the request is refused).
     */
    private static function limited(Request $request, string $scope, int $max): bool
    {
        $key = 'shop-checkout:'.$scope.':'.ShopFormInput::clientKey((string) $request->ip());
        if (RateLimiter::tooManyAttempts($key, $max)) {
            return true;
        }
        RateLimiter::hit($key, 3600);

        return false;
    }

    /**
     * Whether the total the visitor confirmed is the calculated total (within half a cent).
     */
    private static function sameTotal(string $shown, float $total): bool
    {
        $text = trim($shown);

        return preg_match('/^\d+(\.\d+)?$/', $text) === 1 && abs((float) $text - $total) <= 0.005;
    }

    /**
     * The guest token cookie as the storefront sets it (api-web-orders.js rememberApiGrant): this order first, then the
     * other remembered orders, at most five.
     */
    public static function guestCookie(Request $request, string $orderId, string $token): string
    {
        $secure = ShopVisitor::secure($request);
        $name = ($secure ? '__Host-' : '').self::GUEST_COOKIE;
        $raw = ShopVisitor::cookie($request, $name);
        $entries = [$orderId => $token];
        if ($raw !== null && strlen($raw) <= 1000) {
            foreach (array_slice(explode('~', $raw), 0, 5) as $part) {
                $pieces = explode('.', $part);
                if (count($pieces) === 2 && preg_match(ShopVisitor::ORDER_ID, $pieces[0]) === 1 && preg_match('/^(gst_[A-Za-z0-9]{40}|[A-Za-z0-9_-]{43})$/', $pieces[1]) === 1 && ! isset($entries[$pieces[0]])) {
                    $entries[$pieces[0]] = $pieces[1];
                }
            }
        }
        $value = implode('~', array_map(static fn (string $id, string $value): string => "{$id}.{$value}", array_keys(array_slice($entries, 0, 5, true)), array_slice($entries, 0, 5, true)));
        $parts = ["{$name}={$value}", 'Path=/', 'Max-Age='.self::GUEST_COOKIE_MAX_AGE, 'HttpOnly', 'SameSite=Lax'];
        if ($secure) {
            $parts[] = 'Secure';
        }

        return implode('; ', $parts);
    }

    /**
     * The form shown again with the error and everything filled in.
     *
     * @param  Who  $who
     * @param  array<string, string>  $fields
     */
    private function again(Request $request, array $who, array $fields, string $error, int $status): Response
    {
        $cart = CheckoutPage::cart($request, $who, CheckoutPage::destination($fields));
        if ($cart['lines'] === [] || ! $cart['ok']) {
            return self::backToCart($cart['lines']);
        }
        $response = $this->page->draw($request, $who, $cart, $fields, ['values' => $fields, 'error' => $error], '');
        if ($response === null) {
            return response(self::FAILED_PAGE, 502, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex']);
        }
        if ($response->getStatusCode() === 200) {
            $response->setStatusCode($status);
        }
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    /**
     * The form fields as texts; a field sent twice becomes its values joined with commas, as Node read it.
     *
     * @return array<string, string>
     */
    private static function fieldsOf(Request $request): array
    {
        $fields = [];
        foreach (ShopFormInput::rawFields($request) as $name => $value) {
            $fields[$name] = is_array($value) ? implode(',', $value) : $value;
        }

        return $fields;
    }

    /** A short plain-text answer. */
    private static function text(string $message, int $status): Response
    {
        return response($message, $status, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
    }
}
