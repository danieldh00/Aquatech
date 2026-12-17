<?php

namespace App\Domains\Webshop\Storefront\Models;

use App\Domains\Settings\Modules;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\CartPrices;
use App\Domains\Webshop\Insights\ShopFunnel;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\ShippingSettings;
use App\Domains\Webshop\Storefront\Forms\CheckoutPage;
use App\Domains\Webshop\Storefront\Forms\ShopCaptcha;
use App\Domains\Webshop\Storefront\Forms\ShopCart;
use App\Domains\Webshop\Storefront\Forms\ShopFormPages;
use App\Domains\Webshop\Storefront\Forms\ShopVisitor;
use App\Domains\Webshop\Storefront\ProfilePageController;
use App\Domains\Webshop\Storefront\ShopPageRenderer;
use App\Domains\Webshop\Storefront\ShopSwitch;
use Illuminate\Http\Request;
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
 */
final class NativeShopPages
{
    /** The switch setting. */
    public const string SWITCH = 'shopPhpModels';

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
        $model = self::cmsModel($path, is_string($query) ? $query : '', $input);
        if ($model === null) {
            return null;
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
            return null;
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
            return null;
        }
        if (! $input['shop']['staff'] && ! self::looksLikeBot($request)) {
            app(ShopFunnel::class)->count('product');
        }

        return $this->draw($request, $model, 'Shop/ProductPage', $rootPrefix, $input['shop'], null, $started);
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
            return null;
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
     * @return array<string, mixed>|null The model; null for a page that does not exist (or a default legal page).
     */
    public static function cmsModel(string $path, string $query, array $input): ?array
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

            return $page !== null ? CmsPageModel::content($page, $input) : null;
        }

        return null;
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
     * @return Response|null The page; null when the SSR server could not draw it.
     */
    private function draw(Request $request, array $model, string $component, string $rootPrefix, array $flags, ?string $cacheControl, int $started): ?Response
    {
        $response = $this->renderer->draw($request, $model, $component, $rootPrefix, 200, (hrtime(true) - $started) / 1e6);
        if ($response === null) {
            return null;
        }
        ShopPageState::headers($response, $request, $flags, $cacheControl);
        app(ShopCaptcha::class)->allowScript($response);

        return $response;
    }
}
