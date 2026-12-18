<?php

namespace App\Domains\Webshop\Storefront\Models;

use App\Domains\Klanten\ShopCustomers;
use App\Domains\Settings\Modules;
use App\Domains\Webshop\Accounts\AccountData;
use App\Domains\Webshop\Accounts\ShopProfile;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\CartPrices;
use App\Domains\Webshop\Checkout\CheckoutCarts;
use App\Domains\Webshop\Checkout\CheckoutView;
use App\Domains\Webshop\Http\Accounts\ProjectListController;
use App\Domains\Webshop\Http\Accounts\ShopQuoteController;
use App\Domains\Webshop\Http\Orders\ShowShopOrderController;
use App\Domains\Webshop\Http\Orders\ShowShopOrderInvoiceController;
use App\Domains\Webshop\Http\Orders\SyncPaymentController;
use App\Domains\Webshop\Http\Returns\ShopReturnsController;
use App\Domains\Webshop\Insights\SearchMisses;
use App\Domains\Webshop\Insights\ShopFunnel;
use App\Domains\Webshop\Orders\CustomerOrderPage;
use App\Domains\Webshop\Orders\OrderAccess;
use App\Domains\Webshop\Orders\OrderBackorders;
use App\Domains\Webshop\Orders\OrderInvoices;
use App\Domains\Webshop\Orders\OrderPayments;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\QuoteRequests\QuoteRequests;
use App\Domains\Webshop\Redirects\ShopRedirects;
use App\Domains\Webshop\Returns\Returns;
use App\Domains\Webshop\ShippingSettings;
use App\Domains\Webshop\ShopPricer;
use App\Domains\Webshop\Storefront\Forms\CheckoutFormController;
use App\Domains\Webshop\Storefront\Forms\CheckoutPage;
use App\Domains\Webshop\Storefront\Forms\ShopAccountApi;
use App\Domains\Webshop\Storefront\Forms\ShopAccountFormController;
use App\Domains\Webshop\Storefront\Forms\ShopCaptcha;
use App\Domains\Webshop\Storefront\Forms\ShopCart;
use App\Domains\Webshop\Storefront\Forms\ShopCartFormController;
use App\Domains\Webshop\Storefront\Forms\ShopFormPages;
use App\Domains\Webshop\Storefront\Forms\ShopVisitor;
use App\Domains\Webshop\Storefront\ProfilePageController;
use App\Domains\Webshop\Storefront\Routes\ShopGate;
use App\Domains\Webshop\Storefront\ShopFallback;
use App\Domains\Webshop\Storefront\ShopPageRenderer;
use App\Domains\Webshop\Storefront\ShopSwitch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shop pages whose view model this app builds itself instead of asking the old storefront (Melding: TAK-0183).
 *
 * The switch `shopPhpModels` (Beheer > Instellingen, default on) is only an emergency stop: off, every page fetches its
 * model from the old storefront again as before. A preview of unpublished content (?voorbeeld=1) also keeps the old
 * path, because only the old storefront knows the beheer session that may see the concept.
 *
 * @phpstan-import-type Flags from ShopPageState
 * @phpstan-import-type Input from CmsPageModel
 * @phpstan-import-type CheckoutCart from CheckoutCarts
 * @phpstan-import-type Choice from CheckoutView
 * @phpstan-import-type Who from CheckoutPage
 */
final class NativeShopPages
{
    /** How long an order page waits before it asks the payment provider again for the same order. */
    private const int PAY_SYNC_SECONDS = 5;

    /** The switch setting. */
    public const string SWITCH = 'shopPhpModels';

    /** Orders per page of Mijn bestellingen (HISTORY_PAGE in storefront.js). */
    private const int HISTORY_PAGE = 25;

    /** Searches a minute per visitor (searchLimiter in storefront.js). */
    private const int SEARCHES_PER_MINUTE = 40;

    public function __construct(
        private readonly ShopPageRenderer $renderer,
        private readonly ShopSwitch $switch,
    ) {}

    /**
     * Whether this request gets a model built by this app.
     *
     * @param  Request  $request  The visitor's request.
     */
    public function handles(Request $request): bool
    {
        return $request->query('voorbeeld') !== '1' && $this->switch->on(self::SWITCH);
    }

    /**
     * The contact page /contact/ (contactHandler in storefront.js): the tiles from Beheer, the form, the outcome of a send.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $rootPrefix  Extra steps up for relative links: '../' on the test address, '' on the real one.
     * @param  array{error?: string, values?: array<string, string>}  $form  A refused send: its error and the filled-in values (empty = a plain visit).
     * @return Response|null The page; null when it could not be drawn.
     */
    public function contact(Request $request, string $rootPrefix, array $form = []): ?Response
    {
        $started = hrtime(true);
        $state = app(ShopPageState::class);
        $source = app(ShopModelSource::class);
        $flags = $state->flags($request);
        $model = ContactPageModel::of($source->content(), $flags, $source->groups(), [
            'plannerOn' => $state->plannerOn(),
            'version' => ShopModelSource::version(),
            'today' => ShopModelSource::today(),
            // The form posts to the contact API of this app (SpamGuard), which is always there.
            'formOn' => true,
            'sent' => $request->query('verstuurd') === '1',
            // The start of the fill time the form handler checks: never from a cache (Cache-Control no-store).
            'openedAt' => (int) floor(microtime(true) * 1000),
        ]);
        // A sent form that was refused (Melding: TAK-0184): its error and the values that may go back into the form.
        if ($form !== []) {
            $model['page'] = [...(is_array($model['page'] ?? null) ? $model['page'] : []), 'error' => $form['error'] ?? '', 'values' => (object) ($form['values'] ?? [])];
        }

        return $this->draw($request, $model, 'Shop/ContactPage', $rootPrefix, $flags, 'no-store', $started);
    }

    /**
     * The home page (homePage in storefront.js).
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $rootPrefix  Extra steps up for relative links: '../' on the test address, '' on the real one.
     * @return Response|null The page; null when it could not be drawn.
     */
    public function home(Request $request, string $rootPrefix): ?Response
    {
        $started = hrtime(true);
        $input = $this->input($request);
        $model = HomePageModel::of($input);

        return $this->draw($request, $model, 'Shop/HomePage', $rootPrefix, $input['shop'], null, $started);
    }

