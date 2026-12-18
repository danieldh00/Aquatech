<?php

namespace App\Domains\Settings\Legacy;

use App\Domains\Articles\Category;
use App\Domains\Webshop\Content\ContentDefaults;
use App\Support\Legacy\LegacySchema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Finds the article category of this app for a slug of the old webshop menu (TAK-0098). The old app hung category
 * rules (price factor, business discount, delivery methods) on the slug of a menu node; here they hang on an own
 * article category. A slug matches when exactly one active category has the slug of its name equal to it, or else
 * exactly one has the name of that old menu node. The old menu is the published (else draft) menu of the old app;
 * without one the old app showed its default tree, which this app keeps in ContentDefaults.
 */
final class LegacyMenuCategories
{
    /**
     * @param  array<string, string>  $slugNames  slug => name of the nodes of the old webshop menu
     * @param  array<string, list<string>>  $bySlug  slug of a category name => ids
     * @param  array<string, list<string>>  $byName  lower-case category name => ids
     */
    private function __construct(private readonly array $slugNames, private readonly array $bySlug, private readonly array $byName) {}

    /**
     * The matcher for the active categories as they are now, with the menu of the old app (or the default tree).
     *
     * @param  LegacySchema|null  $legacy  the old schema; null reads it from the configuration (absent = default tree)
     */
    public static function load(?LegacySchema $legacy = null): self
    {
        return self::withMenu(self::menuSlugNames($legacy));
    }

    /**
     * The matcher with a given slug => name list of the old menu (tests, or a caller that already has the menu).
     *
     * @param  array<string, string>  $slugNames
     */
    public static function withMenu(array $slugNames): self
    {
        $bySlug = [];
        $byName = [];
        foreach (Category::query()->whereNull('archived_at')->get(['id', 'name']) as $category) {
            $bySlug[Str::slug($category->name)][] = $category->id;
            $byName[Str::lower($category->name)][] = $category->id;
        }

        return new self($slugNames, $bySlug, $byName);
    }

    /** The one category id for an old menu slug, or null when none or more than one category fits. */
    public function categoryOf(mixed $slug): ?string
    {
        if (! is_string($slug) || $slug === '') {
            return null;
        }
        $ids = $this->bySlug[Str::slug($slug)] ?? [];
        if ($ids === [] && isset($this->slugNames[$slug])) {
            $ids = $this->byName[Str::lower($this->slugNames[$slug])] ?? [];
        }

        return count($ids) === 1 ? $ids[0] : null;
    }

    /**
     * Slug => name of the nodes of the old webshop menu: the published (else draft) menu of the old app, else the
     * default tree that the old app showed as long as nothing was published.
     *
     * @return array<string, string>
     */
    public static function menuSlugNames(?LegacySchema $legacy = null): array
    {
        $tree = null;
        try {
            $legacy ??= LegacySchema::fromConfig();
            if ($legacy->has('shop_content')) {
                $row = $legacy->table('shop_content')->where('tenant_id', $legacy->mainTenantId())->where('key', 'menu')->first(['draft', 'published']);
                $stored = is_string($row?->published) ? $row->published : (is_string($row?->draft) ? $row->draft : null);
                $tree = $stored === null ? null : json_decode($stored, true);
            }
        } catch (Throwable) {
            $tree = null;
        }
        $names = self::walk(is_array($tree) && $tree !== [] ? $tree : ContentDefaults::menuRoots());

        return $names;
    }

    /**
     * Slug => name of every node of a menu tree (children included).
     *
     * @param  array<array-key, mixed>  $nodes
     * @return array<string, string>
     */
    private static function walk(array $nodes): array
    {
        $names = [];
        foreach ($nodes as $node) {
            if (! is_array($node)) {
                continue;
            }
            if (is_string($node['slug'] ?? null) && $node['slug'] !== '' && is_string($node['name'] ?? null)) {
                $names[$node['slug']] = $node['name'];
            }
            if (is_array($node['children'] ?? null)) {
                $names += self::walk($node['children']);
            }
        }

        return $names;
    }
}
