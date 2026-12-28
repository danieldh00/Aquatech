<?php

namespace App\Domains\Webshop\Content;

use App\Support\Tenancy\Tenancy;
use Collator;
use Illuminate\Support\Facades\DB;

/**
 * Draft, publish, discard and revert for the webshop content (ADR 0138), as in the old app: saving changes only the
 * draft, publishing makes the draft the published version and keeps the one before it, reverting swaps the published
 * version with the previous one. A part that was never published disappears when its draft is discarded.
 */
final class ShopContent
{
    /** Notice bar, contact data and footer (and, unused since ADR 0177, the old sections of the start page). */
    public const string SITE = 'site';

    /** The start page as a list of blocks (HomeBlocks). */
    public const string HOME = 'home';

    public const string MENU = 'menu';

    public const string PAGE_PREFIX = 'page:';

    public function __construct(private readonly Tenancy $tenancy) {}

    /**
     * Serialises the writes of this organisation only, until the transaction ends: `content` for the parts (and for
     * deleting a picture, which must not race a part that starts to use it), `images` for uploads.
     *
     * @param  'content'|'images'  $scope
     */
    public function lock(string $scope): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['shop_'.$scope.':'.$this->tenancy->id()]);
    }

    /**
     * Every part of this organisation, by key.
     *
     * @return array<string, ShopContentItem>
     */
    public function items(): array
    {
        return self::read(ShopContentItem::COLUMNS);
    }

    /**
     * What changes with every write of the content: the number of parts and when the last one was saved. Null within two
     * seconds of a save, because `updated_at` counts whole seconds and a second save would give the same version.
     */
    public function version(): ?string
    {
        $row = ShopContentItem::query()->toBase()->selectRaw('count(*) as parts, extract(epoch from max(updated_at))::bigint as saved')->first();
        $parts = is_numeric($row?->parts) ? (int) $row->parts : 0;
        $saved = is_numeric($row?->saved) ? (int) $row->saved : 0;

        return $saved > now()->getTimestamp() - 2 ? null : $parts.'-'.$saved;
    }

    /**
     * Saves a draft (new part or change); the published version stays as it is.
     *
     * @param  array<string, mixed>  $data  already cleaned
     * @param  string|false|null  $seen  The `updated_at` that the page editor last saw, null = it knows of no stored version,
     *                                   false = no check. The editor saves by itself, so it must never overwrite or
     *                                   publish what someone else saved in the meantime.
     * @return bool Whether this starts a draft (none yet, or the draft of someone else), for the audit log.
     *
     * @throws ContentRefused
     */
    public function saveDraft(string $key, array $data, ?string $userId, string|false|null $seen = false): bool
    {
        return DB::transaction(function () use ($key, $data, $userId, $seen): bool {
            $item = $this->locked($key);
            self::refuseNewer($item, $seen);
            $starts = $item === null || $item->draft === null || $item->updated_by !== $userId;
            if ($item === null) {
                // A row lock would not stop a second new page: the count runs under the lock of this organisation (see locked()).
                if (str_starts_with($key, self::PAGE_PREFIX)) {
                    if (ShopContentItem::query()->where('key', 'like', 'page:%')->count() >= ContentSanitizer::MAX_PAGES) {
                        throw ContentRefused::because('too_many');
                    }
                }
                $item = new ShopContentItem;
                $item->key = $key;
            }
            $item->draft = $data;
            $item->updated_by = $userId;
            $item->save();

            return $starts;
        });
    }

    /**
     * Makes the draft the published version; the published one becomes the previous version.
     *
     * @param  string|false|null  $seen  As in saveDraft().
     *
     * @throws ContentRefused
     */
    public function publish(string $key, ?string $userId, string|false|null $seen = false): void
    {
        DB::transaction(function () use ($key, $userId, $seen): void {
            $item = $this->locked($key);
            self::refuseNewer($item, $seen);
            if ($item === null || $item->draft === null) {
                throw ContentRefused::because('no_draft');
            }
            self::makePublic($item, $userId);
        });
    }

    /**
     * Throws the draft away; a part that was never published goes completely.
     *
     * @param  string|false|null  $seen  As in saveDraft().
     *
     * @throws ContentRefused
     */
    public function discard(string $key, ?string $userId, string|false|null $seen = false): void
    {
        DB::transaction(function () use ($key, $userId, $seen): void {
            $item = $this->locked($key);
            self::refuseNewer($item, $seen);
            if ($item === null) {
                throw ContentRefused::because('not_found');
            }
            if ($item->published === null) {
                $item->delete();

                return;
            }
            $item->draft = null;
            $item->updated_by = $userId;
            $item->save();
        });
    }

    /**
     * Puts the previous published version back (the current one becomes the previous); a draft goes.
     *
     * @param  string|false|null  $seen  As in saveDraft().
     *
     * @throws ContentRefused
     */
    public function revert(string $key, ?string $userId, string|false|null $seen = false): void
    {
        DB::transaction(function () use ($key, $userId, $seen): void {
            $item = $this->locked($key);
            self::refuseNewer($item, $seen);
            if ($item === null || $item->previous === null) {
                throw ContentRefused::because('no_previous');
            }
            [$item->published, $item->previous] = [$item->previous, $item->published];
            $item->draft = null;
            $item->published_at = now()->toImmutable();
            $item->published_by = $userId;
            $item->updated_by = $userId;
            $item->save();
        });
    }

    /**
     * Adds several new pages as a draft; an address that already exists stays as it is.
     *
     * @param  array<string, array<string, mixed>>  $pages  Cleaned pages by slug.
     * @return list<string> The slugs that were added.
     *
     * @throws ContentRefused
     */
    public function addPages(array $pages, ?string $userId): array
    {
        return DB::transaction(function () use ($pages, $userId): array {
            $this->lock('content');
            $known = [];
            foreach (ShopContentItem::query()->where('key', 'like', 'page:%')->get(['key']) as $item) {
                $known[$item->key] = true;
            }
            $new = array_filter($pages, static fn (string $slug): bool => ! isset($known[self::PAGE_PREFIX.$slug]), ARRAY_FILTER_USE_KEY);
            if (count($known) + count($new) > ContentSanitizer::MAX_PAGES) {
                throw ContentRefused::because('too_many');
            }
            foreach ($new as $slug => $data) {
                $item = new ShopContentItem;
                $item->key = self::PAGE_PREFIX.$slug;
                $item->draft = $data;
                $item->updated_by = $userId;
                $item->save();
            }

            return array_map(strval(...), array_keys($new));
        });
    }

    /**
     * Publishes the drafts of several place pages at once; a page without a draft, or of another kind, is left out. A
     * draft that someone saved after the sender loaded the list does not go live: it may be half finished.
     *
     * @param  array<string, string|null>  $seen  The `updated_at` that the sender knows, by slug.
     * @return array{published: int, newer: int}
     */
    public function publishPlaces(array $seen, ?string $userId): array
    {
        return DB::transaction(function () use ($seen, $userId): array {
            $this->lock('content');
            $keys = array_map(static fn (int|string $slug): string => self::PAGE_PREFIX.$slug, array_keys($seen));
            $counts = ['published' => 0, 'newer' => 0];
            foreach (ShopContentItem::query()->whereIn('key', $keys)->whereNotNull('draft')->orderBy('key')->lockForUpdate()->get(ShopContentItem::COLUMNS) as $item) {
                if (($item->draft['type'] ?? null) !== ContentSanitizer::PLACE) {
                    continue;
                }
                if (self::isNewer($item, $seen[substr($item->key, strlen(self::PAGE_PREFIX))] ?? null)) {
                    $counts['newer']++;

                    continue;
                }
                self::makePublic($item, $userId);
                $counts['published']++;
            }

            return $counts;
        });
    }

    /** Deletes a page completely (also the published version); false when it did not exist. */
    public function removePage(string $slug): bool
    {
        return ShopContentItem::query()->where('key', self::PAGE_PREFIX.$slug)->delete() > 0;
    }

    /**
     * What the shop shows: the published site data, start page, menu tree and pages, or (preview) the draft before the
     * published version. `site`, `home` and `menu` are null without a published version (then the shop uses its
     * defaults); pages are in their order.
     *
     * @return array{site: array<string, mixed>|null, home: array<string, mixed>|null, menu: array<string, mixed>|null, pages: list<array<string, mixed>>}
     */
    public function forShop(bool $preview = false): array
    {
        $site = null;
        $home = null;
        $menu = null;
        $pages = [];
        foreach (self::read($preview ? ['key', 'draft', 'published'] : ['key', 'published']) as $key => $item) {
            $data = $preview ? ($item->draft ?? $item->published) : $item->published;
            if ($data === null) {
                continue;
            }
            if ($key === self::SITE) {
                $site = $data;
            } elseif ($key === self::HOME) {
                $home = $data;
            } elseif ($key === self::MENU) {
                $menu = $data;
            } elseif (str_starts_with($key, self::PAGE_PREFIX)) {
                $pages[] = [...$data, 'slug' => substr($key, strlen(self::PAGE_PREFIX))];
            }
        }
        usort($pages, static function (array $left, array $right): int {
            $byOrder = (is_numeric($left['order'] ?? null) ? (int) $left['order'] : 100) <=> (is_numeric($right['order'] ?? null) ? (int) $right['order'] : 100);

            $leftTitle = is_string($left['title'] ?? null) ? $left['title'] : '';
            $rightTitle = is_string($right['title'] ?? null) ? $right['title'] : '';

            return $byOrder !== 0 ? $byOrder : (int) (new Collator('nl_NL'))->compare($leftTitle, $rightTitle);
        });

        return ['site' => $site, 'home' => $home, 'menu' => $menu, 'pages' => $pages];
    }

    /** Whether a picture is still in a draft, published or previous version. */
    public function usesImage(string $imageId): bool
    {
        // In HTML the reference stands between escaped quotes, so the plain reference is searched for (an id is unique).
        $needle = 'media:'.strtolower($imageId);
        // Once the start page is published as blocks, no page shows the old sections in `site` any more.
        $ownHome = ShopContentItem::query()->where('key', self::HOME)->whereNotNull('published')->exists();

        return ShopContentItem::query()
            ->when($ownHome, static fn ($query) => $query->where('key', '!=', self::SITE))
            ->where(static function ($query) use ($needle): void {
                $query->whereRaw('draft::text like ?', ['%'.$needle.'%'])
                    ->orWhereRaw('published::text like ?', ['%'.$needle.'%'])
                    ->orWhereRaw('previous::text like ?', ['%'.$needle.'%']);
            })->exists();
    }

    /**
     * Refuses to go on when the stored part is not the version that the sender knows (also when it was deleted or made since).
     *
     * @throws ContentRefused
     */
    private static function refuseNewer(?ShopContentItem $item, string|false|null $seen): void
    {
        if ($seen !== false && self::isNewer($item, $seen)) {
            throw ContentRefused::because('changed_elsewhere');
        }
    }

    /** Whether the stored part is another version than the one the sender knows (null = it did not exist). */
    private static function isNewer(?ShopContentItem $item, ?string $seen): bool
    {
        return $item?->updated_at?->utc()->toIso8601String() !== $seen;
    }

    /** Makes the draft of a locked part the published version. */
    private static function makePublic(ShopContentItem $item, ?string $userId): void
    {
        $item->previous = $item->published;
        $item->published = $item->draft;
        $item->draft = null;
        $item->published_at = now()->toImmutable();
        $item->published_by = $userId;
        $item->updated_by = $userId;
        $item->save();
    }

    /**
     * Every part with only these columns, by key.
     *
     * @param  list<string>  $columns
     * @return array<string, ShopContentItem>
     */
    private static function read(array $columns): array
    {
        $items = [];
        foreach (ShopContentItem::query()->orderBy('key')->get($columns) as $item) {
            $items[$item->key] = $item;
        }

        return $items;
    }

    /** The part, locked for this transaction, after the organisation lock that every write of the content takes. */
    private function locked(string $key): ?ShopContentItem
    {
        $this->lock('content');

        return ShopContentItem::query()->where('key', $key)->lockForUpdate()->first(ShopContentItem::COLUMNS);
    }
}