    /**
     * A page from Beheer: /over-ons/, /pagina/<slug>/, /kennisbank/..., /advies/... (the CMS routes in storefront.js).
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $path  The page path below the shop root with trailing slash, percent-encoding kept.
     * @param  string  $rootPrefix  Extra steps up for relative links.
     * @return Response|null The page; null for a page this app does not draw (a missing page, a default legal page),
     *                       which the caller then asks the old storefront for.
     */
    public function cms(Request $request, string $path, string $rootPrefix): ?Response
    {
        $started = hrtime(true);
        $input = $this->input($request);
        $query = $request->query('q');
        $model = self::cmsModel($path, is_string($query) ? $query : '', $input, self::cookieServices($input['shop']));
        if ($model === null) {
            return self::missing($request);
        }

        return $this->draw($request, $model, 'Shop/CmsPage', $rootPrefix, $input['shop'], null, $started);
    }

    /**
     * A main category page /groep/<slug>/ or a category page /categorie/<slug>/ (groupRoute/categoryRoute in
     * storefront.js): the category, its products after the filters of the address, the packagings and the
     * specification filters. With ordering on the page remembers itself as the last list (the cart's "verder winkelen").
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $kind  'groep' or 'categorie'.
     * @param  string  $slug  The slug from the address.
     * @param  string  $rootPrefix  Extra steps up for relative links.
     * @return Response|null The page; null for a category that does not exist (the old storefront's 404 page) or when
     *                       it could not be drawn.
     */
    public function browse(Request $request, string $kind, string $slug, string $rootPrefix): ?Response
    {
        $started = hrtime(true);
        $input = $this->input($request);
        $feed = app(ShopModelSource::class)->listFeed();
        $choice = ShopVisitor::cookie($request, ShopPageState::VAT_COOKIE);
        $model = BrowsePageModel::of($kind, $slug, ShopQuery::parse(ShopPageRenderer::rawQuery($request)), $input, [
            'articles' => $feed['articles'], 'specs' => $feed['specs'], 'vatChoice' => $choice ?? '',
        ]);
        if ($model === null) {
            return $this->moved($request, $kind, $slug) ?? self::missing($request);
        }
        $response = $this->draw($request, $model, 'Shop/BrowsePage', $rootPrefix, $input['shop'], null, $started);
        if ($response !== null && $input['shop']['ordering']) {
            $cookie = self::lastListCookie($request, $kind, $slug);
            if ($cookie !== null) {
                $response->headers->set('Set-Cookie', $cookie, false);
            }
        }

        return $response;
    }

    /**
     * The search page /zoeken/ (searchRoute in storefront.js): the matches for ?q=, the stock and specification filters
     * and the packagings. A search without any result (also without the stock filter) is recorded for Beheer, never
     * from the test address. The storefront's own limit of 40 searches a minute per visitor stays.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $rootPrefix  Extra steps up for relative links: '../' on the test address, '' on the real one.
     * @return Response|null The page or the limit's refusal; null when it could not be drawn.
     */
    public function search(Request $request, string $rootPrefix): ?Response
    {
        $limited = ShopGate::limited($request, 'zoeken', self::SEARCHES_PER_MINUTE);
        if ($limited !== null) {
            return $limited;
        }
        $started = hrtime(true);
        $input = $this->input($request);
        $feed = app(ShopModelSource::class)->listFeed();
        $choice = ShopVisitor::cookie($request, ShopPageState::VAT_COOKIE);
        $search = SearchPageModel::of(ShopQuery::parse(ShopPageRenderer::rawQuery($request)), $input, [
            'articles' => $feed['articles'], 'specs' => $feed['specs'], 'vatChoice' => $choice ?? '',
        ]);
        if ($search['text'] !== '' && $search['found'] === 0 && ! $search['onlyInStock'] && $rootPrefix === '') {
            app(SearchMisses::class)->record($search['text']);
        }

        return $this->draw($request, $search['model'], 'Shop/SearchPage', $rootPrefix, $input['shop'], null, $started);
    }

    /**
     * A product page /product/<slug>/ or a packaging page /product/<slug>/<verpakking>/ (productRoute in storefront.js):
     * the product or subartikel, the chosen subartikel and packaging, lead time, delivery terms, related articles and
     * the stock alert. A visit counts in the funnel (step "product"), not for bots and staff.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $slug  The product slug from the address.
     * @param  string|null  $pack  The packaging segment (null on the page per unit).
     * @param  string  $rootPrefix  Extra steps up for relative links.
     * @return Response|null The page; null for a product or packaging page that does not exist (the old storefront's
     *                       404 page) or when it could not be drawn.
     */
    public function product(Request $request, string $slug, ?string $pack, string $rootPrefix): ?Response
    {
        $started = hrtime(true);
        $input = $this->input($request);
        $source = app(ShopModelSource::class);
        $modules = app(Modules::class);
        $model = ProductPageModel::of($slug, $pack, ShopQuery::parse(ShopPageRenderer::rawQuery($request)), $input, [
            'articles' => $source->listFeed()['articles'],
            'product' => $source->productFeed(),
            'vatChoice' => ShopVisitor::cookie($request, ShopPageState::VAT_COOKIE) ?? '',
            'utcToday' => gmdate('Y-m-d'),
        ], ['related' => $modules->isOn('gerelateerde-artikelen'), 'alerts' => $modules->isOn('webshop-voorraadmelding')]);
        if ($model === null) {
            return $this->moved($request, ShopRedirects::PRODUCT, $slug) ?? self::missing($request);
        }
        $response = $this->draw($request, $model, 'Shop/ProductPage', $rootPrefix, $input['shop'], null, $started);
        // Counted once the page is there: a page that could not be drawn is answered by the fallback, which counts it.
        if ($response !== null && ! $input['shop']['staff'] && ! self::looksLikeBot($request)) {
            app(ShopFunnel::class)->count('product');
        }

        return $response;
    }

