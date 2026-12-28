<?php

namespace App\Domains\Webshop\Storefront;

use App\Domains\Webshop\Storefront\Forms\ShopFormPages;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every shop address no page of this app answers, as the old app answered it (Melding: TAK-0183): old app addresses
 * outside /app/ are redirected (legacyAppRedirect in server.js), /sw.js retires an old service worker, a page
 * address without trailing slash goes to the address with slash (the storefront's withSlash and its CMS, list,
 * product and search routes), and everything else gets the shop's 404 page (the storefront's last handler). So no
 * shop request needs the old storefront anymore.
 */
final class ShopFallback
{
    /** Module folders of the old app (a folder under frontend/ with an index.html) and its other root addresses. */
    private const OLD_APP_ROOTS = [
        'shared', 'dashboard', 'openbaar', 'login', 'wachtwoord', 'manifest.json',
        'artikelen', 'beheer', 'facturen', 'hoofdbeheer', 'klantdossier', 'klanten', 'meldingen', 'nieuws',
        'offertes', 'orderpick', 'plannen', 'planning', 'portaal', 'profiel', 'uitbesteden', 'webshop-bestellingen', 'werkorders',
    ];

    /** An old link to a plan or to drawing in the planner; without one of these /beregening/ is the overview of places (ADR 0178). */
    private const OLD_PLANNER_LINK = '#^/beregening/?\?(.*&)?(plan|tekenen)(=|&|$)#';

    /** Page addresses whose redirect to the slash address drops the query (the storefront's withSlash). */
    private const WITHOUT_QUERY = '#^/(account|wachtwoord-vergeten|wachtwoord-herstellen|e-mail-bevestigen|inloggen|registreren|planner|winkelwagen|winkelwagen/offerte|account/projectlijsten(/[^/]+)?|account/offertes(/[^/]+)?|groothandel|afrekenen|bestelling/[^/]+|bestelling/[^/]+/betalen|bestellingen)$#i';

    /** Page addresses whose redirect keeps the query (the CMS, list, product and search routes). */
    private const WITH_QUERY = '#^/(over-ons|kennisbank(/[^/]+){0,2}|advies(/[^/]+)?|beregening(/[^/]+)?|pagina/[^/]+|groep/[^/]+|categorie/[^/]+|product/[^/]+(/[^/]+)?|zoeken)$#i';

    /**
     * The answer for an address no page answers.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string|null  $uri  The original address (path and query) when the request was handed over by nginx;
     *                            null for the request's own address.
     */
    public static function answer(Request $request, ?string $uri = null): Response
    {
        $uri ??= $request->getRequestUri();
        $question = strpos($uri, '?');
        $path = $question === false ? $uri : substr($uri, 0, $question);
        $query = $question === false ? '' : substr($uri, $question);
        $redirect = self::oldAppRedirect($path, $query);
        if ($redirect !== null) {
            return $redirect;
        }
        if ($path === '/sw.js') {
            return self::cleanupWorker();
        }
        if (in_array($request->getMethod(), ['GET', 'HEAD'], true) && ! str_ends_with($path, '/')) {
            $slash = self::slashRedirect($path, $query);
            if ($slash !== null) {
                return $slash;
            }
        }

        return self::notFound($request, $uri, $path);
    }

