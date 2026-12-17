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
 */
final class ShopModelSource
{
    /** How long (seconds) a built menu stays fresh, as the storefront's catalogue cache. */
    private const int CACHE_SECONDS = 30;

    /** @var Content|null */
    private ?array $content = null;

    /** @var array<string, mixed>|null */
    private ?array $catalogue = null;

    private static ?string $version = null;

    /**
     * The published content (once per request).
     *
     * @return Content
     */
    public function content(): array
    {
        return $this->content ??= app(ShopPublicContent::class)->published();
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
        if ($this->catalogue !== null) {
            return $this->catalogue;
        }
        $tree = $this->content()['tree'];
        $key = 'shop-model-catalogue:'.hash('xxh128', (string) json_encode($tree));
        $cache = Cache::store('file');
        $cached = $cache->get($key);
        if (is_array($cached)) {
            /** @var array<string, mixed> $cached */
            return $this->catalogue = $cached;
        }
        $build = static function () use ($cache, $key, $tree): array {
            // Another request may have built it while this one waited for the lock.
            $fresh = $cache->get($key);
            if (is_array($fresh)) {
                /** @var array<string, mixed> $fresh */
                return $fresh;
            }
            $catalogue = ShopCatalogue::build(app(CatalogueFeed::class)->build(), $tree);
            $cache->put($key, $catalogue, self::CACHE_SECONDS);

            return $catalogue;
        };
        // Only one request rebuilds the catalogue after it expires; the others wait for it (at most a few seconds).
        $store = $cache->getStore();
        if (! $store instanceof LockProvider) {
            return $this->catalogue = $build();
        }
        try {
            /** @var array<string, mixed> $catalogue */
            $catalogue = $store->lock($key.':bouwen', 15)->block(5, $build);
        } catch (LockTimeoutException) {
            $catalogue = $build();
        }

        return $this->catalogue = $catalogue;
    }

    /**
     * The shop version as the asset addresses carry it (?v=): the newest version of the release log the image was built
     * with, the same number the old storefront read from its package.json.
     */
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