    /**
     * The cart page /winkelwagen/ (cartHandler in storefront.js): the cart cookie priced for this visitor as the price
     * API does it, the notices of the address, the shipping hint and the actions. A visit with lines counts in the funnel
     * (step "cart"), not on the test address and not for bots and staff.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $rootPrefix  Extra steps up for relative links.
     * @param  bool  $test  Whether this is the test address /test/winkelwagen/.
     * @return Response|null The page; null with ordering off (the old storefront's 404 page) or when it could not be drawn.
     */
    public function cart(Request $request, string $rootPrefix, bool $test): ?Response
    {
        $started = hrtime(true);
        $input = $this->input($request);
        if (! $input['shop']['ordering']) {
            return self::missing($request);
        }
        $visitor = app(ShopVisitor::class);
        $user = $visitor->user($request);
        $customer = $user === null ? null : $visitor->customer($user);
        $buyer = $customer['buyer'] ?? Buyer::guest();
        $priced = app(CartPrices::class)->priced(ShopCart::read($request), $buyer, null, null);
        // A business customer gets the project lists and, from the minimum amount, the quote request (on the API).
        $businessCustomer = $customer !== null && $buyer->isBusiness();
        $model = CartPageModel::of($priced, app(ShippingSettings::class)->config(), ShopQuery::parse(ShopPageRenderer::rawQuery($request)), $input, [
            'paymentOptions' => CheckoutPage::paymentOptions($buyer->isBusiness()),
            'quoteRequest' => $businessCustomer && $priced['quote_request'],
            'projectList' => $businessCustomer,
            'continuePath' => CartPageModel::lastListPath(ShopVisitor::cookie($request, 'aquatech_laatste_lijst')),
        ]);
        $response = $this->draw($request, $model, 'Shop/CartPage', $rootPrefix, $input['shop'], 'no-store', $started);
        if ($response !== null && ! $test && $priced['cart']['lines'] !== [] && ! $input['shop']['staff'] && ! self::looksLikeBot($request)) {
            app(ShopFunnel::class)->count('cart');
        }

        return $response;
    }

    /**
     * The wholesale window /groothandel/ (wholesaleHandler in storefront.js): only for a signed-in wholesale customer
     * while ordering is on; a visitor who is not signed in goes to the login page, anyone else gets the 404 page.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $rootPrefix  Extra steps up for relative links: '../' on the test address, '' on the real one.
     * @param  array<string, mixed>  $page  The outcome of an action and the pasted text (ShopWholesaleFormController); empty on a visit.
     * @return Response|null The page, the redirect or the 404 page; null when it could not be drawn.
     */
    public function wholesale(Request $request, string $rootPrefix, array $page = []): ?Response
    {
        $started = hrtime(true);
        $visitor = app(ShopVisitor::class);
        if (! $visitor->orderingOn()) {
            return app(ShopFormPages::class)->notFound($request, '../');
        }
        $user = $visitor->user($request);
        if ($user === null) {
            return ProfilePageController::relative('../inloggen/', $request->isMethod('POST') ? 303 : 302);
        }
        $customer = $visitor->customer($user);
        if ($customer === null || ! $customer['buyer']->wholesale) {
            return app(ShopFormPages::class)->notFound($request, '../');
        }
        $input = $this->input($request);
        $model = WholesalePageModel::of($input, $customer['buyer']->wholesaleDiscountBp / 100, self::recentOrders($customer['id']), $page);

        return $this->draw($request, $model, 'Shop/WholesalePage', $rootPrefix, $input['shop'], 'no-store', $started);
    }

    /**
     * The checkout form /afrekenen/ (checkoutHandler in storefront.js and the re-render of the form): the visitor's
     * details, the addresses and the money of this checkout (CheckoutView). Never kept by a cache.
     *
     * @param  Request  $request  The visitor's request.
     * @param  Who  $who  Who checks out (CheckoutPage::who).
     * @param  CheckoutCart  $cart  The priced cart.
     * @param  Choice  $choice  The country, method and totals.
     * @param  array{values: array<string, string>, error: string}|null  $form  A form shown again; null for the page itself.
     * @param  string  $rootPrefix  Extra steps up for relative links.
     * @param  int  $status  The status of the answer (a refused form keeps its own).
     * @return Response|null The page; null when it could not be drawn.
     */
    public function checkout(Request $request, array $who, array $cart, array $choice, ?array $form, string $rootPrefix, int $status = 200): ?Response
    {
        $started = hrtime(true);
        $input = $this->input($request);
        $model = OrderPageModel::checkout($input, $cart, $choice, self::viewerOf($who), $who['payment_options'], $who['user'] === null, $form, (string) Str::uuid(), (string) (int) floor(microtime(true) * 1000));

        return $this->draw($request, $model, 'Shop/OrderPage', $rootPrefix, $input['shop'], 'no-store', $started, $status);
    }

    /**
     * The checkout login wall (checkoutLoginModel): log in, make an account or (when allowed) order as a guest.
     *
     * @param  Request  $request  The visitor's request.
     * @param  CheckoutCart  $cart  The priced cart.
     * @param  string  $rootPrefix  Extra steps up for relative links.
     * @return Response|null The page; null when it could not be drawn.
     */
    public function checkoutLogin(Request $request, array $cart, string $rootPrefix): ?Response
    {
        $started = hrtime(true);
        $input = $this->input($request);

        return $this->draw($request, OrderPageModel::checkoutLogin($input, $cart, CheckoutPage::guestAllowed()), 'Shop/OrderPage', $rootPrefix, $input['shop'], 'no-store', $started);
    }

