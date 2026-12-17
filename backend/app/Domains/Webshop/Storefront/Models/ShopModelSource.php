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
        $tree = $this->content()['tree'];
        $key = 'shop-model-groups:'.hash('xxh128', (string) json_encode($tree));
        $cache = Cache::store('file');
        $cached = $cache->get($key);
        if (is_array($cached)) {
            /** @var list<array<string, mixed>> $cached */
            return $cached;
        }
        $build = static function () use ($cache, $key, $tree): array {
            // Another request may have built it while this one waited for the lock.
            $fresh = $cache->get($key);
            if (is_array($fresh)) {
                /** @var list<array<string, mixed>> $fresh */
                return $fresh;
            }
            $groups = ShopCatalogue::build(app(CatalogueFeed::class)->build(), $tree)['groups'];
            $cache->put($key, $groups, self::CACHE_SECONDS);

            return $groups;
        };
        // Only one request rebuilds the catalogue after it expires; the others wait for it (at most a few seconds).
        $store = $cache->getStore();
        if (! $store instanceof LockProvider) {
            return $build();
        }
        try {
            /** @var list<array<string, mixed>> $groups */
            $groups = $store->lock($key.':bouwen', 15)->block(5, $build);
        } catch (LockTimeoutException) {
            $groups = $build();
        }

        return $groups;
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
