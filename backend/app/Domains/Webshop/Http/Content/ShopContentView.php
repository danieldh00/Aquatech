<?php

namespace App\Domains\Webshop\Http\Content;

use App\Domains\Webshop\Content\ContentDefaults;
use App\Domains\Webshop\Content\ContentSanitizer;
use App\Domains\Webshop\Content\HomeBlocks;
use App\Domains\Webshop\Content\ShopContent;
use App\Domains\Webshop\Content\ShopContentItem;
use App\Domains\Webshop\Content\ShopImages;
use App\Domains\Webshop\Content\UnplacedCategories;
use App\Domains\Webshop\Storefront\Models\PlacePages;

/**
 * The whole state of the webshop content for Beheer > Webshop-inhoud (ADR 0138): site data, start page, menu tree (with the shop categories it does not place yet) and pages with
 * draft and published version, the pictures and what the editor needs (defaults, colours, groups, shop files).
 */
final class ShopContentView
{
    public function __construct(private readonly ShopContent $content, private readonly ShopImages $images, private readonly UnplacedCategories $unplaced) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $items = $this->content->items();
        $siteItem = $items[ShopContent::SITE] ?? null;
        $site = $this->part($siteItem);
        // An older or incomplete stored version is completed with the defaults, as the shop does.
        $site['draft'] = $siteItem !== null && $siteItem->draft !== null ? ContentSanitizer::site($siteItem->draft) : null;
        $site['published'] = $siteItem !== null && $siteItem->published !== null ? ContentSanitizer::site($siteItem->published) : null;
        // Without a stored start page the editor starts from what the shop shows: the default sections, or those of `site`.
        $home = $this->part($items[ShopContent::HOME] ?? null);
        $startPage = HomeBlocks::shown(null, $site['published'] ?? []);
        $pages = [];
        foreach ($items as $key => $item) {
            if (str_starts_with($key, ShopContent::PAGE_PREFIX)) {
                $pages[] = ['slug' => substr($key, strlen(ShopContent::PAGE_PREFIX)), ...$this->part($item)];
            }
        }
        $google = PlacePages::states(array_map(static fn (array $page): array => [...($page['draft'] ?? $page['published'] ?? []), 'slug' => $page['slug']], $pages));
        foreach ($pages as $index => $page) {
            $pages[$index]['google'] = $google[$page['slug']] ?? null;
        }
        $current = $site['draft'] ?? $site['published'] ?? ContentDefaults::site();
        $contact = is_array($current['contact'] ?? null) ? $current['contact'] : [];
        $menuItem = $items[ShopContent::MENU] ?? null;
        $tree = $menuItem?->draft['roots'] ?? $menuItem?->published['roots'] ?? null;
        $roots = is_array($tree) ? array_values(array_filter($tree, 'is_array')) : ContentDefaults::menuRoots();

        return [
            'site' => $site,
            'home' => $home,
            'menu' => $this->part($menuItem),
            // Shop categories the tree does not place yet ("Nog niet ingedeeld" in the menu editor).
            'unplaced' => $this->unplaced->of($roots),
            'pages' => $pages,
            'images' => $this->images->list(),
            'notice_colors' => ContentDefaults::noticeColors(),
            'groups' => ContentDefaults::groups(),
            'defaults' => [
                'site' => ContentDefaults::site(),
                'home' => $startPage,
                'menu' => ['roots' => ContentDefaults::menuRoots()],
                'place_template' => ContentDefaults::placeTemplate(),
                'about_body' => ContentDefaults::aboutBody(),
                'legal' => ContentDefaults::legal($contact),
            ],
            'assets' => ContentDefaults::assets(),
            'limits' => ['pages' => ContentSanitizer::MAX_PAGES, 'images' => ShopImages::MAX_IMAGES, 'image_bytes' => ShopImages::MAX_BYTES],
        ];
    }

    /**
     * @return array{draft: array<string, mixed>|null, published: array<string, mixed>|null, has_draft: bool, can_revert: bool, is_default: bool, updated_at: string|null, published_at: string|null}
     */
    private function part(?ShopContentItem $item): array
    {
        return [
            'draft' => $item?->draft,
            'published' => $item?->published,
            'has_draft' => $item?->draft !== null,
            'can_revert' => $item?->previous !== null,
            'is_default' => $item?->published === null,
            'updated_at' => $item?->updated_at?->utc()->toIso8601String(),
            'published_at' => $item?->published_at?->utc()->toIso8601String(),
        ];
    }
}
