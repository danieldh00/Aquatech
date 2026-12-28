<?php

namespace App\Domains\Webshop\Storefront\Models;

use App\Domains\Webshop\Content\BlockSanitizer;
use App\Domains\Webshop\Content\ContentDefaults;

/**
 * What the shop draws for each block of a page (ADR 0177): the same blocks on the start page, the pages from Beheer, the
 * knowledge base and the landing pages. Products, main categories and picture variants are resolved here; paths of
 * images and links are root-less, the Vue page adds its relative root.
 *
 * A block without anything to show (no products found, planner off) is left out, and so is a block that is hidden on pc
 * and on the phone. For the page editor (`editing` in the input) every block stays in its place: one without anything
 * to show becomes `{type: 'empty', of, note}`.
 *
 * @phpstan-import-type Flags from ShopPageState
 *
 * @phpstan-type BlockInput array{shop: Flags, catalogue: array<string, mixed>, plannerOn: bool, version: string, editing?: bool}
 */
final class BlockModels
{
    /** Why the editor shows nothing for a block that is filled in. */
    private const array NOTES = [
        'products' => 'Geen artikelen gevonden. Kies artikelen of een andere categorie.',
        'assortment' => 'De hoofdgroepen verschijnen zodra er artikelen in de webshop staan.',
        'planner' => 'De planner staat uit (Beheer > Modules). Dit blok is daarom niet te zien in de webshop.',
        BlockSanitizer::PLACE_TEXT => 'Hier komt de eigen tekst van elke plaats.',
        'popular' => 'Er zijn nog geen populaire artikelen. Dit blok is daarom niet te zien in de webshop.',
    ];

    /**
     * The blocks that visitors can see: without the ones hidden on pc and on the phone. The editor keeps them all.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return list<array<string, mixed>>
     */
    public static function visible(array $blocks, bool $editing = false): array
    {
        if ($editing) {
            return $blocks;
        }

        return array_values(array_filter($blocks, self::isVisible(...)));
    }

    /**
     * Whether visitors see the block on pc or on the phone.
     *
     * @param  array<string, mixed>  $block  A block or its model.
     */
    private static function isVisible(array $block): bool
    {
        $look = self::map($block['look'] ?? null);

        return ($look['pc'] ?? true) !== false || ($look['phone'] ?? true) !== false;
    }

    /**
     * The models of the blocks, in order.
     *
     * @param  list<array<string, mixed>>  $blocks  The visible blocks (visible()).
     * @param  BlockInput  $input
     * @return list<array<string, mixed>>
     */
    public static function of(array $blocks, array $input): array
    {
        $models = [];
        $editing = $input['editing'] ?? false;
        foreach ($blocks as $block) {
            $type = JsValue::string($block['type'] ?? null);
            if ($type === 'empty') {
                $models[] = $block;

                continue;
            }
            $model = self::model($type, $block, $input);
            if ($model === null && ! $editing) {
                continue;
            }
            $look = self::map($block['look'] ?? null);
            $models[] = [
                ...($model === null ? ['type' => 'empty', 'of' => $type, 'note' => self::NOTES[$type] ?? ''] : ['type' => $type, ...$model]),
                ...($look === [] ? [] : ['look' => $look]),
            ];
        }

        return $models;
    }

    /**
     * Makes the first big heading (block `hero` with a title) the title of the page (h1). On a page with a title of its
     * own only a hero at the very top takes over that title; the start page has no other title.
     *
     * @param  list<array<string, mixed>>  $models
     * @return array{0: list<array<string, mixed>>, 1: bool} The models and whether a hero is the title of the page.
     */
    public static function withTitle(array $models, bool $ownTitle): array
    {
        foreach ($models as $index => $model) {
            // Only the editor still has blocks that are hidden everywhere; the shop skips them, so they never hold the title.
            // Empty space above a hero is no content: the hero still is the top of the page.
            if (! self::isVisible($model) || ($model['type'] ?? null) === 'space') {
                continue;
            }
            if (($model['type'] ?? null) === 'hero' && JsValue::truthy($model['title'] ?? null)) {
                $models[$index]['main'] = true;

                return [$models, true];
            }
            if ($ownTitle) {
                break;
            }
        }

        return [$models, false];
    }

