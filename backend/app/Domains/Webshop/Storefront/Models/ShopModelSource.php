<?php

namespace App\Domains\Webshop\Storefront\Models;

use App\Domains\Webshop\CatalogueFeed;
use App\Domains\Webshop\Storefront\Catalogue\ShopSearch;
use App\Support\Tenancy\Tenancy;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * What the shop page models read besides the visitor (Melding: TAK-0183): the published content, the main categories of
 * the catalogue for the menu, the shop version and today's date. The catalogue is built from the same feed the old
 * storefront read and kept briefly in the file cache, as the storefront kept it in memory (30 seconds): a shop page
 * never waits for the whole catalogue on every visit. It is kept in parts, and a page reads only the parts it uses
 * (Melding: TAK-0533): with 10.000 articles the whole costs a request about 100 MB of memory.
 *
 * @phpstan-import-type Content from ShopPublicContent
 * @phpstan-import-type ProductFeed from ShopProductFeed
 * @phpstan-import-type Entry from ShopSearch as SearchEntry
 */
final class ShopModelSource
{
    /** How long (seconds) a built menu stays fresh, as the storefront's catalogue cache. */
    private const int CACHE_SECONDS = 30;

    /** @var Content|null */
    private ?array $content = null;

    /** The part with only the main categories for the menu: all that a page without products needs. */
    private const string PART_MENU = 'menu';

    private const string PART_CATALOGUE = 'catalogue';

    /** The part with the texts the products are searched in (ShopSearch::index). */
    private const string PART_SEARCH = 'search';

    /** The part with the fields of all articles for the list pages, and the specification filters. */
    private const string PART_LIST = 'list';

    /** The part with the delivery methods and online payment for the product page. */
    private const string PART_TERMS = 'terms';

    /** The product page details are spread over this many parts by article code (partOf). */
    private const int DETAIL_PARTS = 32;

    /** @var array<string, array<mixed>> The parts this request read. */
    private array $parts = [];

    /** The feed fields of an article that the list pages read (packagings, specification values, stock, prices). */
    private const array LIST_FIELDS = ['code', 'category_id', 'spec_category_id', 'spec_values', 'packagings', 'stock', 'price', 'business'];

    private static ?string $version = null;

    /**
     * The published content, or the concept content in a preview (ShopPreview, `?voorbeeld=1` by staff); once per request.
     *
     * @return Content
     */
    public function content(): array
    {
        if ($this->content !== null) {
            return $this->content;
        }
        $content = app(ShopPublicContent::class);

        return $this->content = app(ShopPreview::class)->active(request()) ? $content->preview() : $content->published();
    }

    /**
     * The main categories of the catalogue with their categories, for the menu.
     *
     * @return list<array<string, mixed>>
     */
    public function groups(): array
    {
        /** @var list<array<string, mixed>> */
        return $this->part(self::PART_MENU);
    }

    /**
     * The whole catalogue (ShopCatalogue::build) for the published menu: once per request, built at most every 30
     * seconds (file cache), as the storefront kept it in memory.
     *
     * @return array<string, mixed>
     */
    public function catalogue(): array
    {
        /** @var array<string, mixed> */
        return $this->part(self::PART_CATALOGUE);
    }

    /**
     * The normalised search texts of the products in catalogue(), for ShopSearch::search.
     *
     * @return list<SearchEntry>
     */
    public function searchIndex(): array
    {
        /** @var list<SearchEntry> */
        return $this->part(self::PART_SEARCH);
    }

    /**
     * What the list pages read from the same feed: the articles by code (only the fields they need: packagings,
     * specification values, stock, prices; a later article with the same code wins, as the storefront's map) and the
     * specification attributes and filters, objects as arrays.
     *
     * @return array{articles: array<string, array<string, mixed>>, specs: array<string, mixed>}
     */
    public function listFeed(): array
    {
        /** @var array{articles: array<string, array<string, mixed>>, specs: array<string, mixed>} */
        return $this->part(self::PART_LIST);
    }

    /**
     * What the product page reads from the same feed, only for the articles on that page: their list fields, the shown
     * details, delivery terms and related articles per code, and the delivery methods and online payment.
     *
     * @param  list<string>  $codes  The codes of the product and its sub-articles.
     * @return array{articles: array<string, array<string, mixed>>, product: ProductFeed}
     */
    public function productFeed(array $codes): array
    {
        $found = ['articles' => [], 'details' => [], 'lead' => [], 'related' => []];
        foreach ($codes as $code) {
            $part = $this->part(self::partOf($code));
            foreach (array_keys($found) as $kind) {
                if (is_array($part[$kind] ?? null) && array_key_exists($code, $part[$kind])) {
                    $found[$kind][$code] = $part[$kind][$code];
                }
            }
        }
        $articles = $found['articles'];
        unset($found['articles']);

        /** @var array{articles: array<string, array<string, mixed>>, product: ProductFeed} */
        return ['articles' => $articles, 'product' => [...$found, ...$this->part(self::PART_TERMS)]];
    }

    /** The part of the cache that holds the product page details of an article code. */
    private static function partOf(string $code): string
    {
        return 'details-'.(crc32($code) % self::DETAIL_PARTS);
    }

