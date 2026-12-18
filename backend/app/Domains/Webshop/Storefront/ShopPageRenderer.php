<?php

namespace App\Domains\Webshop\Storefront;

use App\Domains\Webshop\Storefront\Forms\ShopCaptcha;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response as ClientResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Inertia\Ssr\Gateway;
use Symfony\Component\HttpFoundation\Response;

/**
 * Draws a shop page with Vue and Inertia SSR (ADR 0154, Melding: TAK-0151, TAK-0154, TAK-0155): the product page, the search page and the
 * main category and category pages. Used by the test addresses under /test/ and by the real addresses while their
 * switch is on.
 *
 * The old Node storefront decides everything for this request (prices, stock, chosen subartikel and packaging, head
 * data) and returns it as a view model at its internal address /__shop-vm/; the Inertia SSR server renders the Vue
 * page from it. No page data goes to the browser (no hydration), so the HTML equals the old page. Every outcome that
 * is not a view model (404, redirect) is passed through unchanged; when drawing fails the caller decides (null).
 */
final class ShopPageRenderer
{
    /** Response headers of the storefront that are not copied: they describe the JSON answer or the connection, not the page. */
    private const SKIPPED_HEADERS = ['content-type', 'content-length', 'content-encoding', 'transfer-encoding', 'connection', 'keep-alive', 'date', 'server', 'etag', 'x-shop-view-model'];

    /** Request headers handed to the storefront, so it sees the same visitor (session, cart, VAT choice, address). */
    private const FORWARDED_HEADERS = ['cookie', 'user-agent', 'accept-language'];

    /**
     * Extra request headers handed on with a form (POST): the storefront refuses a form from another site on
     * Sec-Fetch-Site, and reads the body by its Content-Type.
     */
    private const FORWARDED_FORM_HEADERS = ['sec-fetch-site', 'origin', 'referer'];

    public function __construct(private readonly Gateway $ssr) {}

    /**
     * Renders a shop page.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $path  The page path below the shop root, with trailing slash (e.g. product/druppelslang/).
     * @param  string  $component  The Vue page, e.g. Shop/ProductPage.
     * @param  string  $rootPrefix  Extra steps up for relative links: '../' on the test address, '' on the real one.
     * @param  bool  $test  True on a test address: the storefront then skips side effects of a real visit (search misses).
     * @param  (callable(array<mixed>): array<mixed>)|null  $transform  Changes the view model before drawing (a page of the new stack that
     *                                                                  borrows the layout of a storefront page, e.g. Mijn profiel). The
     *                                                                  query of such a page is its own: it never goes to the storefront.
     * @param  bool  $model  False: ask the storefront for its old HTML answer instead of the view model (a form posted while the
     *                       page's switch is off). Only a form (POST) uses it.
     * @param  ShopCaptcha|null  $captcha  For a page whose form Laravel handles itself with a captcha (Melding: TAK-0181): the
     *                                     site key and Content-Security-Policy follow this captcha instead of the storefront's.
     * @param  string|null  $storefrontQuery  With a transform: the query string the storefront gets after all (the checkout page
     *                                        of the new stack chooses it, e.g. gast=1); without a transform the visitor's own.
     * @return Response|null The page or the storefront's own answer; null when the page could not be drawn.
     */
    public function render(Request $request, string $path, string $component, string $rootPrefix, bool $test = false, ?callable $transform = null, bool $model = true, ?ShopCaptcha $captcha = null, ?string $storefrontQuery = null): ?Response
    {
        $query = $transform === null ? self::rawQuery($request) : $storefrontQuery;
        $started = hrtime(true);
        try {
            $answer = $this->viewModel($request, $path, $query, $test, $model);
        } catch (ConnectionException $error) {
            // Never the query: a guest's order link carries its access token (?k=), and the message holds the full URL.
            Log::warning('Shop view model not reachable', ['path' => $path, 'error' => (string) preg_replace('/\?\S*/', '?…', $error->getMessage())]);

            return null;
        }
        if ($answer->header('X-Shop-View-Model') !== '1' || ! is_array($answer->json())) {
            return $this->passThrough($answer);
        }
        $modelDone = hrtime(true);
        $model = $answer->json();
        if ($transform !== null) {
            $model = $transform($model);
        }
        if ($captcha !== null) {
            $model = $captcha->withKey($model);
        }
        $response = $this->draw($request, $model, $component, $rootPrefix, $answer->status(), ($modelDone - $started) / 1e6);
        if ($response === null) {
            return null;
        }
        $this->withStorefrontHeaders($response, $answer);
        $captcha?->allowScript($response);

        return $response;
    }

