<?php

namespace App\Domains\Webshop\Storefront;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response as ClientResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Inertia\Ssr\Gateway;
use Symfony\Component\HttpFoundation\Response;

/**
 * The shop product page drawn by Vue with Inertia SSR, as a test next to the old page (ADR 0154, Melding: TAK-0151).
 * Served at /test/product/<slug>/[<packaging>/]; the real /product/ address stays with the old storefront.
 *
 * The old Node storefront decides everything for this request (prices, stock, chosen subartikel and packaging, head
 * data) and returns it as a view model at its internal address /__shop-vm/; the Inertia SSR server renders the Vue
 * page from it. No page data goes to the browser (no hydration), so the HTML equals the old page. Every outcome that
 * is not a view model (404, redirect) is passed through unchanged; when SSR fails the visitor goes to the old page.
 */
final class ProductPageController
{
    /** Response headers of the storefront that are not copied: they describe the JSON answer or the connection, not the page. */
    private const SKIPPED_HEADERS = ['content-type', 'content-length', 'content-encoding', 'transfer-encoding', 'connection', 'keep-alive', 'date', 'server', 'etag', 'x-shop-view-model'];

    /** Request headers handed to the storefront, so it sees the same visitor (session, cart, VAT choice, address). */
    private const FORWARDED_HEADERS = ['cookie', 'user-agent', 'accept-language'];

    /** The test page is one folder deeper than the real address: relative links get one extra step up. */
    private const ROOT_PREFIX = '../';

    public function __construct(private readonly Gateway $ssr) {}

    /**
     * Renders the product page.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $slug  The product's address name.
     * @param  string|null  $pack  The packaging segment, or null for the item itself.
     * @return Response The page, the storefront's own answer, or a redirect to the old page.
     */
    public function __invoke(Request $request, string $slug, ?string $pack = null): Response
    {
        $path = 'product/'.rawurlencode($slug).'/'.($pack !== null ? rawurlencode($pack).'/' : '');
        $query = $request->getQueryString();
        $oldPage = '/'.$path.($query !== null ? '?'.$query : '');
        try {
            $answer = $this->viewModel($request, $path, $query);
        } catch (ConnectionException $error) {
            Log::warning('Shop view model not reachable', ['error' => $error->getMessage()]);

            return redirect($oldPage, 302);
        }
        if ($answer->header('X-Shop-View-Model') !== '1' || ! is_array($answer->json())) {
            return $this->passThrough($answer);
        }
        $page = ['component' => 'Shop/ProductPage', 'props' => ['model' => $answer->json(), 'rootPrefix' => self::ROOT_PREFIX], 'url' => $request->getRequestUri(), 'version' => ''];
        $rendered = $this->ssr->dispatch($page);
        if ($rendered === null) {
            return redirect($oldPage, 302);
        }
        $html = "<!doctype html>\n<html lang=\"nl\">\n<head>{$rendered->head}</head>\n{$rendered->body}\n</html>\n";

        $response = $this->withStorefrontHeaders(response($html, 200, ['Content-Type' => 'text/html; charset=utf-8']), $answer);
        // Like the old page (Express): a weak ETag, so a revisit of an unchanged page is a 304 without a body.
        $response->setEtag(hash('xxh128', $html), true);
        $response->isNotModified($request);

        return $response;
    }

    /**
     * Fetches the view model of the page from the storefront, for the same visitor.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $path  The page path below the shop root.
     * @param  string|null  $query  The query string of the request.
     * @return ClientResponse The storefront's answer.
     *
     * @throws ConnectionException When the storefront cannot be reached.
     */
    private function viewModel(Request $request, string $path, ?string $query): ClientResponse
    {
        $headers = ['X-Shop-View-Model' => '1', 'Accept' => 'application/json', 'Host' => $request->getHttpHost(), 'X-Forwarded-Proto' => $request->getScheme(), 'X-Forwarded-Host' => $request->getHttpHost(), 'Cf-Connecting-Ip' => (string) $request->ip()];
        foreach (self::FORWARDED_HEADERS as $name) {
            $value = $request->headers->get($name);
            if ($value !== null) {
                $headers[$name] = $value;
            }
        }
        $base = rtrim(config()->string('services.storefront.url'), '/');

        return Http::withHeaders($headers)->withOptions(['allow_redirects' => false])->timeout(10)
            ->get($base.'/__shop-vm/'.$path.($query !== null ? '?'.$query : ''));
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
