<?php

namespace App\Domains\Webshop\Storefront\Routes;

use App\Domains\Webshop\CatalogueFeed;
use App\Domains\Webshop\Storefront\Catalogue\ShopSearch;
use App\Domains\Webshop\Storefront\Catalogue\ShopSeoFiles;
use App\Domains\Webshop\Storefront\Forms\ShopVisitor;
use App\Domains\Webshop\Storefront\Models\JsValue;
use App\Domains\Webshop\Storefront\Models\ShopModelSource;
use App\Domains\Webshop\Storefront\ShopPageRenderer;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The search suggestions under the search field and the files for search engines (sitemap.xml, llms.txt,
 * productfeed.xml), moved from the old storefront to Laravel with the same answers (Melding: TAK-0184).
 */
final class ShopSeoController
{
    /** How many products the suggestions show (SUGGESTION_COUNT in storefront.js). */
    private const int SUGGESTION_COUNT = 6;

    /** The suggestions' own limit per visitor per minute: the script asks every few key strokes. */
    private const int SUGGESTIONS_PER_MINUTE = 120;

    /** At most this many characters of the query are searched. */
    private const int MAX_QUERY = 80;

    /**
     * A few products while the visitor types: name, code, category and address of the product page.
     *
     * @param  Request  $request  The visitor's request.
     * @return Response JSON { items }.
     */
    public function suggestions(Request $request): Response
    {
        $refused = ShopGate::refused($request) ?? ShopGate::limited($request, 'suggesties', self::SUGGESTIONS_PER_MINUTE);
        if ($refused !== null) {
            return $refused;
        }
        $query = JsValue::slice(JsValue::trim(self::queryText($request, 'q')), self::MAX_QUERY);
        $items = [];
        if (mb_strlen($query) >= 2) {
            $products = ShopSearch::search(self::list(app(ShopModelSource::class)->catalogue()['products'] ?? null), $query, false, self::SUGGESTION_COUNT)['products'];
            foreach ($products as $product) {
                $items[] = ['name' => $product['name'] ?? null, 'code' => $product['code'] ?? null, 'category' => JsValue::text($product['categoryName'] ?? null), 'url' => 'product/'.JsValue::string($product['slug'] ?? null).'/'];
            }
        }

        return ShopGate::withHeaders(response(JsValue::stringify(['items' => $items]), 200, ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'private, no-store']));
    }

    /**
     * sitemap.xml: every public page of the shop; only once the shop is released and its web address is set.
     *
     * @param  Request  $request  The visitor's request.
     * @return Response The file, or an empty 404.
     */
    public function sitemap(Request $request): Response
    {
        return $this->file($request, 'application/xml; charset=utf-8', static function (string $baseUrl): string {
            $source = app(ShopModelSource::class);
            $pages = self::list($source->content()['pages']);
            $packagings = app(ShopVisitor::class)->orderingOn() ? ShopSeoFiles::publicPackagings(app(CatalogueFeed::class)->build()) : [];
            $entries = [...ShopSeoFiles::sitemapEntries($source->catalogue(), ShopSeoFiles::infoPages($pages), $packagings), ...ShopSeoFiles::knowledgeEntries($pages, ShopModelSource::today())];

            return ShopSeoFiles::sitemapXml($entries, $baseUrl);
        });
    }

    /**
     * llms.txt: who we are and where the main pages are, for AI search.
     *
     * @param  Request  $request  The visitor's request.
     * @return Response The file, or an empty 404.
     */
    public function llms(Request $request): Response
    {
        return $this->file($request, 'text/plain; charset=utf-8', static function (string $baseUrl): string {
            $source = app(ShopModelSource::class);
            $content = $source->content();

            return ShopSeoFiles::llmsTxt($baseUrl, $content['site'], self::list($source->catalogue()['groups'] ?? null), ShopSeoFiles::infoPages(self::list($content['pages'])));
        });
    }

    /**
     * productfeed.xml: the product feed for Google Merchant Center.
     *
     * @param  Request  $request  The visitor's request.
     * @return Response The file, or an empty 404.
     */
    public function productFeed(Request $request): Response
    {
        return $this->file($request, 'application/xml; charset=utf-8', static function (string $baseUrl): string {
            $catalogue = app(ShopModelSource::class)->catalogue();

            return ShopSeoFiles::merchantFeedXml($baseUrl, self::list($catalogue['products'] ?? null), self::list($catalogue['groups'] ?? null), ShopSeoFiles::descriptions(app(CatalogueFeed::class)->build()));
        });
    }

    /**
     * A file for search engines: the gate of the storefront, then an empty 404 until the shop is released, else the
     * file with an hour's cache (sendSeoFile in storefront.js).
     *
     * @param  callable(string): string  $build  Makes the file from the web address.
     */
    private function file(Request $request, string $type, callable $build): Response
    {
        $refused = ShopGate::refused($request);
        if ($refused !== null) {
            return $refused;
        }
        $baseUrl = ShopUtilityController::indexingBase();
        if ($baseUrl === '') {
            return ShopGate::notFound();
        }

        return ShopUtilityController::seoFile($type, $build($baseUrl));
    }

    /**
     * A query parameter as Express read it (qs): a text once, '' when it is missing, repeated or a list.
     */
    private static function queryText(Request $request, string $name): string
    {
        $values = [];
        foreach (explode('&', (string) ShopPageRenderer::rawQuery($request)) as $pair) {
            [$key, $value] = [...explode('=', $pair, 2), ''];
            $key = urldecode($key);
            if ($key === $name || str_starts_with($key, $name.'[')) {
                $values[] = $key === $name ? urldecode($value) : null;
            }
        }

        return count($values) === 1 && is_string($values[0]) ? $values[0] : '';
    }

    /**
     * The objects of a list (anything else counts as empty).
     *
     * @return list<array<string, mixed>>
     */
    private static function list(mixed $value): array
    {
        /** @var list<array<string, mixed>> */
        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }
}