    /**
     * The order page /bestelling/<id>/ (orderHandler in storefront.js, API mode): the personal link of a guest is
     * exchanged for a cookie, a visitor without access gets the neutral page, an open online payment is looked up at
     * the provider first, then the order with its invoice, returns and (for an account) what can still be changed.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $id  The order id from the address.
     * @param  string  $rootPrefix  Extra steps up for relative links.
     * @param  (callable(array<mixed>): array<mixed>)|null  $transform  Changes the model before it is drawn (a refused form on the page).
     * @return Response|null The page or redirect; null when it could not be drawn.
     */
    public function order(Request $request, string $id, string $rootPrefix, ?callable $transform = null): ?Response
    {
        $started = hrtime(true);
        $visitor = app(ShopVisitor::class);
        if (! $visitor->orderingOn()) {
            return app(ShopFormPages::class)->notFound($request, '../');
        }
        $limited = ShopFormPages::visitorLimited($request, 'order-page');
        if ($limited !== null) {
            return $limited;
        }
        $query = ShopQuery::parse(ShopPageRenderer::rawQuery($request));
        if (array_key_exists('k', $query)) {
            // The personal link of a mail: the token becomes a cookie and the visitor goes on to the address without it, so
            // it is never in the address bar, the history, the Referer or the measurement.
            $token = $query['k'];
            if (! is_string($token) || ! self::guestLinkValid($id, $token)) {
                $input = $this->input($request);
                $response = $this->draw($request, OrderPageModel::guestLinkInvalid($input), 'Shop/OrderPage', $rootPrefix, $input['shop'], 'no-store', $started, 404);
                $response?->headers->set('Referrer-Policy', 'no-referrer');

                return $response;
            }
            $response = ProfilePageController::relative('./', 302);
            $response->headers->set('Set-Cookie', CheckoutFormController::guestCookie($request, $id, $token), false);
            $response->headers->set('Cache-Control', 'no-store');
            $response->headers->set('Referrer-Policy', 'no-referrer');

            return $response;
        }
        $input = $this->input($request);
        $access = $visitor->orderAccess($request, $id);
        if ($access === null) {
            return $this->draw($request, OrderPageModel::guestNoAccess($input), 'Shop/OrderPage', $rootPrefix, $input['shop'], 'no-store', $started);
        }
        $api = self::orderApiRequest($request, $access);
        $order = $access['order'];
        // At most one provider lookup per order every few seconds: reloading the page must not call the provider each time.
        if ($order->payment_method === 'online' && $order->pay_status === WebOrder::PAY_OPEN
            && Cache::add('order-page-pay-sync:'.$order->id, 1, self::PAY_SYNC_SECONDS)) {
            // Back from the payment page (or an open payment): the outcome first from the provider, the webhook can still be on its way.
            try {
                app(SyncPaymentController::class)($api, app(OrderPayments::class), $order->id);
            } catch (\Throwable $failure) {
                report($failure);
            }
        }
        $found = self::json(app(ShowShopOrderController::class)($api, $order->id, app(OrderBackorders::class)), 'order');
        if ($found === null) {
            return $this->draw($request, OrderPageModel::guestNoAccess($input), 'Shop/OrderPage', $rootPrefix, $input['shop'], 'no-store', $started);
        }
        $mapped = OrderPageModel::fromApi($found, ! $access['guest']);
        $invoice = self::json(app(ShowShopOrderInvoiceController::class)($api, $order->id, app(OrderInvoices::class)), 'invoice');
        $overview = app(ShopReturnsController::class)($api, $order->id, app(Returns::class));
        $returns = OrderPageModel::returnsFromApi($overview->getStatusCode() === 200 ? self::jsonOf($overview) : []);
        $options = OrderPageModel::options($query, $mapped, OrderPageModel::invoiceFromApi($invoice), $access['guest'], $access['user'] !== null, $returns);
        $model = OrderPageModel::order($input, $mapped, $options);
        if ($transform !== null) {
            $changed = [];
            foreach ($transform($model) as $key => $value) {
                $changed[(string) $key] = $value;
            }
            $model = $changed;
        }

        return $this->draw($request, $model, 'Shop/OrderPage', $rootPrefix, $input['shop'], 'no-store', $started);
    }

    /**
     * Whether a personal link of a mail opens a guest order (guestTokenValid in api-web-orders.js): a token of the right
     * form, of an order without customer.
     */
    private static function guestLinkValid(string $id, string $token): bool
    {
        if (preg_match(ShopVisitor::ORDER_ID, $id) !== 1 || preg_match('/^(gst_[A-Za-z0-9]{40}|[A-Za-z0-9_-]{43})$/', $token) !== 1) {
            return false;
        }
        $order = WebOrder::query()->select(['id', 'customer_id', 'guest_token_hash'])->find($id);

        return $order !== null && $order->customer_id === null && $order->guest_token_hash !== null && hash_equals((string) $order->guest_token_hash, WebOrder::hashToken($token));
    }

    /**
     * The request the order API sees for this visitor: the customer of the signed-in account or the guest token, as the
     * old storefront sent them (accessOf in api-web-orders.js); never the visitor's own headers.
     *
     * @param  Request  $request  The visitor's request.
     * @param  array{order: WebOrder, user: mixed, customer: array{id: string, buyer: Buyer}|null, guest: bool}  $access  The visitor's access to the order.
     */
    private static function orderApiRequest(Request $request, array $access): Request
    {
        $api = Request::create('/', 'GET', $access['guest'] || $access['customer'] === null ? [] : ['customer_id' => $access['customer']['id']]);
        if ($access['guest']) {
            $api->headers->set(OrderAccess::GUEST_HEADER, (string) ShopVisitor::guestToken($request, $access['order']->id));
        }

        return $api;
    }

    /**
     * One part of a JSON answer of the order API, or null when it did not answer 200 or the part is missing.
     *
     * @return array<string, mixed>|null
     */
    private static function json(JsonResponse $response, string $key): ?array
    {
        if ($response->getStatusCode() !== 200) {
            return null;
        }
        $part = self::jsonOf($response)[$key] ?? null;
        if (! is_array($part)) {
            return null;
        }
        $found = [];
        foreach ($part as $name => $value) {
            $found[(string) $name] = $value;
        }

        return $found;
    }

    /**
     * A JSON answer as the old storefront read it (decoded: objects are arrays).
     *
     * @return array<string, mixed>
     */
    private static function jsonOf(JsonResponse $response): array
    {
        $decoded = json_decode((string) $response->getContent(), true);
        $found = [];
        foreach (is_array($decoded) ? $decoded : [] as $name => $value) {
            $found[(string) $name] = $value;
        }

        return $found;
    }

    /**
     * The checkout viewer (viewerFromAccount in api-shop-accounts.js): name and e-mail of the account, the company of
     * the customer and the approved VAT number of a business customer; all empty for a guest.
     *
     * @param  Who  $who
     * @return array{displayName: string, email: string, companyName: string, vatNumber: string}
     */
    private static function viewerOf(array $who): array
    {
        if ($who['user'] === null) {
            return ['displayName' => '', 'email' => '', 'companyName' => '', 'vatNumber' => ''];
        }
        $account = AccountData::of($who['user'], app(ShopCustomers::class));
        $customer = is_array($account['customer']) ? $account['customer'] : null;
        $business = $customer !== null && ($customer['group'] ?? null) === 'zakelijk';

        return [
            'displayName' => JsValue::truthy($account['name']) ? JsValue::string($account['name']) : '',
            'email' => JsValue::truthy($account['email']) ? JsValue::string($account['email']) : '',
            'companyName' => $customer !== null && JsValue::truthy($customer['company_name'] ?? null) ? JsValue::string($customer['company_name']) : '',
            'vatNumber' => $business && JsValue::truthy($customer['vat_number'] ?? null) ? JsValue::string($customer['vat_number']) : '',
        ];
    }

