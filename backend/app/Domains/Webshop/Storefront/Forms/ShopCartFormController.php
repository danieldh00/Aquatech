<?php

namespace App\Domains\Webshop\Storefront\Forms;

use App\Domains\Settings\Modules;
use App\Domains\Webshop\Accounts\ShopProfile;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\Insights\ShopFunnel;
use App\Domains\Webshop\ShopPricer;
use App\Domains\Webshop\StockAlerts\StockAlerts;
use App\Domains\Webshop\Storefront\Models\JsValue;
use App\Domains\Webshop\Storefront\Models\ShopModelSource;
use App\Domains\Webshop\Storefront\ProfilePageController;
use App\Domains\Webshop\Storefront\Routes\ShopGate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

/**
 * The cart forms of the shop and the stock alert, handled by Laravel instead of the old storefront (Melding: TAK-0184):
 * a cart action (POST /winkelwagen/: add, set, remove, clear), "Alles in winkelwagen" of Vaak samen besteld (POST
 * /winkelwagen/samen/) and the stock alert of an article that is not in stock (POST /voorraadmelding/). Step for step as
 * their handlers in hub/backend/src/webshop/storefront.js and storefront-cart.js (API mode): the same limits, cross-site
 * refusal, cookie, funnel step and redirects.
 */
final class ShopCartFormController
{
    /** The storefront's body limit of the cart form (express.urlencoded 4kb). */
    private const CART_BODY_BYTES = 4096;

    /** The body limit of Vaak samen besteld (2kb, at most 10 fields). */
    private const TOGETHER_BODY_BYTES = 2048;

    private const TOGETHER_FIELDS = 10;

    /** The storefront's limit on stock alerts: 8 per visitor per hour. */
    private const ALERTS_PER_HOUR = 8;

    /** A cart code as the storefront cuts it (CART_CODE_MAX). */
    private const CODE_MAX = 81;

    /** A user agent the storefront's funnel does not count (looksLikeBot in funnel.js). */
    private const BOT = '/bot|crawl|spider|slurp|preview|monitor|uptime|curl|wget|python|headless|lighthouse|facebookexternalhit/i';

    /**
     * POST /winkelwagen/: one cart action, then back to the cart (with ?vol=1 when a full cart refused it).
     */
    public function cart(Request $request): Response
    {
        $early = self::early($request, self::CART_BODY_BYTES);
        if ($early !== null) {
            return $early;
        }
        $fields = ShopFormInput::rawFields($request);
        $before = ShopCart::read($request);
        $after = self::apply($before, $fields);
        $rejected = self::rejected($before, $after, $fields);
        if (! $rejected && self::field($fields, 'action') === 'add') {
            self::track($request, 'cart_add');
        }
        $response = ProfilePageController::relative($rejected ? './?vol=1' : './', 303);
        $response->headers->set('Set-Cookie', ShopCart::header($request, $after), false);

        return $response;
    }

    /**
     * POST /winkelwagen/samen/: the article with its partners, one piece each; only what exists and can be delivered.
     */
    public function together(Request $request): Response
    {
        $early = self::early($request, self::TOGETHER_BODY_BYTES);
        if ($early !== null) {
            return $early;
        }
        $codes = [];
        foreach ((array) (ShopFormInput::rawFields($request, self::TOGETHER_FIELDS)['code'] ?? []) as $code) {
            $code = mb_strtoupper(JsValue::trim($code));
            if ($code !== '' && ! in_array($code, $codes, true)) {
                $codes[] = $code;
            }
        }
        $codes = array_slice($codes, 0, 4);
        if ($codes === []) {
            return ProfilePageController::relative('../', 303);
        }
        $visitor = app(ShopVisitor::class);
        $user = $visitor->user($request);
        $customer = $user === null ? null : $visitor->customer($user);
        $priced = app(ShopPricer::class)->price(array_map(static fn (string $code): array => ['code' => $code, 'qty' => 1], $codes), $customer['buyer'] ?? Buyer::guest());
        $orderable = [];
        foreach ($priced['lines'] as $line) {
            if (is_int($line['available']) && $line['available'] >= 1) {
                $orderable[] = ['code' => mb_strtoupper($line['code']), 'qty' => 1];
            }
        }
        $merged = ShopCart::add(ShopCart::read($request), $orderable);
        if ($orderable !== [] && $merged['skipped'] === []) {
            self::track($request, 'cart_add');
        }
        $response = ProfilePageController::relative($merged['skipped'] !== [] ? '../?vol=1' : '../', 303);
        if ($orderable !== []) {
            $response->headers->set('Set-Cookie', ShopCart::header($request, $merged['lines']), false);
        }

        return $response;
    }

