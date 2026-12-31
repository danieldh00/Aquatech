<?php

namespace App\Domains\Webshop\Storefront\Models;

use App\Domains\Klanten\Customer;
use App\Domains\Klanten\ShopCustomers;
use App\Domains\Settings\Legacy\ParkedSettings;
use App\Domains\Settings\Modules;
use App\Domains\Webshop\Accounts\ShopProfile;
use App\Domains\Webshop\MeasurementSettings;
use App\Domains\Webshop\Orders\ShopAddress;
use App\Domains\Webshop\Returns\ReturnOptions;
use App\Domains\Webshop\SeoSettings;
use App\Domains\Webshop\ShippingSettings;
use App\Domains\Webshop\Storefront\Forms\ShopCaptcha;
use App\Domains\Webshop\Storefront\Forms\ShopCart;
use App\Domains\Webshop\Storefront\Forms\ShopVisitor;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The shop flags of one visitor and the page headers (Melding: TAK-0183): a port of pageStateOf in
 * hub/backend/src/webshop/storefront.js with the headers its router and the old server set on every shop page.
 *
 * Everything is decided here from the visitor's own httpOnly cookies and the settings of this app: the signed-in shop
 * account and its customer group (business prices, wholesale), staff (button to the beheer), the cart count, the VAT
 * choice, and whether search engines may index the shop. The settings are the ones of Beheer in this app (the old
 * storefront read its own copy of them).
 *
 * @phpstan-type Flags array{indexing: bool, baseUrl: string, analytics: string, clarity: string, ads?: string, tagManager?: string, captcha: string, footerMethods: list<string>|null, ordering: bool, cartCount: int, business: bool, exclVat: bool, staff: bool, canStock: bool, wholesale: bool, businessForm: bool, businessSent: string, coolingOffDays?: int, leadHelp?: string}
 */
final class ShopPageState
{
    /** The cookie with the visitor's VAT choice (vat-display.js). */
    public const string VAT_COOKIE = 'aquatech_shop_btw';

    /** Payment methods in the footer, in this order; without a setting all but Bitcoin. */
    private const array FOOTER_METHODS = ['ideal', 'creditcard', 'bancontact', 'paypal', 'applepay', 'banktransfer', 'bitcoin'];

    /** The shop's Content-Security-Policy: only own scripts; pictures may come from https addresses. */
    private const string CSP = "default-src 'none'; script-src 'self'; connect-src 'self'; style-src 'self'; img-src 'self' https:; font-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'";

    /** The pages a personal link from a mail opens: new password, confirm address, confirm new address (also below /test/). */
    private const string SECRET_LINK_PAGES = '#^/+(test/+)?(wachtwoord-herstellen|e-mail-bevestigen|account/+profiel/+e-mail|account/+seizoensherinneringen)/*$#i';

    public function __construct(
        private readonly ShopProfile $profile,
        private readonly ShopCustomers $customers,
        private readonly AppStaffSession $appStaff,
        private readonly ShopVisitor $visitor,
    ) {}