    /**
     * A page in the account frame (the shop layout with a noindex head) whose content the caller fills in: the base that
     * the old storefront's e-mail-bevestigen/ model gave (baseOf in storefront-vue-account-model.js), passed through the
     * caller's transform (ProfilePageController::draw: login wall, notices, 404 page, ...).
     *
     * @param  Request  $request  The visitor's request (read with GET).
     * @param  callable(array<mixed>): array<mixed>  $transform  Fills in head, root, scripts and page.
     * @return Response|null The page; null when it could not be drawn.
     */
    public function frame(Request $request, callable $transform): ?Response
    {
        $started = hrtime(true);
        $input = $this->input($request);
        $shop = $input['shop'];
        $title = 'E-mailadres bevestigen';
        $model = $transform([
            'layout' => ShopLayout::layout($input['content'], $shop, $input['groups'], $input['plannerOn'], $input['version'], $input['today']),
            'head' => [...ShopLayout::head($shop, ['title' => $title." \u{2013} ".ShopLayout::SHOP_NAME, 'description' => $title.' bij '.ShopLayout::SHOP_NAME.'.', 'canonicalPath' => null, 'ogImage' => '', 'ogType' => 'website', 'jsonLd' => []], $input['version']), 'events' => ''],
            'canonical' => false,
            'root' => '../',
            'scripts' => ['page' => ''],
        ]);

        /** @var array<string, mixed> $model */
        return $this->draw($request, $model, 'Shop/AccountPage', '', $shop, 'no-store', $started);
    }

    /**
     * The account pages (the accountRoute handlers in storefront.js, API mode): log in, register, forgotten and new
     * password, confirm e-mail address, Mijn account, Mijn bestellingen, the project lists, the quotes and the quote
     * request form below the cart. The same redirects, 404 pages and headers as the old storefront.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $path  The address below the shop root with a trailing slash (e.g. 'account/offertes/<id>/').
     * @param  string  $rootPrefix  Extra steps up for relative links: '../' on the test address, '' on the real one.
     * @param  (callable(array<mixed>): array<mixed>)|null  $transform  A form handler's changes to the model (a refused form drawn again).
     * @return Response|null The page or a redirect; null when the address is no account page or it could not be drawn.
     */
    public function account(Request $request, string $path, string $rootPrefix, ?callable $transform = null): ?Response
    {
        $started = hrtime(true);
        $visitor = app(ShopVisitor::class);
        $pages = app(ShopFormPages::class);
        $user = $visitor->user($request);
        $opened = (string) (int) floor(microtime(true) * 1000);
        $query = $request->query->all();
        $text = static fn (string $name): string => is_string($query[$name] ?? null) ? $query[$name] : '';
        $segments = explode('/', trim($path, '/'));
        $id = $segments[2] ?? null;
        if ($id !== null && (count($segments) !== 3 || ! in_array($segments[1], ['projectlijsten', 'offertes'], true))) {
            return self::missing($request);
        }
        $page = $id === null ? trim($path, '/') : $segments[0].'/'.$segments[1].'/:id';
        $cache = 'no-store';
        $noReferrer = false;
        switch ($page) {
            case 'inloggen':
            case 'registreren':
                $next = ShopAccountFormController::nextOf($text('volgende'));
                if ($user !== null) {
                    return ProfilePageController::relative(ShopAccountFormController::destination($next, '../account/'), 302);
                }
                $cache = null;
                $model = $page === 'inloggen'
                    ? AccountPageModel::login($this->input($request), $next)
                    : AccountPageModel::register($this->input($request), $next === 'afrekenen' ? $next : '', $opened);
                break;
            case 'wachtwoord-vergeten':
                $model = AccountPageModel::forgot($this->input($request), $opened);
                break;
            case 'planner':
                // The planner link (accountRoute('/planner') in storefront.js): with an account straight into the
                // planner, without ?account straight into drawing; the sign-up form only with ?account.
                if (! app(ShopPageState::class)->plannerOn()) {
                    return $pages->notFound($request, '../');
                }
                if ($user !== null) {
                    return ProfilePageController::relative('../app/beregening/', 302);
                }
                parse_str(ShopPageRenderer::rawQuery($request) ?? '', $raw);
                if (! array_key_exists('account', $raw)) {
                    return ProfilePageController::relative('../app/beregening/?tekenen', 302);
                }
                $model = AccountPageModel::planner($this->input($request), $opened);
                break;
            case 'wachtwoord-herstellen':
                $noReferrer = true;
                $model = AccountPageModel::reset($this->input($request), self::linkOf($query, ['token', 'email']));
                break;
            case 'e-mail-bevestigen':
                $noReferrer = true;
                $model = AccountPageModel::verify($this->input($request), self::linkOf($query, ['id', 'exp', 'sig']));
                break;
            case 'account':
                if ($user === null) {
                    return ProfilePageController::relative('../inloggen/', 302);
                }
                $account = AccountData::of($user, app(ShopCustomers::class));
                $customer = is_array($account['customer']) ? $account['customer'] : null;
                $business = $customer !== null && ($customer['group'] ?? null) === 'zakelijk';
                $ordering = $visitor->orderingOn();
                $profile = $customer === null
                    ? ['customerGroup' => '', 'companyName' => '', 'kvkNumber' => '', 'vatNumber' => '', 'businessRequest' => '']
                    : [
                        'customerGroup' => $business ? 'zakelijk' : '', 'companyName' => JsValue::truthy($customer['company_name'] ?? null) ? JsValue::string($customer['company_name']) : '', 'kvkNumber' => '',
                        'vatNumber' => $business && JsValue::truthy($customer['vat_number'] ?? null) ? JsValue::string($customer['vat_number']) : '',
                        'businessRequest' => JsValue::truthy($customer['business_requested'] ?? null) && ! $business ? 'aangevraagd' : '',
                    ];
                $sent = $text('bevestiging');
                $model = AccountPageModel::account($this->input($request), [
                    'displayName' => JsValue::truthy($account['name']) ? JsValue::string($account['name']) : '', 'username' => JsValue::truthy($account['email']) ? JsValue::string($account['email']) : '',
                    'email' => JsValue::truthy($account['email']) ? JsValue::string($account['email']) : '', 'emailVerified' => (bool) $account['email_verified'], 'isCustomer' => $customer !== null,
                ], [
                    'ordering' => $ordering, 'projectLists' => $ordering && $business, 'shopQuotes' => $ordering && $business, 'profile' => $profile,
                    'requested' => ($query['aangevraagd'] ?? null) === '1', 'verification' => ['available' => true, 'sent' => in_array($sent, ['ja', 'nee', 'limiet'], true) ? $sent : ''],
                ], $opened);
                break;
            case 'bestellingen':
                if (! $visitor->orderingOn()) {
                    return $pages->notFound($request, '../');
                }
                if ($user === null) {
                    return ProfilePageController::relative('../inloggen/', 302);
                }
                $number = floor(JsValue::number($text('pagina')));
                $current = is_nan($number) || $number == 0 ? 1 : max(1, (int) min($number, CustomerOrderPage::MAX_PAGE));
                $customerId = $visitor->customer($user)['id'] ?? null;
                $model = AccountPageModel::orders($this->input($request), self::orderHistory($customerId, $current), $current, self::HISTORY_PAGE, self::backorders($customerId));
                break;
            case 'account/projectlijsten':
            case 'account/projectlijsten/:id':
            case 'account/offertes':
            case 'account/offertes/:id':
            case 'winkelwagen/offerte':
                $depth = str_repeat('../', count($segments));
                if (! $visitor->orderingOn()) {
                    return $pages->notFound($request, $depth);
                }
                if ($user === null) {
                    return ProfilePageController::relative($depth.'inloggen/', 303);
                }
                $answer = $this->accountApi($request, $page, $id);
                if ($answer instanceof Response) {
                    return $answer;
                }
                $notice = $text('melding');
                $model = match ($page) {
                    'account/projectlijsten' => AccountPageModel::projectLists($this->input($request), $answer, $notice),
                    'account/projectlijsten/:id' => AccountPageModel::projectList($this->input($request), $answer, $notice),
                    'account/offertes' => AccountPageModel::quotes($this->input($request), $answer, $notice),
                    'account/offertes/:id' => AccountPageModel::quote($this->input($request), $answer, $notice),
                    default => AccountPageModel::quoteForm($this->input($request), $answer, $text('lijst') !== '' ? ['project_list_id' => $text('lijst')] : [], ''),
                };
                break;
            default:
                return self::missing($request);
        }
        if ($transform !== null) {
            /** @var array<string, mixed> $model */
            $model = $transform($model);
        }
        $response = $this->draw($request, $model, 'Shop/AccountPage', $rootPrefix, $this->input($request)['shop'], $cache, $started);
        if ($response !== null && $noReferrer) {
            $response->headers->set('Referrer-Policy', 'no-referrer');
        }

        return $response;
    }