    /**
     * POST /voorraadmelding/: a stock alert for an article that is not in stock; back to the product page with the outcome.
     */
    public function stockAlert(Request $request): Response
    {
        $refused = ShopGate::refused($request);
        if ($refused !== null) {
            return $refused;
        }
        if (self::crossSite($request)) {
            return ShopFormPages::crossSite();
        }
        if (strlen($request->getContent()) > self::CART_BODY_BYTES) {
            return response('Payload Too Large', 413, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
        }
        $limited = ShopGate::limited($request, 'voorraadmelding', self::ALERTS_PER_HOUR, 3600);
        if ($limited !== null) {
            return $limited;
        }
        $fields = ShopFormInput::rawFields($request);
        $code = mb_substr(self::field($fields, 'code'), 0, 80);
        $products = app(ShopModelSource::class)->catalogue()['products'] ?? [];
        $group = null;
        $product = null;
        foreach (is_array($products) ? $products : [] as $candidate) {
            if (! is_array($candidate)) {
                continue;
            }
            foreach (is_array($candidate['subItems'] ?? null) ? $candidate['subItems'] : [] as $entry) {
                if (is_array($entry) && ($entry['code'] ?? null) === $code) {
                    $group = $candidate;
                    break 2;
                }
            }
            $product ??= ($candidate['code'] ?? null) === $code ? $candidate : null;
        }
        $product = $group ?? $product;
        $modules = app(Modules::class);
        if ($product === null || ! $modules->isOn('webshop-voorraadmelding') || ! app(ShopVisitor::class)->orderingOn()) {
            return ProfilePageController::relative('../', 303);
        }
        $slug = is_scalar($product['slug'] ?? null) ? (string) $product['slug'] : '';
        $back = static fn (string $status): Response => ProfilePageController::relative('../product/'.$slug.'/?'.($group !== null ? 'v='.ProjectListFormController::uriComponent($code).'&' : '').'melding='.$status.'#voorraadmelding', 303);
        // The honeypot is filled in: a robot. Act as if it worked.
        if (self::field($fields, 'website') !== '') {
            return $back('ja');
        }
        if (app(ShopCaptcha::class)->refusal($request, 'stock_alert') !== null) {
            return $back('fout');
        }
        $email = JsValue::trim(self::field($fields, 'email'));
        $valid = ! Validator::make(['code' => $code, 'email' => $email], ['code' => ['required', 'string', 'max:64'], 'email' => ['required', 'email:rfc', 'max:200']])->fails();

        return $back($valid && app(StockAlerts::class)->subscribe($code, $email) === 'ok' ? 'ja' : 'fout');
    }

    /**
     * The shop on, the router-wide limit, the cross-site refusal, ordering on and the body limit, in the storefront's order.
     */
    private static function early(Request $request, int $maxBytes): ?Response
    {
        $refused = ShopGate::refused($request);
        if ($refused !== null) {
            return $refused;
        }
        if (strlen($request->getContent()) > $maxBytes) {
            return response('Payload Too Large', 413, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
        }
        if (self::crossSite($request)) {
            return ShopFormPages::crossSite();
        }
        if (! app(ShopVisitor::class)->orderingOn()) {
            return app(ShopFormPages::class)->notFound($request, '../');
        }

        return null;
    }

    /** Whether the browser says the form comes from another site (Sec-Fetch-Site, as the storefront checks it). */
    private static function crossSite(Request $request): bool
    {
        return in_array($request->headers->get('sec-fetch-site'), ['cross-site', 'same-site'], true);
    }

    /**
     * A form field as String(value || '') in the storefront: a field sent twice is its values joined with commas.
     *
     * @param  array<string, string|list<string>>  $fields
     */
    private static function field(array $fields, string $name): string
    {
        $value = $fields[$name] ?? '';

        return is_array($value) ? implode(',', $value) : $value;
    }

    /**
     * Math.floor(Number(fields.qty)) of the storefront: NaN (here null) for a missing field or text that is not a number.
     *
     * @param  array<string, string|list<string>>  $fields
     */
    private static function quantity(array $fields): ?float
    {
        if (! array_key_exists('qty', $fields)) {
            return null;
        }
        $text = JsValue::trim(self::field($fields, 'qty'));
        if ($text === '') {
            return 0.0;
        }

        return is_numeric($text) && preg_match('/^[+-]?(\d+\.?\d*|\.\d+)(e[+-]?\d+)?$/i', $text) === 1 ? floor((float) $text) : null;
    }

    /**
     * One cart action (applyCartAction in storefront-cart.js).
     *
     * @param  list<array{code: string, qty: int}>  $lines
     * @param  array<string, string|list<string>>  $fields
     * @return list<array{code: string, qty: int}>
     */
    private static function apply(array $lines, array $fields): array
    {
        $action = self::field($fields, 'action');
        $code = mb_substr(mb_strtoupper(JsValue::trim(self::field($fields, 'code'))), 0, self::CODE_MAX);
        $qty = self::quantity($fields);
        if ($action === 'clear') {
            return [];
        }
        if ($code === '') {
            return $lines;
        }
        $index = null;
        foreach ($lines as $position => $line) {
            if ($line['code'] === $code) {
                $index = $position;
            }
        }
        $next = $lines;
        if ($action === 'add') {
            $amount = $qty !== null && $qty >= 1 ? $qty : 1.0;
            if ($amount > ShopCart::MAX_QTY - ($index !== null ? $lines[$index]['qty'] : 0)) {
                return $lines;
            }
            if ($index !== null) {
                $next[$index] = ['code' => $code, 'qty' => $lines[$index]['qty'] + (int) $amount];
            } elseif (count($next) < ShopCart::MAX_LINES) {
                $next[] = ['code' => $code, 'qty' => (int) $amount];
            }

            return strlen(ShopCart::encode($next)) > ShopCart::MAX_COOKIE_CHARS ? $lines : $next;
        }
        if ($action === 'remove' || ($action === 'set' && ! ($qty !== null && $qty >= 1))) {
            return array_values(array_filter($next, static fn (array $line): bool => $line['code'] !== $code));
        }
        if ($action === 'set' && $index !== null) {
            $next[$index] = ['code' => $code, 'qty' => (int) min(ShopCart::MAX_QTY, $qty)];
        }

        return strlen(ShopCart::encode($next)) > ShopCart::MAX_COOKIE_CHARS ? $lines : $next;
    }

    /**
     * Whether an add or set was refused because the cart is full (cartActionRejected in storefront-cart.js).
     *
     * @param  list<array{code: string, qty: int}>  $before
     * @param  list<array{code: string, qty: int}>  $after
     * @param  array<string, string|list<string>>  $fields
     */
    private static function rejected(array $before, array $after, array $fields): bool
    {
        $action = self::field($fields, 'action');
        $code = mb_substr(mb_strtoupper(JsValue::trim(self::field($fields, 'code'))), 0, self::CODE_MAX);
        $qty = self::quantity($fields);
        if ($code === '') {
            return false;
        }
        $previous = null;
        $current = null;
        foreach ($before as $line) {
            $previous = $line['code'] === $code ? $line : $previous;
        }
        foreach ($after as $line) {
            $current = $line['code'] === $code ? $line : $current;
        }
        if ($action === 'add') {
            $amount = $qty !== null && $qty >= 1 ? $qty : 1.0;

            return $current === null || $amount > ShopCart::MAX_QTY - ($previous['qty'] ?? 0) || ($previous !== null && $current['qty'] === $previous['qty']);
        }
        if ($action === 'set' && $qty !== null && $qty >= 1) {
            return $current === null || $current['qty'] !== (int) min(ShopCart::MAX_QTY, $qty);
        }

        return false;
    }

    /**
     * Counts a funnel step as the storefront did: never for a robot or signed-in staff.
     */
    private static function track(Request $request, string $step): void
    {
        $agent = (string) $request->headers->get('user-agent', '');
        if ($agent === '' || preg_match(self::BOT, $agent) === 1) {
            return;
        }
        $profile = app(ShopProfile::class);
        $user = $profile->userOf($request);
        if ($user !== null && ! $profile->isCustomer($user)) {
            return;
        }
        app(ShopFunnel::class)->count($step);
    }
}
