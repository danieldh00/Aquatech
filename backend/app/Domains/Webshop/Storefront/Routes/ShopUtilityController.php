<?php

namespace App\Domains\Webshop\Storefront\Routes;

use App\Domains\Audit\AuditLog;
use App\Domains\Settings\Modules;
use App\Domains\Webshop\Accounts\ShopProfile;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Domains\Webshop\Orders\ShopAddress;
use App\Domains\Webshop\SeoSettings;
use App\Domains\Webshop\Storefront\Forms\ShopFormPages;
use App\Domains\Webshop\Storefront\Forms\ShopVisitor;
use App\Domains\Webshop\Storefront\Models\ShopPageState;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Small routes of the shop that the old storefront answered (Melding: TAK-0184): the switch between prices incl. and
 * excl. VAT (/btw/<keuze>/), signing out (POST /uitloggen/) and robots.txt. Same answers as storefront.js in API mode.
 */
final class ShopUtilityController
{
    /** How long (s) the browser keeps the VAT choice (VAT_MAX_AGE in vat-display.js). */
    private const int VAT_MAX_AGE = 365 * 24 * 60 * 60;

    /** How long (s) robots.txt, the sitemap and the feeds may be kept. */
    public const string SEO_CACHE = 'public, max-age=3600';

    /** Crawlers named in robots.txt once the shop is open (ALLOWED_CRAWLERS in seo.js). */
    private const array ALLOWED_CRAWLERS = [
        'Googlebot', 'Bingbot', 'GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'PerplexityBot', 'Perplexity-User',
        'ClaudeBot', 'Claude-SearchBot', 'Claude-User', 'Google-Extended', 'Applebot-Extended',
    ];

    /** Paths under the shop that never belong in search results (PRIVATE_PATHS in seo.js). */
    private const array PRIVATE_PATHS = ['app/', 'api/', 'winkelwagen/', 'afrekenen/', 'account/', 'inloggen/', 'registreren/', 'planner/', 'bestelling/', 'bestellingen/', 'groothandel/', 'zoeken/', 'adres/', 'mollie/', 'zakelijk-aanvraag/'];

    /**
     * Remembers the visitor's choice between prices incl. and excl. VAT and sends them back to the page they came from.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $keuze  incl or excl; anything else changes nothing.
     * @return Response A 303 back.
     */
    public function vatChoice(Request $request, string $keuze): Response
    {
        $refused = ShopGate::refused($request);
        if ($refused !== null) {
            return $refused;
        }
        $response = response('', 303, ['Location' => self::returnPathOf($request->headers->get('referer')), 'Cache-Control' => 'no-store']);
        if (in_array($keuze, ['incl', 'excl'], true)) {
            $attributes = [ShopPageState::VAT_COOKIE.'='.$keuze, 'Path=/', 'Max-Age='.self::VAT_MAX_AGE, 'SameSite=Lax'];
            if ($request->headers->get('x-forwarded-proto') === 'https') {
                $attributes[] = 'Secure';
            }
            $response->headers->set('Set-Cookie', implode('; ', $attributes), false);
        }

        return ShopGate::withHeaders($response);
    }

    /**
     * Signs the visitor out of the shop: ends the shop session, clears its cookie and goes to the home page.
     *
     * @param  Request  $request  The visitor's request.
     * @return Response A 303 to the home page, or 403 from another site.
     */
    public function logout(Request $request, ShopSessions $sessions, AuditLog $audit): Response
    {
        $refused = ShopGate::refused($request);
        if ($refused !== null) {
            return $refused;
        }
        // Only Sec-Fetch-Site, as the storefront: a sign-out from an older browser without that header still works.
        if (in_array($request->headers->get('sec-fetch-site'), ['cross-site', 'same-site'], true)) {
            return ShopGate::withHeaders(ShopFormPages::crossSite());
        }
        $secure = ShopVisitor::secure($request);
        $token = ShopProfile::tokenOf($request);
        if ($token !== null) {
            $request->headers->set(ShopSessions::HEADER, $token);
            $user = $sessions->userOf($request);
            if ($user !== null) {
                $sessions->end($request);
            }
            $request->headers->remove(ShopSessions::HEADER);
            // The API recorded a sign-out only for a session that was still valid (RequireShopSession).
            if ($user instanceof User) {
                $audit->record('webshop.logged_out', $user->id, []);
            }
        }
        $cookie = implode('; ', array_filter([
            ($secure ? '__Host-'.ShopProfile::COOKIE : ShopProfile::COOKIE).'=',
            'Path=/', 'Max-Age=0', 'HttpOnly', 'SameSite=Lax', $secure ? 'Secure' : null,
        ]));
        $response = response('', 303, ['Location' => '../', 'Cache-Control' => 'no-store']);
        $response->headers->set('Set-Cookie', $cookie, false);

        return ShopGate::withHeaders($response);
    }