    /**
     * The fields of a link from the mail (linkOf in storefront.js): each cut to 200 characters, null when all are empty.
     *
     * @param  array<mixed>  $query  The query of the address.
     * @param  list<string>  $names  The field names.
     * @return array<string, string>|null
     */
    private static function linkOf(array $query, array $names): ?array
    {
        $fields = [];
        foreach ($names as $name) {
            $fields[$name] = mb_substr(is_string($query[$name] ?? null) ? $query[$name] : '', 0, 200);
        }

        return implode('', $fields) !== '' ? $fields : null;
    }

    /**
     * The webshop API's answer for a project list or quote page, as the storefront asked it (storefront-project-lists.js,
     * storefront-shop-quotes.js): the list page outcome, the one item, the 404 page or a redirect.
     *
     * @param  string  $page  The page pattern.
     * @param  string|null  $id  The id from the address.
     * @return Response|array<mixed> The outcome for the model, or the answer itself.
     */
    private function accountApi(Request $request, string $page, ?string $id): Response|array
    {
        $session = ShopProfile::tokenOf($request);
        $bucket = ['account', 120, 12000];
        if ($page === 'winkelwagen/offerte') {
            $user = app(ShopVisitor::class)->user($request);
            $buyer = $user === null ? null : ShopCartFormController::businessBuyer($user);
            if ($buyer === null || ! app(QuoteRequests::class)->offered(app(ShopPricer::class)->price(ShopCart::read($request), $buyer), $buyer)) {
                return ProfilePageController::relative('../', 303);
            }
            $out = ShopAccountApi::call($request, ProjectListController::class.'@index', [], $bucket, $session, 'GET');

            /** @var list<array<mixed>> $lists */
            $lists = $out['status'] === 200 && is_array($out['data']['data'] ?? null) ? array_values($out['data']['data']) : [];

            return $lists;
        }
        $quotes = str_starts_with($page, 'account/offertes');
        $controller = $quotes ? ShopQuoteController::class : ProjectListController::class;
        if ($id === null) {
            $out = ShopAccountApi::call($request, $controller.'@index', [], $bucket, $session, 'GET');
            $key = $quotes ? 'quotes' : 'lists';

            return $out['status'] === 200 && is_array($out['data']['data'] ?? null) ? [$key => $out['data']['data']] : ['error' => $out['status'] === 403 ? 'business_only' : 'failed'];
        }
        $out = preg_match(ShopVisitor::ORDER_ID, $id) === 1
            ? ShopAccountApi::call($request, $controller.'@show', [], $bucket, $session, 'GET', [$quotes ? 'quote' : 'list' => $id])
            : ['status' => 404, 'data' => []];
        $item = $out['data'][$quotes ? 'quote' : 'list'] ?? null;
        if ($out['status'] === 200 && is_array($item)) {
            return $item;
        }
        if ($out['status'] === 404) {
            return app(ShopFormPages::class)->notFound($request, '../../../');
        }

        return ProfilePageController::relative('../?melding=fout', 303);
    }