    /**
     * Which scripts the cards in the blocks need.
     *
     * @param  list<array<string, mixed>>  $models
     * @return array{cards: bool, subItems: bool} Whether there are product cards, and whether one has subartikelen.
     */
    public static function cards(array $models): array
    {
        $found = ['cards' => false, 'subItems' => false];
        foreach ($models as $model) {
            foreach (['cards', 'best', 'featured'] as $list) {
                foreach (ShopKnowledge::listOf($model[$list] ?? null) as $card) {
                    $found = ['cards' => true, 'subItems' => $found['subItems'] || JsValue::truthy($card['subItems'] ?? null)];
                }
            }
        }

        return $found;
    }

    /**
     * Whether one of the blocks reads products from the catalogue; a new kind that does so goes in this list.
     *
     * @param  list<array<string, mixed>>  $blocks
     */
    public static function showProducts(array $blocks): bool
    {
        return array_any($blocks, static fn (array $block): bool => in_array($block['type'] ?? null, ['products', 'assortment', 'popular', 'product-columns', 'business'], true));
    }

    /**
     * The fields of one block; null when there is nothing to show.
     *
     * @param  array<string, mixed>  $block
     * @param  BlockInput  $input
     * @return array<string, mixed>|null
     */
    private static function model(string $type, array $block, array $input): ?array
    {
        $version = $input['version'];
        $items = ShopKnowledge::listOf($block['items'] ?? null);
        $text = static fn (string $field): string => JsValue::text($block[$field] ?? null);

        return match ($type) {
            'text' => ['html' => $block['html'] ?? null],
            'image' => ['src' => ShopImages::path($block['image'] ?? null, $version), 'alt' => $block['alt'] ?? null, 'link' => $text('link'), 'caption' => $text('caption')],
            'products' => self::products($block, $input),
            'faq' => ['title' => $text('title'), 'items' => array_map(self::question(...), $items)],
            'cta' => ['title' => $text('title'), 'text' => $text('text'), 'link' => $text('link'), 'button' => $text('button')],
            'split' => ['title' => $text('title'), 'text' => $text('text'), 'button' => $text('button'), 'link' => $text('link'), 'image' => ShopImages::picture($block['image'] ?? null, $version), 'side' => $text('side')],
            'columns' => ['items' => array_map(static fn (array $item): array => ['title' => JsValue::text($item['title'] ?? null), 'text' => JsValue::text($item['text'] ?? null)], $items)],
            'space' => ['size' => $text('size')],
            'hero' => self::hero($block, $input),
            'assortment' => self::assortment($block, $input['catalogue']),
            'planner' => $input['plannerOn'] ? [] : null,
            'popular' => self::popular($input),
            'banners' => $items === [] ? null : ['items' => array_map(static fn (array $item): array => ['href' => JsValue::text($item['link'] ?? null), 'image' => ShopImages::picture($item['image'] ?? null, $version), 'title' => JsValue::text($item['title'] ?? null), 'button' => JsValue::text($item['button'] ?? null)], $items)],
            'product-columns' => $items === [] ? null : ['items' => self::productColumns($items, $input)],
            'benefits' => $items === [] ? null : ['items' => array_map(static fn (array $item): array => ['image' => JsValue::truthy($item['image'] ?? null) ? ShopImages::path($item['image'], $version) : '', 'title' => $item['title'] ?? null, 'text' => $item['text'] ?? null], $items)],
            'brands' => $items === [] ? null : ['title' => $text('title'), 'items' => array_map(static fn (array $item): array => ['image' => ShopImages::path($item['image'] ?? null, $version), 'name' => $item['name'] ?? null], $items)],
            'quote' => self::quote($text('text')),
            'business' => self::business($block, $input),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  BlockInput  $input
     * @return array<string, mixed>|null
     */
    private static function products(array $block, array $input): ?array
    {
        $products = ShopKnowledge::productsOfBlock($block, $input['catalogue']);

        return $products === [] ? null : ['title' => JsValue::text($block['title'] ?? null), 'cards' => self::cardsOf($products, $input['shop'])];
    }

    /**
     * A question with its answer in paragraphs and lines.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private static function question(array $item): array
    {
        return [
            ...(JsValue::text($item['topic'] ?? null) !== '' ? ['topic' => JsValue::text($item['topic'])] : []),
            'question' => $item['question'] ?? null,
            'paragraphs' => array_map(static fn (mixed $part): array => explode("\n", (string) $part), (array) preg_split('/\n{2,}/', JsValue::string($item['answer'] ?? null))),
        ];
    }

    /**
     * The big heading with a photo. Without a button text (and with a title) the button goes to the first main category.
     *
     * @param  array<string, mixed>  $block
     * @param  BlockInput  $input
     * @return array<string, mixed>
     */
    private static function hero(array $block, array $input): array
    {
        $first = ShopKnowledge::listOf($input['catalogue']['groups'] ?? null)[0] ?? null;
        $button = JsValue::text($block['button'] ?? null);
        if ($button === '' && $first !== null && JsValue::truthy($block['title'] ?? null)) {
            $button = 'Bekijk '.JsValue::lower(JsValue::string($first['name'] ?? null));
        }

        return [
            'image' => ShopImages::picture($block['image'] ?? null, $input['version']),
            'defaultImage' => ($block['image'] ?? null) === (self::map(ContentDefaults::site()['hero'] ?? null)['image'] ?? null),
            'title' => JsValue::text($block['title'] ?? null),
            'text' => JsValue::text($block['text'] ?? null),
            'button' => $button,
            'href' => self::linkOf($block['link'] ?? null, $first !== null ? 'groep/'.JsValue::string($first['slug'] ?? null).'/' : ''),
        ];
    }

    /**
     * The strip with the main categories, each with the picture of one of its products.
     *
     * @param  array<string, mixed>  $block
     * @param  array<string, mixed>  $catalogue
     * @return array<string, mixed>|null
     */
    private static function assortment(array $block, array $catalogue): ?array
    {
        $products = ShopKnowledge::listOf($catalogue['products'] ?? null);
        if ($products === []) {
            return null;
        }

        return [
            'title' => JsValue::text($block['title'] ?? null),
            'text' => JsValue::text($block['text'] ?? null),
            'tiles' => array_map(static function (array $group) use ($products): array {
                $showcase = self::showcase($group, $products);

                return ['slug' => $group['slug'] ?? null, 'name' => $group['name'] ?? null, 'image' => $showcase !== null ? JsValue::string($showcase['image'] ?? null) : ''];
            }, ShopKnowledge::listOf($catalogue['groups'] ?? null)),
        ];
    }

    /**
     * The best sellers and the popular products: in tabs, or only the popular ones.
     *
     * @param  BlockInput  $input
     * @return array<string, mixed>|null
     */
    private static function popular(array $input): ?array
    {
        $best = ShopKnowledge::listOf($input['catalogue']['bestsellers'] ?? null);
        $featured = ShopKnowledge::listOf($input['catalogue']['featured'] ?? null);
        if ($featured === []) {
            return null;
        }

        return ['mode' => $best !== [] ? 'tabs' : 'single', 'best' => self::cardsOf($best, $input['shop']), 'featured' => self::cardsOf($featured, $input['shop'])];
    }

    /**
     * Columns with a few products each: the chosen codes, or the first three with a picture of a main category.
     *
     * @param  list<array<string, mixed>>  $columns
     * @param  BlockInput  $input
     * @return list<array<string, mixed>>
     */
    private static function productColumns(array $columns, array $input): array
    {
        $byCode = ShopKnowledge::byCode($input['catalogue']);
        $products = ShopKnowledge::listOf($input['catalogue']['products'] ?? null);
        $groups = array_column(ShopKnowledge::listOf($input['catalogue']['groups'] ?? null), 'slug');

        return array_map(static function (array $column) use ($byCode, $products, $groups, $input): array {
            $group = in_array($column['group'] ?? null, $groups, true) ? $column['group'] : '';
            $codes = is_array($column['codes'] ?? null) ? $column['codes'] : [];
            if ($codes !== []) {
                $items = array_filter(array_map(static fn (mixed $code): ?array => $byCode[JsValue::string($code)] ?? null, array_values($codes)), static fn (?array $product): bool => $product !== null && JsValue::truthy($product['image'] ?? null));
            } else {
                $items = $group === '' ? [] : array_slice(array_filter($products, static fn (array $product): bool => ($product['groupSlug'] ?? null) === $group && JsValue::truthy($product['image'] ?? null)), 0, 3);
            }

            return ['title' => $column['title'] ?? null, 'group' => $group, 'rows' => array_map(static fn (array $product): array => ShopCards::pickItem($product, $input['shop']['business']), array_values($items))];
        }, $columns);
    }

    /**
     * The quote with its last word apart (the shop gives that one a colour).
     *
     * @return array{head: string, last: string}|null
     */
    private static function quote(string $text): ?array
    {
        if ($text === '') {
            return null;
        }
        // ''.split(/\s+/) gives one empty word: a quote of only spaces still makes the block.
        $words = JsValue::words(JsValue::trim($text)) ?: [''];
        $last = count($words) > 1 ? (string) array_pop($words) : '';

        return ['head' => implode(' ', $words), 'last' => $last];
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  BlockInput  $input
     * @return array<string, mixed>
     */
    private static function business(array $block, array $input): array
    {
        return [
            'image' => ShopImages::picture($block['image'] ?? null, $input['version']),
            'title' => $block['title'] ?? null,
            'text' => JsValue::text($block['text'] ?? null),
            'button' => JsValue::text($block['button'] ?? null),
            'href' => self::linkOf($block['link'] ?? null, 'registreren/'),
            'form' => JsValue::truthy($block['form'] ?? null) && $input['shop']['businessForm'] ? ['sent' => $input['shop']['businessSent']] : null,
        ];
    }

    /**
     * The cards of products (no packagings: the old pages passed none either).
     *
     * @param  list<array<string, mixed>>  $products
     * @param  Flags  $shop
     * @return list<array<string, mixed>>
     */
    public static function cardsOf(array $products, array $shop): array
    {
        return array_map(static fn (array $product): array => ShopCards::listCard($product, $shop), $products);
    }

    /**
     * The first product with a picture of a main category, preferably in stock (groupShowcase).
     *
     * @param  array<string, mixed>  $group
     * @param  list<array<string, mixed>>  $products
     * @return array<string, mixed>|null
     */
    private static function showcase(array $group, array $products): ?array
    {
        $own = array_values(array_filter($products, static fn (array $product): bool => ($product['groupSlug'] ?? null) === ($group['slug'] ?? null) && JsValue::truthy($product['image'] ?? null)));
        foreach ($own as $product) {
            if (JsValue::truthy($product['inStock'] ?? null)) {
                return $product;
            }
        }

        return $own[0] ?? null;
    }

    /** The address of a button from Beheer, or the fallback (linkOf). */
    private static function linkOf(mixed $link, string $fallback): string
    {
        return JsValue::truthy($link) ? JsValue::string($link) : $fallback;
    }

    /**
     * An object of the content (anything else counts as empty).
     *
     * @return array<string, mixed>
     */
    private static function map(mixed $value): array
    {
        /** @var array<string, mixed> */
        return is_array($value) ? $value : [];
    }
}
