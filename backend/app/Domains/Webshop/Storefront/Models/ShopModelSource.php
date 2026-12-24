<?php

namespace App\Domains\Webshop\Storefront\Models;

use App\Domains\Webshop\CatalogueFeed;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * What the shop page models read besides the visitor (Melding: TAK-0183): the published content, the main categories of
 * the catalogue for the menu, the shop version and today's date. The catalogue is built from the same feed the old
 * storefront read and kept briefly in the file cache, as the storefront kept it in memory (30 seconds): a shop page
 * never waits for the whole catalogue on every visit.
 *
 * @phpstan-import-type Content from ShopPublicContent
 * @phpstan-import-type ProductFeed from ShopProductFeed
 */
final class ShopModelSource
{
    /** How long (seconds) a built menu stays fresh, as the storefront's catalogue cache. */
    private const int CACHE_SECONDS = 30;

    /** @var Content|null */
    private ?array $content = null;

    /** @var array{catalogue: array<string, mixed>, articles: array<string, array<string, mixed>>, specs: array<string, mixed>, product: ProductFeed}|null */
    private ?array $built = null;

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
        return $this->catalogue()['groups'];
    }

    /**
     * The whole catalogue (ShopCatalogue::build) for the published menu: once per request, built at most every 30
     * seconds (file cache), as the storefront kept it in memory.
     *
     * @return array<string, mixed>
     */
    public function catalogue(): array
    {
        return $this->built()['catalogue'];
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
        $built = $this->built();

        return ['articles' => $built['articles'], 'specs' => $built['specs']];
    }

    /**
     * What the product page reads from the same feed: the shown details, delivery terms and related articles per code,
     * the delivery methods and online payment.
     *
     * @return ProductFeed
     */
    public function productFeed(): array
    {
        return $this->built()['product'];
    }

    /**
     * The catalogue with the list-page feed: once per request, built at most every 30 seconds (file cache).
     *
     * @return array{catalogue: array<string, mixed>, articles: array<string, array<string, mixed>>, specs: array<string, mixed>, product: ProductFeed}
     */
    private function built(): array
    {
        if ($this->built !== null) {
            return $this->built;
        }
        $tree = $this->content()['tree'];
        $key = self::cacheKey($tree);
        $cache = Cache::store('file');
        $cached = $cache->get($key);
        if (is_array($cached)) {
            /** @var array{catalogue: array<string, mixed>, articles: array<string, array<string, mixed>>, specs: array<string, mixed>, product: ProductFeed} $cached */
            return $this->built = $cached;
        }
        $build = static function () use ($cache, $key, $tree): array {
            // Another request may have built it while this one waited for the lock.
            $fresh = $cache->get($key);
            if (is_array($fresh)) {
                /** @var array{catalogue: array<string, mixed>, articles: array<string, array<string, mixed>>, specs: array<string, mixed>, product: ProductFeed} $fresh */
                return $fresh;
            }
            $feed = app(CatalogueFeed::class)->build();
            $built = ['catalogue' => ShopCatalogue::build($feed, $tree), ...self::listParts($feed)];
            $cache->put($key, $built, self::CACHE_SECONDS);

            return $built;
        };
        // Only one request rebuilds the catalogue after it expires; the others wait for it (at most a few seconds).
        $store = $cache->getStore();
        if (! $store instanceof LockProvider) {
            return $this->built = $build();
        }
        try {
            /** @var array{catalogue: array<string, mixed>, articles: array<string, array<string, mixed>>, specs: array<string, mixed>, product: ProductFeed} $built */
            $built = $store->lock($key.':bouwen', 15)->block(5, $build);
        } catch (LockTimeoutException) {
            $built = $build();
        }

        return $this->built = $built;
    }

    /**
     * The file cache key of the catalogue built for a menu tree.
     *
     * @param  array<mixed>  $tree  The published menu tree.
     */
    public static function cacheKey(array $tree): string
    {
        return 'shop-model-catalogue-3:'.hash('xxh128', (string) json_encode($tree));
    }

    /**
     * The list-page parts of a feed, as plain arrays (the feed carries objects: a JSON round trip, as the storefront
     * read the feed).
     *
     * @param  array<string, mixed>  $feed  The catalogue feed.
     * @return array{articles: array<string, array<string, mixed>>, specs: array<string, mixed>, product: ProductFeed}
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

        /** @var array<string, mixed> $specs */
        return ['articles' => $articles, 'specs' => $specs, 'product' => $product];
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