    /**
     * One page of the customer's order history as the API summarises it (listForUser in api-web-orders.js).
     *
     * @return array{items: list<array{id: string, number: string, createdAt: string|null, status: string, total: int|float}>, total: int}
     */
    private static function orderHistory(?string $customerId, int $page): array
    {
        if ($customerId === null) {
            return ['items' => [], 'total' => 0];
        }
        $answer = CustomerOrderPage::respond($customerId, Request::create('/', 'GET', ['page' => $page, 'per_page' => self::HISTORY_PAGE]));
        $body = json_decode((string) $answer->getContent(), true);
        $body = is_array($body) ? $body : [];
        $meta = is_array($body['meta'] ?? null) ? $body['meta'] : [];
        $items = [];
        foreach (is_array($body['data'] ?? null) ? $body['data'] : [] as $order) {
            if (is_array($order)) {
                $cents = is_int($order['total_incl_cents'] ?? null) ? $order['total_incl_cents'] : 0;
                $items[] = [
                    'id' => JsValue::string($order['id'] ?? null), 'number' => JsValue::string($order['number'] ?? null), 'createdAt' => is_string($order['created_at'] ?? null) ? $order['created_at'] : null,
                    'status' => JsValue::string($order['status'] ?? null), 'total' => $cents % 100 === 0 ? intdiv($cents, 100) : $cents / 100,
                ];
            }
        }
        $total = is_int($meta['total'] ?? null) && $meta['total'] > 0 ? $meta['total'] : count($items);

        return ['items' => $items, 'total' => $total];
    }

    /**
     * The customer's open backorder lines (backordersForUser in api-web-orders.js).
     *
     * @return list<array{orderId: mixed, orderNumber: mixed, name: mixed, code: mixed, unit: string, backorder: int|float, expectedOn: string|null}>
     */
    private static function backorders(?string $customerId): array
    {
        if ($customerId === null) {
            return [];
        }
        /** @var list<array<string, mixed>> $rows */
        $rows = json_decode((string) json_encode(app(OrderBackorders::class)->openLinesOf($customerId)), true) ?: [];

        return array_map(static fn (array $row): array => [
            'orderId' => $row['order_id'] ?? null, 'orderNumber' => $row['order_number'] ?? null, 'name' => JsValue::truthy($row['name'] ?? null) ? JsValue::string($row['name']) : '',
            'code' => JsValue::truthy($row['code'] ?? null) ? JsValue::string($row['code']) : '', 'unit' => JsValue::truthy($row['unit'] ?? null) ? JsValue::string($row['unit']) : '',
            'backorder' => is_int($row['backorder'] ?? null) || is_float($row['backorder'] ?? null) ? $row['backorder'] : 0, 'expectedOn' => is_string($row['expected_on'] ?? null) && $row['expected_on'] !== '' ? $row['expected_on'] : null,
        ], $rows);
    }

    /**
     * The customer's last five orders without the cancelled ones (orders.listForUser with limit 5 in the storefront).
     *
     * @param  string  $customerId  The customer.
     * @return list<array{id: string, number: string, createdAt: string|null, total: int|float}>
     */
    private static function recentOrders(string $customerId): array
    {
        $orders = WebOrder::query()->where('customer_id', $customerId)
            ->select(['id', 'number', 'status', 'total_incl_cents', 'created_at'])
            ->orderByDesc('created_at')->orderByDesc('number')->limit(5)->get();
        $recent = [];
        foreach ($orders as $order) {
            if ($order->status !== 'geannuleerd') {
                $cents = (int) $order->total_incl_cents;
                $recent[] = ['id' => (string) $order->id, 'number' => (string) $order->number, 'createdAt' => $order->created_at?->toIso8601String(), 'total' => $cents % 100 === 0 ? intdiv($cents, 100) : $cents / 100];
            }
        }

        return $recent;
    }

    /** Whether the visitor is a robot by its user agent, or has none (looksLikeBot in funnel.js). */
    public static function looksLikeBot(Request $request): bool
    {
        $agent = (string) $request->headers->get('user-agent', '');

        return $agent === '' || preg_match('/bot|crawl|spider|slurp|preview|monitor|uptime|curl|wget|python|headless|lighthouse|facebookexternalhit/i', $agent) === 1;
    }

    /**
     * The cookie that remembers the last list page (rememberList in storefront-cart.js), or null when the browser
     * already has it or the slug is too long.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $kind  'groep' or 'categorie'.
     * @param  string  $slug  The slug of the page.
     * @return string|null The Set-Cookie value.
     */
    public static function lastListCookie(Request $request, string $kind, string $slug): ?string
    {
        if ($slug === '' || JsValue::length($slug) > 80) {
            return null;
        }
        $encoded = rtrim(strtr(base64_encode(JsValue::stringify([$kind, $slug])), '+/', '-_'), '=');
        if (ShopVisitor::cookie($request, 'aquatech_laatste_lijst') === $encoded) {
            return null;
        }
        $attributes = ['aquatech_laatste_lijst='.$encoded, 'Path=/', 'HttpOnly', 'SameSite=Lax'];
        if ($request->headers->get('x-forwarded-proto') === 'https') {
            $attributes[] = 'Secure';
        }

        return implode('; ', $attributes);
    }

