<?php

namespace App\Domains\Webshop\Http\Content;

use App\Domains\Webshop\Content\ContentDefaults;
use App\Domains\Webshop\Content\ContentSanitizer;
use App\Domains\Webshop\Content\ShopContent;
use App\Domains\Webshop\Content\ShopContentItem;
use App\Domains\Webshop\Content\ShopImages;

/**
 * The whole state of the webshop content for Beheer > Webshop-inhoud (ADR 0138): blocks, menu tree and pages with
 * draft and published version, the pictures and what the editor needs (defaults, colours, groups, shop files).
 */
final class ShopContentView
{
    public function __construct(private readonly ShopContent $content, private readonly ShopImages $images) {}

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
        $pages = [];
        foreach ($items as $key => $item) {
            if (str_starts_with($key, ShopContent::PAGE_PREFIX)) {
                $pages[] = ['slug' => substr($key, strlen(ShopContent::PAGE_PREFIX)), ...$this->part($item)];
            }
        }
        $current = $site['draft'] ?? $site['published'] ?? ContentDefaults::site();
        $contact = is_array($current['contact'] ?? null) ? $current['contact'] : [];

        return [
            'site' => $site,
            'menu' => $this->part($items[ShopContent::MENU] ?? null),
            'pages' => $pages,
            'images' => $this->images->list(),
            'notice_colors' => ContentDefaults::noticeColors(),
            'groups' => ContentDefaults::groups(),
            'defaults' => [
                'site' => ContentDefaults::site(),
                'menu' => ['roots' => ContentDefaults::menuRoots()],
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