    /**
     * The shop flags of this visitor.
     *
     * @param  Request  $request  The visitor's request.
     * @return Flags The flags (the old storefront's `flags`).
     */
    public function flags(Request $request): array
    {
        // Settings are read fresh per request: the router keeps controllers between requests in a long-running worker.
        $ordering = $this->visitor->orderingOn();
        $baseUrl = app(ShopAddress::class)->base() ?? '';
        $user = $this->profile->userOf($request);
        $customer = $user !== null ? $this->customers->ofUser($user->id) : null;
        $business = $customer !== null && $customer['group'] === Customer::BUSINESS;
        // Someone signed in to the shop is judged by that account alone; otherwise an app session may make them staff (TAK-0170).
        $staff = match (true) {
            $user === null => $this->appStaff->staffUser($request),
            $this->customers->isCustomerAccount($user) => null,
            default => $user,
        };
        $measurement = app(MeasurementSettings::class)->forShop();
        $choice = ShopVisitor::cookie($request, self::VAT_COOKIE);
        $answer = $request->query('aanvraag');
        // A concept preview is never indexed or measured (pageStateOf in storefront.js).
        $preview = app(ShopPreview::class)->active($request);
        $unmeasured = $preview || self::hasSecretLink($request);

        return [
            'indexing' => ! $preview && app(SeoSettings::class)->indexing() && $baseUrl !== '',
            'baseUrl' => $baseUrl,
            'analytics' => $unmeasured ? '' : ($measurement['analytics_id'] ?? ''),
            'clarity' => $unmeasured ? '' : ($measurement['clarity_id'] ?? ''),
            'ads' => $unmeasured || $measurement['ads_id'] === null ? '' : $measurement['ads_id'].'/'.$measurement['ads_label'],
            'tagManager' => $unmeasured ? '' : ($measurement['tag_manager_id'] ?? ''),
            'captcha' => app(ShopCaptcha::class)->siteKey(),
            'footerMethods' => self::footerMethods(app(ParkedSettings::class)->value('shopPayment')),
            'ordering' => $ordering,
            'cartCount' => $ordering ? array_sum(array_column(ShopCart::read($request), 'qty')) : 0,
            'business' => $business,
            'exclVat' => $choice === 'incl' || $choice === 'excl' ? $choice === 'excl' : $business,
            'staff' => $staff !== null,
            // The button "Bewerken in beheer" on the product page: only for staff who may open the article (Melding: TAK-0546).
            'canStock' => $staff !== null && $staff->hasRight('artikelen.inzien'),
            'wholesale' => $ordering && $business && $customer['wholesale'],
            // The request form for a business account mails from the old app; in API mode it was never there.
            'businessForm' => false,
            'businessSent' => is_string($answer) && in_array($answer, ['ja', 'fout'], true) ? $answer : '',
            // The cooling-off days of Beheer > Webshop > Retouren (Melding: TAK-0370).
            'coolingOffDays' => app(ReturnOptions::class)->coolingOffDays(),
            // The explanation behind the "?" at every lead time, from Beheer > Webshop > Verzenden (Melding: TAK-0633).
            'leadHelp' => app(ShippingSettings::class)->config()['lead_help'],
        ];
    }

    /**
     * Whether the address of this page is (or was) a personal link from a mail. The measuring services read the full
     * address of the page, so these pages load none of them.
     */
    private static function hasSecretLink(Request $request): bool
    {
        return preg_match(self::SECRET_LINK_PAGES, $request->getPathInfo()) === 1 || $request->query->has('k');
    }

    /** Whether the planner link is in the shop menu (module "Planner in de webshop"). */
    public function plannerOn(): bool
    {
        return app(Modules::class)->isOn('webshop-planner');
    }

