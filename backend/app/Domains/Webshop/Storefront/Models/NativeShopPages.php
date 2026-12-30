<?php

namespace App\Domains\Webshop\Storefront\Models;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Klanten\ShopCustomers;
use App\Domains\Settings\Modules;
use App\Domains\Webshop\Accounts\AccountData;
use App\Domains\Webshop\Accounts\ShopProfile;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\CartPrices;
use App\Domains\Webshop\Checkout\CheckoutCarts;
use App\Domains\Webshop\Checkout\CheckoutView;
use App\Domains\Webshop\Content\ContentSanitizer;
use App\Domains\Webshop\Http\Orders\ShowShopOrderController;
use App\Domains\Webshop\Http\Orders\ShowShopOrderInvoiceController;
use App\Domains\Webshop\Http\Orders\SyncPaymentController;
use App\Domains\Webshop\Http\Returns\ShopReturnsController;
use App\Domains\Webshop\Insights\SearchMisses;
use App\Domains\Webshop\Insights\ShopFunnel;
use App\Domains\Webshop\Orders\OrderAccess;
use App\Domains\Webshop\Orders\OrderBackorders;
use App\Domains\Webshop\Orders\OrderInvoices;
use App\Domains\Webshop\Orders\OrderPayments;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Redirects\ShopRedirects;
use App\Domains\Webshop\Returns\Returns;
use App\Domains\Webshop\ShippingSettings;
use App\Domains\Webshop\ShopPricer;
use App\Domains\Webshop\Storefront\Forms\CheckoutFormController;
use App\Domains\Webshop\Storefront\Forms\CheckoutPage;
use App\Domains\Webshop\Storefront\Forms\ShopCaptcha;
use App\Domains\Webshop\Storefront\Forms\ShopCart;
use App\Domains\Webshop\Storefront\Forms\ShopFormPages;
use App\Domains\Webshop\Storefront\Forms\ShopVisitor;
use App\Domains\Webshop\Storefront\ProfilePageController;
use App\Domains\Webshop\Storefront\Routes\ShopGate;
use App\Domains\Webshop\Storefront\ShopFallback;
use App\Domains\Webshop\Storefront\ShopPageRenderer;
use App\Domains\Webshop\Terms\ShopTermsVersions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * The shop pages: this app builds their view model and draws them (Melding: TAK-0183; the old storefront and its
 * emergency switch are gone, TAK-0201).
 *
 * @phpstan-import-type Flags from ShopPageState
 * @phpstan-import-type Input from CmsPageModel
 * @phpstan-import-type CheckoutCart from CheckoutCarts
 * @phpstan-import-type Choice from CheckoutView
 * @phpstan-import-type Who from CheckoutPage
 * @phpstan-import-type Policy from ShopPolicyPage
 */
final class NativeShopPages
{
    use AccountShopPages;

    /** How long an order page waits before it asks the payment provider again for the same order. */
    private const int PAY_SYNC_SECONDS = 5;

    /** Orders per page of Mijn bestellingen (HISTORY_PAGE in storefront.js). */
    private const int HISTORY_PAGE = 25;

    /** Searches a minute per visitor (searchLimiter in storefront.js). */
    private const int SEARCHES_PER_MINUTE = 40;

