<?php

namespace App\Domains\Webshop\Storefront\Models;

use App\Domains\Webshop\Content\ContentDefaults;
use App\Domains\Webshop\Content\ContentRefused;
use App\Domains\Webshop\Content\ContentSanitizer;
use App\Domains\Webshop\Content\HomeBlocks;
use App\Domains\Webshop\Content\ShopContent;

/**
 * The published shop content as the shop pages read it (Melding: TAK-0183): the blocks of the header and footer, the
 * pages and the menu tree, cleaned again and filled with the defaults where nothing is published. A port of contentFrom
 * in hub/backend/src/webshop/api-shop-content.js over the same source (ShopContent::forShop, the answer the old
 * storefront read from the API): site null = the default blocks, menu null = the default tree as it is, and a page that
 * does not pass the cleaning rules is left out. The start page (`home`) without a stored version is made of the old sections
 * in the site blocks (HomeBlocks).
 *
 * The template of the place pages (ADR 0178) is always in `placeTemplate`, stored or default. It is only among the pages
 * when there are places: there it stands for the overview of places.
 *
 * @phpstan-type Content array{site: array<mixed>, home: array{seoTitle: string, description: string, blocks: list<array<string, mixed>>}, pages: list<array<string, mixed>>, placeTemplate: array<string, mixed>, tree: list<array<string, mixed>>}
 */
final class ShopPublicContent
{
    public function __construct(private readonly ShopContent $content) {}

    /**
     * The published content.
     *
     * @return Content
     */
    public function published(): array
    {
        return self::from($this->content->forShop());
    }

    /**
     * The concept content for a preview (ShopPreview): each part's draft before its published version.
     *
     * @return Content
     */
    public function preview(): array
    {
        return self::from($this->content->forShop(true));
    }

    /**
     * The content from the shape ShopContent::forShop gives.
     *
     * @param  array<string, mixed>  $data  { site, home, menu, pages } (site, home and menu null without a published version).
     * @return Content
     */
    public static function from(array $data): array
    {
        $site = is_array($data['site'] ?? null) ? ContentSanitizer::site($data['site']) : ContentDefaults::site();
        $menu = $data['menu'] ?? null;
        $tree = is_array($menu) ? ContentSanitizer::tree(is_array($menu['roots'] ?? null) ? $menu['roots'] : null) : ContentDefaults::menuRoots();
        $pages = [];
        foreach (is_array($data['pages'] ?? null) ? $data['pages'] : [] as $page) {
            if (! is_array($page) || ! is_string($page['slug'] ?? null)) {
                continue;
            }
            try {
                $pages[] = ContentSanitizer::page($page['slug'], $page);
            } catch (ContentRefused) {
                // A page that no longer passes the rules is not shown (as in the old storefront).
            }
        }

        $template = null;
        $hasPlaces = false;
        $shown = [];
        foreach ($pages as $page) {
            if ($page['type'] === ContentSanitizer::PLACE_TEMPLATE) {
                $template = $page;

                continue;
            }
            $hasPlaces = $hasPlaces || $page['type'] === ContentSanitizer::PLACE;
            $shown[] = $page;
        }
        $template ??= ContentSanitizer::page(ContentSanitizer::TEMPLATE_SLUG, ContentDefaults::placeTemplate());

        /** @var list<array<string, mixed>> $tree */
        return [
            'site' => $site, 'home' => HomeBlocks::shown($data['home'] ?? null, $site), 'pages' => [...$shown, ...($hasPlaces ? [$template] : [])],
            'placeTemplate' => $template, 'tree' => $tree,
        ];
    }
}
