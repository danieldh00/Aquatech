<?php

namespace App\Domains\Webshop\Storefront\Routes;

use App\Domains\Settings\Modules;
use App\Domains\Webshop\Storefront\Forms\ShopFormInput;
use App\Domains\Webshop\Storefront\Forms\ShopFormPages;
use App\Domains\Webshop\Storefront\Models\ShopPageState;
use App\Domains\Webshop\Storefront\ShopPageRenderer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * What the old storefront router did before every route (storefront.js, the router.use steps at the top): the shop
 * headers, the 404 while the shop is off and the limit per visitor (Melding: TAK-0184). The non-page routes that moved
 * from the old storefront to Laravel go through here, so they answer exactly as before.
 */
final class ShopGate
{
    /** The general limit of the storefront per visitor per minute (createRateLimiter in storefront.js). */
    public const int VISITOR_MAX_PER_MINUTE = 240;

    /** The own limit of article pictures per visitor per minute: a category shows every product with its picture. */
    public const int PICTURE_MAX_PER_MINUTE = 1200;

    /**
     * The answer while the module "Webshop" is off (the storefront setting): 404 "Niet gevonden.", else null.
     *
     * @return Response|null The refusal, or null when the shop is on.
     */
    public static function shopOff(): ?Response
    {
        if (app(Modules::class)->isOn('webshop')) {
            return null;
        }

        return self::withHeaders(response('Niet gevonden.', 404, ['Content-Type' => 'text/plain; charset=utf-8']));
    }

    /**
     * Counts this request against the visitor's limit; past it the old limiter's 429 answer.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $scope  The limit's own name ('winkel' = the shared general limit, 'artikelfoto' = pictures).
     * @param  int  $max  How many requests in the window.
     * @param  int  $window  The window in seconds (a minute unless the old limiter had its own).
     * @param  string  $who  Whom the limit counts: the visitor's address unless the old limiter keyed it otherwise (an account id).
     * @return Response|null The 429 answer, or null within the limit.
     */
    public static function limited(Request $request, string $scope, int $max, int $window = 60, string $who = ''): ?Response
    {
        $key = 'shop-route:'.$scope.':'.($who !== '' ? $who : ShopFormInput::clientKey((string) $request->ip()));
        if (RateLimiter::tooManyAttempts($key, $max)) {
            return self::withHeaders(response()->json(['error' => 'rate_limited', 'message' => 'Te veel verzoeken, probeer het zo opnieuw.'], 429, [
                'Retry-After' => (string) max(1, RateLimiter::availableIn($key)),
            ]));
        }
        RateLimiter::hit($key, $window);

        return null;
    }

    /**
     * The shop off, then the general limit: what every moved route checks first.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $scope  The limit (see limited).
     * @param  int  $max  How many requests a minute.
     * @return Response|null The refusal, or null to go on.
     */
    public static function refused(Request $request, string $scope = 'winkel', int $max = self::VISITOR_MAX_PER_MINUTE): ?Response
    {
        return self::shopOff() ?? self::limited($request, $scope, $max);
    }