    /**
     * Draws a view model with Inertia SSR into a whole page (Melding: TAK-0183: also for a model this app builds itself).
     *
     * @param  Request  $request  The visitor's request.
     * @param  array<mixed>  $model  The view model (frontend/shop/model.ts).
     * @param  string  $component  The Vue page, e.g. Shop/ContactPage.
     * @param  string  $rootPrefix  Extra steps up for relative links: '../' on the test address, '' on the real one.
     * @param  int  $status  The HTTP status of the page: a form shown again after an error keeps its 4xx (Melding: TAK-0179).
     * @param  float  $modelMs  What building or fetching the model cost (milliseconds), for Server-Timing.
     * @return Response|null The page; null when the SSR server could not draw it.
     */
    public function draw(Request $request, array $model, string $component, string $rootPrefix, int $status, float $modelMs): ?Response
    {
        $started = hrtime(true);
        $page = ['component' => $component, 'props' => ['model' => $model, 'rootPrefix' => $rootPrefix], 'url' => $request->getRequestUri(), 'version' => ''];
        $rendered = $this->ssr->dispatch($page);
        if ($rendered === null) {
            return null;
        }
        $html = "<!doctype html>\n<html lang=\"nl\">\n<head>{$rendered->head}</head>\n{$rendered->body}\n</html>\n";
        $response = response($html, $status, ['Content-Type' => 'text/html; charset=utf-8']);
        // Server-Timing (milliseconds): what the view model and the SSR render cost, so the new path can be compared
        // with the old one on the live server (curl -w '%{time_starttransfer}' or the browser's network panel).
        $response->headers->set('Server-Timing', sprintf('model;dur=%.1f, ssr;dur=%.1f', $modelMs, (hrtime(true) - $started) / 1e6));
        // Like the old page (Express): a weak ETag, so a revisit of an unchanged page is a 304 without a body. Not for the
        // answer to a form: that is never a revisit.
        if ($request->isMethodCacheable() && $status === 200) {
            $response->setEtag(hash('xxh128', $html), true);
            $response->isNotModified($request);
        }

        return $response;
    }

    /**
     * The query string exactly as the visitor sent it. Request::getQueryString() sorts and re-encodes it, which the
     * old storefront never does, so an address with the same parameters in another order must stay as it was.
     *
     * @param  Request  $request  The visitor's request.
     * @return string|null The raw query string, null when there is none.
     */
    public static function rawQuery(Request $request): ?string
    {
        $query = $request->server->getString('QUERY_STRING');

        return $query === '' ? null : $query;
    }

    /**
     * Fetches the view model of the page from the storefront, for the same visitor.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $path  The page path below the shop root.
     * @param  string|null  $query  The query string of the request.
     * @param  bool  $test  Whether the request is for a test address (header X-Shop-Test).
     * @param  bool  $model  False: the old HTML answer instead of the view model (header X-Shop-View-Model: html).
     * @return ClientResponse The storefront's answer.
     *
     * @throws ConnectionException When the storefront cannot be reached.
     */
    private function viewModel(Request $request, string $path, ?string $query, bool $test, bool $model = true): ClientResponse
    {
        $headers = ['X-Shop-View-Model' => $model ? '1' : 'html', 'Accept' => 'application/json', 'Host' => $request->getHttpHost(), 'X-Forwarded-Proto' => $request->getScheme(), 'X-Forwarded-Host' => $request->getHttpHost(), 'Cf-Connecting-Ip' => (string) $request->ip()];
        if ($test) {
            $headers['X-Shop-Test'] = '1';
        }
        foreach (self::FORWARDED_HEADERS as $name) {
            $value = $request->headers->get($name);
            if ($value !== null) {
                $headers[$name] = $value;
            }
        }
        $base = rtrim(config()->string('services.storefront.url'), '/');
        $url = $base.'/__shop-vm/'.$path.($query !== null ? '?'.$query : '');
        if ($request->isMethod('POST')) {
            // A form (Melding: TAK-0179): the body goes on byte for byte, with the headers the storefront checks.
            foreach (self::FORWARDED_FORM_HEADERS as $name) {
                $value = $request->headers->get($name);
                if ($value !== null) {
                    $headers[$name] = $value;
                }
            }

            // Placing an order waits for the API and the payment provider: more time than a page.
            return Http::withHeaders($headers)->withOptions(['allow_redirects' => false])->timeout(60)
                ->withBody($request->getContent(), (string) ($request->headers->get('Content-Type') ?? 'application/x-www-form-urlencoded'))
                ->post($url);
        }

        // The payment redirect and the invoice PDF (route default `slow`) may wait like a form does.
        return Http::withHeaders($headers)->withOptions(['allow_redirects' => false])->timeout($request->route('slow') === '1' ? 60 : 10)->get($url);
    }

    /**
     * The storefront's own answer (not found, redirect) as it is.
     *
     * @param  ClientResponse  $answer  The storefront's answer.
     * @return Response The same answer.
     */
    private function passThrough(ClientResponse $answer): Response
    {
        $type = $answer->header('Content-Type');

        return $this->withStorefrontHeaders(response($answer->body(), $answer->status(), $type !== '' ? ['Content-Type' => $type] : []), $answer);
    }

    /**
     * Copies the page headers of the storefront (CSP, caching, robots, cookies) onto the response.
     *
     * @param  Response  $response  The response to send.
     * @param  ClientResponse  $answer  The storefront's answer.
     * @return Response The response with the headers.
     */
    private function withStorefrontHeaders(Response $response, ClientResponse $answer): Response
    {
        /** @var array<string, list<string>> $headers */
        $headers = $answer->headers();
        foreach ($headers as $name => $values) {
            if (in_array(strtolower($name), self::SKIPPED_HEADERS, true)) {
                continue;
            }
            $response->headers->set($name, $values, true);
        }

        return $response;
    }
}