    /**
     * One part of the built catalogue: read once per request, built at most every 30 seconds (file cache).
     *
     * @return array<mixed>
     */
    private function part(string $name): array
    {
        if (isset($this->parts[$name])) {
            return $this->parts[$name];
        }
        $tree = $this->content()['tree'];
        $key = self::cacheKey($tree);
        $cache = Cache::store('file');
        $cached = $cache->get($key.':'.$name);
        if (is_array($cached)) {
            return $this->parts[$name] = $cached;
        }
        $build = static function () use ($cache, $key, $name, $tree): array {
            // Another request may have built it while this one waited for the lock.
            $fresh = $cache->get($key.':'.$name);

            return is_array($fresh) ? $fresh : self::store($tree, app(CatalogueFeed::class)->build())[$name] ?? [];
        };
        // Only one request rebuilds the catalogue after it expires; the others wait for it (at most a few seconds).
        $store = $cache->getStore();
        if (! $store instanceof LockProvider) {
            return $this->parts[$name] = $build();
        }
        try {
            /** @var array<mixed> $built */
            $built = $store->lock($key.':bouwen', 15)->block(5, $build);
        } catch (LockTimeoutException) {
            $built = $build();
        }

        return $this->parts[$name] = $built;
    }

    /**
     * Builds every part from a feed and keeps them in the file cache.
     *
     * @param  list<array<string, mixed>>  $tree  The published menu tree.
     * @param  array<string, mixed>  $feed  The catalogue feed.
     * @return array<string, array<mixed>> The parts by name.
     */
    public static function store(array $tree, array $feed): array
    {
        $catalogue = ShopCatalogue::build($feed, $tree);
        $parts = [self::PART_MENU => $catalogue['groups'], self::PART_CATALOGUE => $catalogue, self::PART_SEARCH => ShopSearch::index($catalogue['products']), ...self::listParts($feed)];
        foreach ($parts as $name => $part) {
            Cache::store('file')->put(self::cacheKey($tree).':'.$name, $part, self::CACHE_SECONDS);
        }

        return $parts;
    }

    /**
     * The start of the file cache keys of the catalogue of this organisation for a menu tree (each part adds its name).
     *
     * @param  array<mixed>  $tree  The published menu tree.
     */
    public static function cacheKey(array $tree): string
    {
        return 'shop-model-catalogue-5:'.app(Tenancy::class)->id().':'.hash('xxh128', (string) json_encode($tree));
    }

    /**
     * The list-page and product-page parts of a feed, as plain arrays (the feed carries objects: a JSON round trip, as the storefront
     * read the feed).
     *
     * @param  array<string, mixed>  $feed  The catalogue feed.
     * @return array<string, array<mixed>> The parts by name.
     */
    private static function listParts(array $feed): array
    {
        $plain = json_decode((string) json_encode(['articles' => $feed['articles'] ?? [], 'groups' => $feed['groups'] ?? [], 'specs' => $feed['specs'] ?? [], 'shipping' => $feed['shipping'] ?? null, 'payments' => $feed['payments'] ?? null]), true);
        $plain = is_array($plain) ? $plain : [];
        $articles = [];
        foreach (is_array($plain['articles'] ?? null) ? $plain['articles'] : [] as $article) {
            if (is_array($article) && is_string($article['code'] ?? null)) {
                $articles[$article['code']] = array_intersect_key($article, array_flip(self::LIST_FIELDS));
            }
        }
        $specs = is_array($plain['specs'] ?? null) ? $plain['specs'] : [];

        /** @var array<string, mixed> $plain */
        $product = ShopProductFeed::of($plain);

        $parts = [self::PART_LIST => ['articles' => $articles, 'specs' => $specs], self::PART_TERMS => ['shipping' => $product['shipping'], 'online' => $product['online'], 'specHelp' => ShopProductFeed::specHelp($specs)]];
        for ($number = 0; $number < self::DETAIL_PARTS; $number++) {
            $parts['details-'.$number] = [];
        }
        foreach (['articles' => $articles, 'details' => $product['details'], 'lead' => $product['lead'], 'related' => $product['related']] as $kind => $byCode) {
            foreach ($byCode as $code => $value) {
                $parts[self::partOf((string) $code)][$kind][$code] = $value;
            }
        }

        return $parts;
    }

    /**
     * The version in the addresses of the shop's own files (?v=). Browsers keep those files for a year, so it has to
     * change with every build: the test environment gets new builds without a new release, and showed old styles.
     * The build is a keyed hash: public pages never show which commit runs (Melding: TAK-0307).
     */
    public static function assetVersion(): string
    {
        $build = config()->string('app.version');

        return self::version().($build === '0.0.0' ? '' : '-'.substr(hash_hmac('sha256', $build, config()->string('app.key')), 0, 8));
    }

    /** The shop version: the newest version of the release log the image was built with. */
    public static function version(): string
    {
        if (self::$version !== null) {
            return self::$version;
        }
        $file = config()->string('news.releases_file');
        $text = is_file($file) ? (string) file_get_contents($file, false, null, 0, 65536) : '';

        return self::$version = preg_match("/version:\s*'([0-9]+\.[0-9]+\.[0-9]+)'/", $text, $match) === 1 ? $match[1] : '0.0.0';
    }

    /** Today in Europe/Amsterdam (YYYY-MM-DD), as the storefront decides which pages are published. */
    public static function today(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Europe/Amsterdam')))->format('Y-m-d');
    }
}