    /**
     * Puts the headers every answer of the old server and its storefront router carried on the response: nosniff,
     * Referrer-Policy, the shop CSP, frame and origin policies and HSTS over https (server.js and the first router.use
     * in storefront.js). An answer that sets its own CSP keeps it.
     *
     * @param  Response  $response  The answer.
     * @return Response The same answer.
     */
    public static function withHeaders(Response $response): Response
    {
        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        if (! $headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', ShopPageState::csp('', ''));
        }
        $headers->set('Referrer-Policy', 'same-origin');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $headers->set('Cross-Origin-Resource-Policy', 'same-origin');
        $headers->set('Permissions-Policy', 'geolocation=(), microphone=(), camera=(self), payment=(), usb=()');
        if (request()->headers->get('x-forwarded-proto') === 'https') {
            $headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return self::withEtag(request(), $response);
    }

    /**
     * What Express's res.send did on top: a weak ETag over the body (the etag package: length in hex and the start of
     * the SHA-256 in base64) and 304 Not Modified when the browser already has it (req.fresh). An empty body counts as
     * res.end(), which sends no ETag; a file answer is left alone.
     *
     * @param  Request  $request  The visitor's request.
     * @param  Response  $response  The answer.
     * @return Response The same answer, or 304 without a body.
     */
    public static function withEtag(Request $request, Response $response): Response
    {
        $body = $response->getContent();
        if (! is_string($body) || $body === '' || $response->isRedirection()) {
            return $response;
        }
        if (! $response->headers->has('ETag')) {
            $response->headers->set('ETag', self::etagOf($body));
        }
        if (! in_array($request->getMethod(), ['GET', 'HEAD'], true) || ! $response->isSuccessful() || ! self::fresh($request, (string) $response->headers->get('ETag'))) {
            return $response;
        }
        $response->setStatusCode(304);
        $response->setContent('');
        $response->headers->remove('Content-Type');
        $response->headers->remove('Content-Length');
        $response->headers->remove('Transfer-Encoding');

        return $response;
    }

    /**
     * A weak ETag in the shape Express gives a body (etag package, weak: true): length in hex, then 27 base64
     * characters of a digest. SHA-256 instead of Express's SHA-1, so the tag differs from the old app once and
     * browsers fetch each answer one extra time after the switch; 304 behaviour is the same.
     */
    public static function etagOf(string $body): string
    {
        return 'W/"'.dechex(strlen($body)).'-'.substr(base64_encode(hash('sha256', $body, true)), 0, 27).'"';
    }

    /**
     * Whether the browser's copy is still good (the fresh package): only on If-None-Match, never with no-cache in the
     * request; with an If-Modified-Since it is stale, the answers carry no Last-Modified.
     */
    private static function fresh(Request $request, string $etag): bool
    {
        $match = $request->headers->get('If-None-Match');
        if ($match === null || $match === '') {
            return false;
        }
        if (preg_match('/(?:^|,)\s*?no-cache\s*?(?:,|$)/', (string) $request->headers->get('Cache-Control')) === 1) {
            return false;
        }
        // A date to compare with needs a Last-Modified, which these answers never have: then the copy counts as stale.
        if ($request->headers->has('If-Modified-Since')) {
            return false;
        }
        if (trim($match) === '*') {
            return true;
        }
        $plain = static fn (string $tag): string => str_starts_with($tag, 'W/') ? substr($tag, 2) : $tag;
        foreach (array_map('trim', explode(',', $match)) as $tag) {
            if ($tag !== '' && $plain($tag) === $plain($etag)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The old storefront's empty 404 (`res.status(404).end()`), with the shop headers.
     *
     * @return Response The answer.
     */
    public static function notFound(): Response
    {
        return self::withHeaders(response('', 404));
    }

    /**
     * The storefront's answer to a method it does not take on an address (405, Allow: GET, HEAD), before every other check.
     *
     * @return Response The answer.
     */
    public static function notAllowed(): Response
    {
        return self::withHeaders(response('', 405, ['Allow' => 'GET, HEAD']));
    }

    /**
     * An address the storefront had no route for with this method: its not-found page for GET and HEAD (with the
     * relative way back to the home page), 405 for every other method.
     *
     * @param  Request  $request  The visitor's request.
     * @return Response The answer.
     */
    public static function unknown(Request $request): Response
    {
        if (! in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return self::notAllowed();
        }
        $path = (string) parse_url($request->getRequestUri(), PHP_URL_PATH);
        $segments = count(array_filter(explode('/', $path), static fn (string $part): bool => $part !== ''));
        $depth = str_ends_with($path, '/') ? $segments : max($segments - 1, 0);

        return self::shopOff() ?? self::withHeaders(app(ShopFormPages::class)->notFound($request, str_repeat('../', $depth)));
    }

    /**
     * A query parameter as Express read it (the qs parser): null when missing, a text once, a list when it is repeated
     * or written as a list (q[]=).
     *
     * @return string|list<string>|null
     */
    public static function query(Request $request, string $name): string|array|null
    {
        $values = [];
        $list = false;
        foreach (explode('&', (string) ShopPageRenderer::rawQuery($request)) as $pair) {
            [$key, $value] = [...explode('=', $pair, 2), ''];
            $key = urldecode($key);
            if ($key === $name || str_starts_with($key, $name.'[')) {
                $values[] = urldecode($value);
                $list = $list || $key !== $name;
            }
        }

        return match (true) {
            $values === [] => null,
            count($values) === 1 && ! $list => $values[0],
            default => $values,
        };
    }

    /** typeof req.query.<name> === 'string' ? it : '': a text given once, else empty. */
    public static function queryText(Request $request, string $name): string
    {
        $value = self::query($request, $name);

        return is_string($value) ? $value : '';
    }

    /** String(req.query.<name> || ''): a list joined with commas, as JavaScript writes it. */
    public static function queryString(Request $request, string $name): string
    {
        $value = self::query($request, $name);

        return is_array($value) ? implode(',', $value) : (string) $value;
    }
}