    /**
     * Puts the headers of a shop page on the response, as the old server, the storefront router and pageStateOf did.
     *
     * @param  Response  $response  The drawn page.
     * @param  Request  $request  The visitor's request.
     * @param  Flags  $flags  The flags of this visitor.
     * @param  string|null  $cacheControl  The page's own Cache-Control (e.g. no-store), null for the default.
     */
    public static function headers(Response $response, Request $request, array $flags, ?string $cacheControl): void
    {
        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'same-origin');
        $headers->set('Content-Security-Policy', self::csp($flags['analytics'], $flags['clarity'], self::advertises($flags)));
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $headers->set('Cross-Origin-Resource-Policy', 'same-origin');
        $headers->set('Permissions-Policy', 'geolocation=(), microphone=(), camera=(self), payment=(), usb=()');
        if ($request->headers->get('x-forwarded-proto') === 'https') {
            $headers->set('Strict-Transport-Security', 'max-age=31536000');
        }
        if (! $flags['indexing']) {
            $headers->set('X-Robots-Tag', 'noindex');
        }
        $cache = $cacheControl ?? ($flags['ordering'] ? 'private, no-cache' : 'no-cache');
        // A business customer's or staff member's page is personal and never shared.
        if ($flags['business'] || $flags['staff']) {
            $cache = 'private, no-store';
        }
        // A concept preview is never stored (Melding: TAK-0203).
        if (app(ShopPreview::class)->active($request)) {
            $cache = 'no-store';
        }
        $headers->set('Cache-Control', $cache);
    }

    /**
     * Whether the shop has a service for advertising: Google Ads itself or Tag Manager.
     *
     * @param  Flags  $flags  The flags of this visitor.
     */
    public static function advertises(array $flags): bool
    {
        return ($flags['ads'] ?? '') !== '' || ($flags['tagManager'] ?? '') !== '';
    }

    /**
     * Whether the page carries events for Google (view, cart, purchase).
     *
     * @param  Flags  $flags  The flags of this visitor.
     */
    public static function sendsEvents(array $flags): bool
    {
        return $flags['analytics'] !== '' || self::advertises($flags);
    }

    /**
     * The shop's Content-Security-Policy with the measuring services once they are on (cspWith in shop-analytics.js); the
     * captcha widens it afterwards (ShopCaptcha::allowScript). For advertising the hosts are those Google lists for Google
     * Ads. A container can hold Google Analytics too, but no inline script or custom JavaScript: the policy refuses those.
     */
    public static function csp(string $analyticsId, string $clarityId, bool $advertising = false): string
    {
        if ($analyticsId === '' && $clarityId === '' && ! $advertising) {
            return self::CSP;
        }
        $additions = ['script-src' => [], 'connect-src' => []];
        if ($analyticsId !== '' || $advertising) {
            $additions['script-src'][] = 'https://www.googletagmanager.com';
            array_push($additions['connect-src'], 'https://www.googletagmanager.com', 'https://*.google-analytics.com', 'https://*.analytics.google.com');
        }
        if ($advertising) {
            array_push($additions['script-src'], 'https://www.googleadservices.com', 'https://googleads.g.doubleclick.net', 'https://www.google.com');
            array_push($additions['connect-src'], 'https://www.googleadservices.com', 'https://googleads.g.doubleclick.net', 'https://ad.doubleclick.net',
                'https://pagead2.googlesyndication.com', 'https://www.google.com', 'https://www.google.nl');
        }
        if ($clarityId !== '') {
            array_push($additions['script-src'], 'https://www.clarity.ms', 'https://scripts.clarity.ms');
            array_push($additions['connect-src'], 'https://*.clarity.ms', 'https://c.bing.com');
        }
        $directives = array_map(static function (string $directive) use ($additions): string {
            $name = explode(' ', $directive)[0];

            return ($additions[$name] ?? []) !== [] ? $directive.' '.implode(' ', $additions[$name]) : $directive;
        }, explode('; ', self::CSP));
        if ($clarityId !== '') {
            $directives[] = 'worker-src blob:';
        }
        if ($advertising) {
            $directives[] = 'frame-src https://www.googletagmanager.com';
        }

        return implode('; ', $directives);
    }

    /**
     * The payment methods in the footer from the old setting shopPayment (sanitizePayment in mollie.js): the chosen ones
     * in the fixed order, without a choice all but Bitcoin.
     *
     * @return list<string>
     */
    public static function footerMethods(mixed $payment): array
    {
        $chosen = is_array($payment) && is_array($payment['footerMethods'] ?? null) && array_is_list($payment['footerMethods']) ? $payment['footerMethods'] : null;
        if ($chosen === null) {
            return array_values(array_diff(self::FOOTER_METHODS, ['bitcoin']));
        }

        return array_values(array_filter(self::FOOTER_METHODS, static fn (string $key): bool => in_array($key, $chosen, true)));
    }
}