    public function __construct(
        private readonly ShopPageRenderer $renderer,
    ) {}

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
            'version' => ShopModelSource::assetVersion(),
            'today' => ShopModelSource::today(),
            // The form posts to the contact API of this app (SpamGuard), which is always there.
            'formOn' => true,
            'sent' => $request->query('verstuurd') === '1',
            // The start of the fill time the form handler checks: never from a cache (Cache-Control no-store).
            'openedAt' => (int) floor(microtime(true) * 1000),
            'values' => self::orderQuestion($request),
        ]);
        // A sent form that was refused (Melding: TAK-0184): its error and the values that may go back into the form.
        if ($form !== []) {
            $model['page'] = [...(is_array($model['page'] ?? null) ? $model['page'] : []), 'error' => $form['error'] ?? '', 'values' => (object) ($form['values'] ?? [])];
        }

        return $this->draw($request, $model, 'Shop/ContactPage', $rootPrefix, $flags, 'no-store', $started);
    }

    /**
     * The fields the link "Vraag over deze bestelling" on the order page fills in (?bestelnummer=, Melding: TAK-0546).
     *
     * @return array<string, string>
     */
    private static function orderQuestion(Request $request): array
    {
        $number = $request->query('bestelnummer');
        $number = is_string($number) ? mb_substr(trim(mb_scrub($number, 'UTF-8')), 0, 40) : '';

        return $number === '' ? [] : ['subject' => 'bestelling', 'orderNumber' => $number];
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
        $input = $this->input($request, true);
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
        $input = $this->input($request, self::showsProducts($path, app(ShopModelSource::class)->content()['pages']));
        if (trim($path, '/') === trim(ShopPolicyPage::OLD_WITHDRAWAL_PATH, '/') && ShopPolicyPage::replacesWithdrawal(self::policyOf($input))) {
            // Temporary: when the owner takes the new page away, the old one answers again.
            return ProfilePageController::relative('../'.ShopPolicyPage::SLUG.'/#herroepingsrecht', 302);
        }
        $query = $request->query('q');
        $model = self::cmsModel($path, is_string($query) ? $query : '', $input, self::cookieServices($input['shop']));
        if ($model === null && trim($path, '/') === trim(PlacePages::PATH, '/')) {
            // Temporary, while no place is published: this was the address of the planner, so an old bookmark keeps working.
            return ProfilePageController::relative('../app/beregening/', 302);
        }
        if ($model === null) {
            return self::movedArticle($request, $path, $input) ?? self::missing($request);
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
        $input = $this->input($request, true);
        $feed = app(ShopModelSource::class)->listFeed();
        $choice = ShopVisitor::cookie($request, ShopPageState::VAT_COOKIE);
        $model = BrowsePageModel::of($kind, $slug, ShopQuery::parse(ShopPageRenderer::rawQuery($request)), $input, [
            'articles' => CustomerShopPrices::onArticles($feed['articles'], $this->customerPrices($request, $input['shop'])), 'specs' => $feed['specs'], 'vatChoice' => $choice ?? '',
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
        $input = $this->input($request, true);
        $feed = app(ShopModelSource::class)->listFeed();
        $choice = ShopVisitor::cookie($request, ShopPageState::VAT_COOKIE);
        $search = SearchPageModel::of(ShopQuery::parse(ShopPageRenderer::rawQuery($request)), $input, [
            'articles' => CustomerShopPrices::onArticles($feed['articles'], $this->customerPrices($request, $input['shop'])), 'specs' => $feed['specs'], 'vatChoice' => $choice ?? '', 'index' => app(ShopModelSource::class)->searchIndex(),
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
        $input = $this->input($request, true);
        $feed = app(ShopModelSource::class)->productFeed(ProductPageModel::codes($slug, $input['catalogue']));
        $modules = app(Modules::class);
        $model = ProductPageModel::of($slug, $pack, ShopQuery::parse(ShopPageRenderer::rawQuery($request)), $input, [
            'articles' => CustomerShopPrices::onArticles($feed['articles'], $this->customerPrices($request, $input['shop'])),
            'product' => $feed['product'],
            'vatChoice' => ShopVisitor::cookie($request, ShopPageState::VAT_COOKIE) ?? '',
            'utcToday' => gmdate('Y-m-d'),
        ], ['related' => $modules->isOn('gerelateerde-artikelen'), 'alerts' => $modules->isOn('webshop-voorraadmelding')]);
        if ($model === null) {
            return $this->moved($request, ShopRedirects::PRODUCT, $slug) ?? self::renamed($request, $slug, $pack, $input['catalogue']) ?? self::ended($request, $slug, $input['catalogue']) ?? self::missing($request);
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
            'paymentOptions' => $customer === null ? (CheckoutPage::onlineAvailable() ? ['online'] : []) : CheckoutPage::paymentOptions($customer['id'], $priced['cart']['totals']['incl_cents']),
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
        $input = $this->input($request, true);
        // Every price on the window as the cart charges this customer: at the minimum and at each tier (Melding: TAK-0332).
        $quantities = [];
        $chosen = WholesalePageModel::choose($input['catalogue'], ShopQuery::parse(ShopPageRenderer::rawQuery($request)));
        foreach ($chosen['products'] as $product) {
            $code = JsValue::string($product['code'] ?? null);
            $wanted = [max(1, (int) JsValue::number(JsValue::string($product['minimum'] ?? null)))];
            foreach (ShopKnowledge::listOf($product['tiers'] ?? null) as $tier) {
                $wanted[] = max(1, (int) JsValue::number(JsValue::string($tier['minQty'] ?? null)));
            }
            $quantities[$code] = array_values(array_unique($wanted));
        }
        $unitPrices = app(ShopPricer::class)->unitPrices($quantities, $customer['buyer']);
        $customerPrice = static fn (string $code, int $qty): ?float => isset($unitPrices[$code][$qty]) ? $unitPrices[$code][$qty]['excl_cents'] / 100 : null;
        // The fixed wholesale discount of the customer card does not count with Prijsafspraken: no note about it.
        $discount = $customer['buyer']->hasAgreements() ? 0 : $customer['buyer']->wholesaleDiscountBp / 100;
        $model = WholesalePageModel::of($input, $discount, self::recentOrders($customer['id']), $page, $customerPrice, $chosen);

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
     * @param  array{postcode: string, street: string, city: string}|null  $known  The address the form starts with (customer card).
     * @return Response|null The page; null when it could not be drawn.
     */
    public function checkout(Request $request, array $who, array $cart, array $choice, ?array $form, string $rootPrefix, ?array $known = null): ?Response
    {
        $started = hrtime(true);
        $input = $this->input($request);
        $model = OrderPageModel::checkout($input, $cart, $choice, self::viewerOf($who), $who['payment_options'], $who['user'] === null, $form, (string) Str::uuid(), (string) (int) floor(microtime(true) * 1000), $who['payment_note']);
        if (is_array($model['page'] ?? null)) {
            // Which texts the customer agrees to; a tick for other texts does not count for these (Melding: TAK-0372).
            $mark = ShopTermsVersions::mark($this->termsTexts($request));
            $model['page']['termsVersion'] = $mark;
            if ($form !== null && ($form['values']['termsVersion'] ?? '') !== $mark) {
                $model['page']['terms'] = false;
            }
            if ($known !== null && is_array($model['page']['billing'] ?? null)) {
                $model['page']['billing'] = [...$model['page']['billing'], ...$known];
            }
        }

        return $this->draw($request, $model, 'Shop/OrderPage', $rootPrefix, $input['shop'], 'no-store', $started);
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
     * The request the order API sees for this visitor: the shop session of the signed-in customer (OrderAccess opens a
     * customer order only with it, Melding: TAK-0203) or the guest token; never the visitor's own headers.
     *
     * @param  Request  $request  The visitor's request.
     * @param  array{order: WebOrder, user: mixed, customer: array{id: string, buyer: Buyer}|null, guest: bool}  $access  The visitor's access to the order.
     */
    private static function orderApiRequest(Request $request, array $access): Request
    {
        $api = Request::create('/', 'GET');
        $session = ShopProfile::tokenOf($request);
        if (! $access['guest'] && $access['customer'] !== null && $session !== null) {
            $api->headers->set(ShopSessions::HEADER, $session);
        }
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
     * @param  array{analytics: bool, clarity: bool, ads?: bool, tagManager?: bool, captcha: bool, guestOrders: bool, onlinePayment: bool}|null  $services  What the shop uses, for the
     *                                                                                                                                                      default legal pages (null: no default legal pages).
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
        if ($first === 'beregening' && $count === 1) {
            return PlacePages::overview($input);
        }
        if ($first === 'beregening' && $count === 2) {
            $page = self::firstPage($pages, static fn (array $page): bool => ($page['slug'] ?? null) === $segments[1] && ShopKnowledge::typeOf($page) === ContentSanitizer::PLACE);

            return $page !== null ? PlacePages::page($page, $input) : null;
        }
        if ($first === 'pagina' && $count === 2) {
            $page = self::firstPage($pages, static fn (array $page): bool => ($page['slug'] ?? null) === $segments[1] && ShopKnowledge::typeOf($page) === 'informatie');
            // Without an own page a legal slug shows the default text (legalDefaults in storefront.js).
            $page ??= $services !== null ? ShopLegalPages::page($segments[1], self::contactOf($input), $services, self::policyOf($input)) : null;

            return $page !== null ? CmsPageModel::content($page, $input) : null;
        }

        return null;
    }

    /**
     * Whether a page from Beheer shows products: a landing or place page, a page with linked products or a page with a
     * block of products. Any other page needs only the menu.
     *
     * @param  string  $path  The page path below the shop root.
     * @param  list<array<string, mixed>>  $pages  The published pages.
     */
    public static function showsProducts(string $path, array $pages): bool
    {
        $steps = explode('/', trim($path, '/'));
        if (in_array($steps[0], ['advies', trim(PlacePages::PATH, '/')], true)) {
            return true;
        }
        $slug = rawurldecode($steps[count($steps) - 1]);
        foreach ($pages as $page) {
            if (($page['slug'] ?? null) === $slug && (($page['codes'] ?? []) !== [] || ($page['categories'] ?? []) !== [] || BlockModels::showProducts(ShopKnowledge::listOf($page['blocks'] ?? null)))) {
                return true;
            }
        }

        return false;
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

        return self::permanent($request, $path);
    }

    /**
     * The redirect of an old product address (Melding: TAK-0533): the name or the code of the article changed, and the
     * address is made of both. The product is recognised by the code at the end (ArticleDirectory::idByAddressEnd).
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $slug  The slug from the address.
     * @param  string|null  $pack  The packaging segment, which goes along.
     * @param  array<string, mixed>  $catalogue  The catalogue.
     */
    private static function renamed(Request $request, string $slug, ?string $pack, array $catalogue): ?Response
    {
        // Looked up among all articles: an address of an article that left the shop never goes to another one.
        $article = app(ArticleDirectory::class)->idByAddressEnd($slug);
        $now = $article === null ? null : ShopCatalogue::slugOfArticle($article, $catalogue);

        return $now === null || $now === $slug ? null : self::permanent($request, '/product/'.rawurlencode($now).'/'.($pack === null ? '' : rawurlencode($pack).'/'));
    }

    /**
     * The redirect of an article that was phased out and is sold out for good (Melding: TAK-0589): a sub-article to its
     * main product while the shop still shows that, any other to the nearest category above it that has a page.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $slug  The slug from the address.
     * @param  array<string, mixed>  $catalogue  The catalogue.
     */
    private static function ended(Request $request, string $slug, array $catalogue): ?Response
    {
        $articles = app(ArticleDirectory::class);
        $id = $articles->idByAddressEnd($slug);
        $ended = $id === null ? null : $articles->phasedOut($id);
        if ($ended === null) {
            return null;
        }
        $group = $ended['group_id'] === null ? null : ShopCatalogue::slugOfArticle($ended['group_id'], $catalogue);
        $path = $group !== null ? '/product/'.rawurlencode($group).'/' : ShopCatalogue::pathOfCategory($ended['categories'], $catalogue);

        return $path === null ? null : self::permanent($request, $path);
    }

    /**
     * The redirect of a knowledge base article that moved to another rubriek (Melding: TAK-0533): the rubriek is part of
     * the address, the slug of the article stays.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $path  The page path below the shop root.
     * @param  Input  $input  The page inputs.
     */
    private static function movedArticle(Request $request, string $path, array $input): ?Response
    {
        $steps = array_map('rawurldecode', explode('/', trim($path, '/')));
        if ($steps[0] !== 'kennisbank' || count($steps) !== 3) {
            return null;
        }
        $page = self::firstPage(ShopKnowledge::articles($input['content']['pages'], $input['today']), static fn (array $page): bool => ($page['slug'] ?? null) === $steps[2]);
        $now = $page === null ? '' : ShopLayout::pagePath($page);

        return $now === '' || $now === implode('/', $steps).'/' ? null : self::permanent($request, '/'.$now);
    }

    /** A permanent redirect (301) to a path of the shop; the query string of the visit goes along. The browser asks again, so a name that is changed back never loops. */
    private static function permanent(Request $request, string $path): Response
    {
        $query = (string) parse_url($request->getRequestUri(), PHP_URL_QUERY);

        return new RedirectResponse($path.($query === '' ? '' : '?'.$query), 301, ['Cache-Control' => 'no-cache']);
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
     * @return array{analytics: bool, clarity: bool, ads?: bool, tagManager?: bool, captcha: bool, guestOrders: bool, onlinePayment: bool}
     */
    public static function cookieServices(array $flags): array
    {
        return [
            'analytics' => $flags['analytics'] !== '',
            'clarity' => $flags['clarity'] !== '',
            'ads' => ($flags['ads'] ?? '') !== '',
            'tagManager' => ($flags['tagManager'] ?? '') !== '',
            'captcha' => $flags['captcha'] !== '',
            'guestOrders' => CheckoutPage::guestAllowed(),
            'onlinePayment' => CheckoutPage::onlineAvailable(),
        ];
    }

    /**
     * Where the links about shipping, returns and withdrawal go (Melding: TAK-0372).
     *
     * @param  Input  $input  The page inputs.
     * @return Policy
     */
    public static function policyOf(array $input): array
    {
        return ShopPolicyPage::of($input['content']['pages'], $input['today'], $input['shop']['coolingOffDays'] ?? ShopPolicyPage::DEFAULT_DAYS);
    }

    /**
     * The terms, shipping and returns, withdrawal and privacy texts as the shop shows them now (Melding: TAK-0372), kept
     * with an order as the version the customer agreed to.
     *
     * @param  Request  $request  The visitor's request.
     * @return list<array{slug: string, title: string, html: string}> A page that does not exist is left out.
     */
    public function termsTexts(Request $request): array
    {
        $input = $this->input($request);
        $texts = [];
        foreach (['algemene-voorwaarden', ShopPolicyPage::SLUG, 'herroepingsrecht', 'privacyverklaring'] as $slug) {
            $page = self::firstPage($input['content']['pages'], static fn (array $page): bool => ($page['slug'] ?? null) === $slug && ShopKnowledge::typeOf($page) === 'informatie');
            if ($slug === 'herroepingsrecht' && ShopPolicyPage::replacesWithdrawal(self::policyOf($input))) {
                continue;
            }
            $page ??= ShopLegalPages::page($slug, self::contactOf($input), self::cookieServices($input['shop']), self::policyOf($input));
            if ($page !== null) {
                $texts[] = ['slug' => $slug, 'title' => JsValue::string($page['title'] ?? null), 'html' => ShopKnowledge::htmlOf($page)];
            }
        }

        return $texts;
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
     * @param  bool  $products  Whether the page shows products; without them only the menu is read, not the whole catalogue.
     * @return Input
     */
    private function input(Request $request, bool $products = false): array
    {
        $state = app(ShopPageState::class);
        $source = app(ShopModelSource::class);
        $flags = $state->flags($request);
        // A business customer sees the prices of its own Prijsafspraken, as the cart charges them (Melding: TAK-0332).
        $catalogue = $products ? CustomerShopPrices::onCatalogue($source->catalogue(), $this->customerPrices($request, $flags)) : ['groups' => $source->groups()];

        /** @var list<array<string, mixed>> $groups */
        $groups = $catalogue['groups'];

        return [
            'content' => $source->content(),
            'shop' => $flags,
            'groups' => $groups,
            'catalogue' => $catalogue,
            'plannerOn' => $state->plannerOn(),
            'version' => ShopModelSource::assetVersion(),
            'today' => ShopModelSource::today(),
        ];
    }

    /**
     * The prices of the signed-in business customer (CustomerShopPrices); nothing to look up for anyone else.
     *
     * @param  Request  $request  The visitor's request.
     * @param  Flags  $flags  The shop flags of this visitor.
     * @return array<string, array{business: array{excl_cents: int, incl_cents: int, list_excl_cents: int, category_discount_bp: int}, packagings: array<string, array{excl_cents: int, incl_cents: int}>}>
     */
    private function customerPrices(Request $request, array $flags): array
    {
        return $flags['business'] ? app(CustomerShopPrices::class)->of($request) : [];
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