    /**
     * The model of a page from Beheer by its path, as the CMS routes of the old storefront choose it.
     *
     * @param  string  $path  The page path with trailing slash, percent-encoding kept.
     * @param  string  $query  The search text (?q=) of the knowledge base.
     * @param  Input  $input  The page inputs.
     * @param  array{analytics: bool, clarity: bool, captcha: bool, guestOrders: bool, onlinePayment: bool}|null  $services  What the shop uses, for the
     *                                                                                                                       default legal pages (null: no default legal pages).
     * @return array<string, mixed>|null The model; null for a page that does not exist.
     */
    public static function cmsModel(string $path, string $query, array $input, ?array $services = null): ?array
    {
        // The old router did not take an empty step or a broken percent-encoding: those stay with it.
        if (str_contains($path, '//') || preg_match('/%(?![0-9a-fA-F]{2})/', $path) === 1) {
            return null;
        }
        $segments = array_map('rawurldecode', explode('/', trim($path, '/')));
        $pages = $input['content']['pages'];
        $today = $input['today'];
        $count = count($segments);
        $first = $segments[0];
        if ($first === 'over-ons' && $count === 1) {
            $own = self::firstPage($pages, static fn (array $page): bool => ($page['slug'] ?? null) === 'over-ons');

            return $own !== null ? CmsPageModel::content($own, $input) : CmsPageModel::about($input);
        }
        if ($first === 'kennisbank' && $count === 1) {
            return CmsPageModel::knowledgeIndex('', $query, $input);
        }
        if ($first === 'kennisbank' && $count === 2) {
            return isset(ShopLayout::RUBRIEK_TITLES[$segments[1]]) ? CmsPageModel::knowledgeIndex($segments[1], $query, $input) : null;
        }
        if ($first === 'kennisbank' && $count === 3) {
            $page = self::firstPage($pages, static fn (array $page): bool => ($page['slug'] ?? null) === $segments[2] && ShopKnowledge::typeOf($page) === 'artikel' && ($page['rubriek'] ?? null) === $segments[1] && ShopKnowledge::isShown($page, $today));

            return $page !== null ? CmsPageModel::article($page, $input) : null;
        }
        if ($first === 'advies' && $count === 1) {
            return CmsPageModel::adviceIndex($input);
        }
        if ($first === 'advies' && $count === 2) {
            $page = self::firstPage($pages, static fn (array $page): bool => ($page['slug'] ?? null) === $segments[1] && ShopKnowledge::typeOf($page) === 'landing' && ShopKnowledge::isShown($page, $today));

            return $page !== null ? CmsPageModel::landing($page, $input) : null;
        }
        if ($first === 'pagina' && $count === 2) {
            $page = self::firstPage($pages, static fn (array $page): bool => ($page['slug'] ?? null) === $segments[1] && ShopKnowledge::typeOf($page) === 'informatie');
            // Without an own page a legal slug shows the default text (legalDefaults in storefront.js).
            $page ??= $services !== null ? ShopLegalPages::page($segments[1], self::contactOf($input), $services) : null;

            return $page !== null ? CmsPageModel::content($page, $input) : null;
        }

        return null;
    }

    /**
     * The permanent redirect (301) of a page that was merged into another one (Melding: TAK-0194, TAK-0195), or null
     * when this address has none. The query string of the visit goes along.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $kind  `product`, `groep` or `categorie`.
     * @param  string  $slug  The slug from the address.
     */
    private function moved(Request $request, string $kind, string $slug): ?Response
    {
        $path = app(ShopRedirects::class)->pathFor($kind, $slug);
        if ($path === null) {
            return null;
        }
        $query = (string) parse_url($request->getRequestUri(), PHP_URL_QUERY);

        return new RedirectResponse($path.($query === '' ? '' : '?'.$query), 301);
    }

    /**
     * The shop's 404 page for an address of a page that does not exist (the old storefront's notFoundPage), with links
     * back as many steps as the address is deep.
     *
     * @param  Request  $request  The visitor's request.
     */
    private static function missing(Request $request): Response
    {
        $uri = $request->getRequestUri();
        $question = strpos($uri, '?');

        return ShopFallback::notFound($request, $uri, $question === false ? $uri : substr($uri, 0, $question));
    }

    /**
     * What the shop really uses, for the cookie statement and the privacy statement (cookieServicesOf in storefront.js):
     * only services that are on are named.
     *
     * @param  Flags  $flags  The shop flags of this visitor.
     * @return array{analytics: bool, clarity: bool, captcha: bool, guestOrders: bool, onlinePayment: bool}
     */
    public static function cookieServices(array $flags): array
    {
        return [
            'analytics' => $flags['analytics'] !== '',
            'clarity' => $flags['clarity'] !== '',
            'captcha' => $flags['captcha'] !== '',
            'guestOrders' => CheckoutPage::guestAllowed(),
            'onlinePayment' => in_array('online', CheckoutPage::paymentOptions(false), true),
        ];
    }

    /**
     * The contact facts of the site settings (site.contact).
     *
     * @param  Input  $input  The page inputs.
     * @return array<string, mixed>
     */
    private static function contactOf(array $input): array
    {
        $site = $input['content']['site'];
        $contact = is_array($site['contact'] ?? null) ? $site['contact'] : [];

        /** @var array<string, mixed> $contact */
        return $contact;
    }

    /**
     * The first page that passes a test.
     *
     * @param  list<array<string, mixed>>  $pages  The published pages.
     * @param  callable(array<string, mixed>): bool  $test  The test.
     * @return array<string, mixed>|null
     */
    private static function firstPage(array $pages, callable $test): ?array
    {
        foreach ($pages as $page) {
            if ($test($page)) {
                return $page;
            }
        }

        return null;
    }

    /**
     * What every page model reads: content, visitor flags, catalogue, planner link, version and today.
     *
     * @param  Request  $request  The visitor's request.
     * @return Input
     */
    private function input(Request $request): array
    {
        $state = app(ShopPageState::class);
        $source = app(ShopModelSource::class);
        $catalogue = $source->catalogue();

        /** @var list<array<string, mixed>> $groups */
        $groups = $catalogue['groups'];

        return [
            'content' => $source->content(),
            'shop' => $state->flags($request),
            'groups' => $groups,
            'catalogue' => $catalogue,
            'plannerOn' => $state->plannerOn(),
            'version' => ShopModelSource::version(),
            'today' => ShopModelSource::today(),
        ];
    }

    /**
     * Draws a model and puts the shop page headers on it.
     *
     * @param  Request  $request  The visitor's request.
     * @param  array<string, mixed>  $model  The view model.
     * @param  string  $component  The Vue page.
     * @param  string  $rootPrefix  Extra steps up for relative links.
     * @param  Flags  $flags  The shop flags of this visitor (ShopPageState::flags).
     * @param  string|null  $cacheControl  The page's own Cache-Control, null for the default.
     * @param  int  $started  hrtime(true) when building the model began.
     * @param  int  $status  The status of the answer.
     * @return Response|null The page; null when the SSR server could not draw it.
     */
    private function draw(Request $request, array $model, string $component, string $rootPrefix, array $flags, ?string $cacheControl, int $started, int $status = 200): ?Response
    {
        $response = $this->renderer->draw($request, $model, $component, $rootPrefix, $status, (hrtime(true) - $started) / 1e6);
        if ($response === null) {
            return null;
        }
        ShopPageState::headers($response, $request, $flags, $cacheControl);
        app(ShopCaptcha::class)->allowScript($response);

        return $response;
    }
}