    /**
     * The answer when the SSR server could not draw a page: a short 503 that is never cached or indexed (the same
     * text as ProfilePageController::draw), instead of the old storefront.
     */
    public static function unavailable(): Response
    {
        return response('Deze pagina is even niet beschikbaar. Probeer het over een paar minuten opnieuw.', 503, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex', 'Retry-After' => '60']);
    }

    /**
     * The shop's 404 page; its links lead back as many steps as the address is deep.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $uri  The original address.
     * @param  string  $path  Its path.
     */
    public static function notFound(Request $request, string $uri, string $path): Response
    {
        $segments = count(array_filter(explode('/', $path), static fn (string $segment): bool => $segment !== ''));
        $depth = str_ends_with($path, '/') ? $segments : max($segments - 1, 0);
        $visit = $uri === $request->getRequestUri() ? $request : $request->duplicate(null, null, null, null, null, [...$request->server->all(), 'REQUEST_URI' => $uri]);

        return app(ShopFormPages::class)->notFound($visit, str_repeat('../', $depth));
    }

    /**
     * Old addresses of the app before it moved below /app/, and of the shop below /winkel/ (legacyAppRedirect).
     *
     * @param  string  $path  The path as sent (percent-encoding kept).
     * @param  string  $query  The query with its question mark, or empty.
     */
    private static function oldAppRedirect(string $path, string $query): ?Response
    {
        $segments = array_values(array_filter(explode('/', $path), static fn (string $segment): bool => $segment !== ''));
        if ($segments === []) {
            return null;
        }
        $trailing = str_ends_with($path, '/');
        $up = str_repeat('../', $trailing ? count($segments) : max(count($segments) - 1, 0));
        $slash = $trailing ? '/' : '';
        if ($segments[0] === 'winkel') {
            $rest = implode('/', array_slice($segments, 1));
            $target = $up.$rest.($rest !== '' ? $slash : '').$query;

            return self::redirect($target !== '' ? $target : './'.$query, 301);
        }
        if ($segments[0] === 'admin') {
            return self::redirect($up.'app/beheer/'.implode('/', array_slice($segments, 1)).(count($segments) > 1 ? $slash : '').$query, 302);
        }
        if (in_array($segments[0], self::OLD_APP_ROOTS, true) || self::isOldPlannerLink($path.$query)) {
            return self::redirect($up.'app'.$path.$query, 302);
        }

        return null;
    }

    /**
     * Whether an address (path and query) is a link to the planner from before the app moved below /app/.
     */
    public static function isOldPlannerLink(string $uri): bool
    {
        return preg_match(self::OLD_PLANNER_LINK, $uri) === 1;
    }

    /**
     * A page address without trailing slash: to the address with slash, as the old storefront redirected it.
     *
     * @param  string  $path  The path, without trailing slash.
     * @param  string  $query  The query with its question mark, or empty.
     */
    private static function slashRedirect(string $path, string $query): ?Response
    {
        $base = basename($path);
        // A colon would make the last segment an address of its own ("http:..."); with "./" in front it stays a path.
        $base = str_contains($base, ':') ? './'.$base : $base;
        if (strcasecmp($path, '/contact') === 0) {
            // A constant target, keeping only the one known query parameter (contactHandler).
            parse_str(ltrim($query, '?'), $fields);

            return self::redirect(($fields['verstuurd'] ?? null) === '1' ? 'contact/?verstuurd=1' : 'contact/', 302);
        }
        if (preg_match(self::WITHOUT_QUERY, $path) === 1) {
            return self::redirect($base.'/', 302);
        }
        if (preg_match(self::WITH_QUERY, $path) === 1) {
            return self::redirect($base.'/'.$query, 302);
        }

        return null;
    }

    /**
     * A relative redirect, as Express sends it (no-store is not set: the old app did not either).
     */
    private static function redirect(string $location, int $status): Response
    {
        return response('', $status, ['Location' => $location]);
    }

    /**
     * A service worker that removes itself (sendCleanupWorker in server.js): an app worker installed when the app was
     * the root fetches /sw.js again, unregisters and clears the page cache; the app has its own worker below /app/.
     */
    private static function cleanupWorker(): Response
    {
        $script = <<<'JS'
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => {
  event.waitUntil((async () => {
    for (const name of await caches.keys()) { if (name.startsWith('aquatech-shell-') || name.startsWith('aquatech-hub-shell-')) await caches.delete(name); }
    await self.registration.unregister();
    for (const client of await self.clients.matchAll({ type: 'window' })) { client.navigate(client.url); }
  })());
});

JS;

        return response($script, 200, ['Content-Type' => 'application/javascript; charset=utf-8', 'Cache-Control' => 'no-cache']);
    }
}