    /**
     * robots.txt: open for the named crawlers once the shop is released (Beheer > Webshop > Zoekmachines) and its web
     * address is set, otherwise every crawler is kept out.
     *
     * @param  Request  $request  The visitor's request.
     * @return Response The file.
     */
    public function robots(Request $request): Response
    {
        // The shop off: nothing to find (server.js answers this before the storefront, without a limit or cache).
        if (! app(Modules::class)->isOn('webshop')) {
            return ShopGate::withHeaders(response("User-agent: *\nDisallow: /\n", 200, ['Content-Type' => 'text/plain; charset=utf-8']));
        }
        $refused = ShopGate::refused($request);
        if ($refused !== null) {
            return $refused;
        }
        $baseUrl = self::indexingBase();
        if ($baseUrl === '') {
            return self::seoFile('text/plain; charset=utf-8', "User-agent: *\nDisallow: /\n");
        }
        $prefix = (string) parse_url($baseUrl, PHP_URL_PATH);
        $rules = implode("\n", ['Allow: /', ...array_map(static fn (string $path): string => 'Disallow: '.$prefix.$path, self::PRIVATE_PATHS)]);
        $named = implode("\n", array_map(static fn (string $crawler): string => 'User-agent: '.$crawler, self::ALLOWED_CRAWLERS));

        return self::seoFile('text/plain; charset=utf-8', $named."\n".$rules."\n\nUser-agent: *\n".$rules."\n\nSitemap: ".$baseUrl."sitemap.xml\n");
    }

    /**
     * The shop's web address when search engines may index it (indexingOpen in storefront.js), else ''.
     *
     * @return string The address with a slash at the end, or ''.
     */
    public static function indexingBase(): string
    {
        $baseUrl = self::cleanPublicUrl(app(ShopAddress::class)->base() ?? '');

        return $baseUrl !== '' && app(SeoSettings::class)->indexing() ? $baseUrl : '';
    }

    /**
     * The web address as the storefront cleaned it (cleanPublicUrl in mollie.js): https (http only for localhost),
     * without user name or password, with a slash at the end; '' when unusable.
     *
     * @param  string  $raw  The setting.
     * @return string The address, or ''.
     */
    public static function cleanPublicUrl(string $raw): string
    {
        $parts = parse_url(mb_substr(trim($raw), 0, 200));
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return '';
        }
        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        $local = in_array($host, ['localhost', '127.0.0.1'], true);
        if (($scheme !== 'https' && ! ($scheme === 'http' && $local)) || isset($parts['user']) || isset($parts['pass'])) {
            return '';
        }
        $defaultPort = $scheme === 'https' ? 443 : 80;
        $port = isset($parts['port']) && $parts['port'] !== $defaultPort ? ':'.$parts['port'] : '';
        $path = $parts['path'] ?? '/';
        $path = $path === '' ? '/' : $path;

        return $scheme.'://'.$host.$port.(str_ends_with($path, '/') ? $path : $path.'/');
    }

    /**
     * A file for search engines or AI search with an hour's cache (sendSeoFile in storefront.js).
     *
     * @param  string  $type  The Content-Type.
     * @param  string  $body  The content.
     * @return Response The answer.
     */
    public static function seoFile(string $type, string $body): Response
    {
        return ShopGate::withHeaders(response($body, 200, ['Content-Type' => $type, 'Cache-Control' => self::SEO_CACHE, 'Vary' => 'Host, X-Forwarded-Proto']));
    }

    /**
     * The page to return to after the VAT switch (returnPathOf in vat-display.js): the path and query of the Referer,
     * never another site or the switch itself; '/' otherwise.
     *
     * @param  string|null  $referer  The Referer header.
     * @return string The path.
     */
    public static function returnPathOf(?string $referer): string
    {
        $parts = parse_url((string) $referer);
        if (! is_array($parts) || ! isset($parts['scheme'])) {
            return '/';
        }
        $special = in_array(strtolower($parts['scheme']), ['http', 'https', 'ftp', 'ws', 'wss'], true);
        $path = $parts['path'] ?? ($special ? '/' : '');
        $path .= isset($parts['query']) && $parts['query'] !== '' ? '?'.$parts['query'] : '';

        return str_starts_with($path, '/') && ! str_starts_with($path, '//') && ! str_starts_with($path, '/btw/') ? $path : '/';
    }
}
