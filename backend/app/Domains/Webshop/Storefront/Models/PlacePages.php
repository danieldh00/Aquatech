<?php

namespace App\Domains\Webshop\Storefront\Models;

use App\Domains\Webshop\Content\BlockSanitizer;
use App\Domains\Webshop\Content\ContentSanitizer;

/**
 * The place pages /beregening/<place>/ and their overview (ADR 0178): one template, filled in per place. In the template
 * `{plaats}` becomes the name of the place and the block "Eigen tekst van de plaats" becomes the own blocks of the place, so
 * a change of the template reaches every place.
 *
 * Many pages that only differ in the name are doorway pages for a search engine. A place is therefore only offered to search
 * engines with enough text of its own that does not stand on another place page; until then it has noindex and is not
 * in the sitemap.
 *
 * @phpstan-import-type Input from CmsPageModel
 */
final class PlacePages
{
    /** The address of the overview; the places stand below it. */
    public const string PATH = 'beregening/';

    public const string OVERVIEW_TITLE = 'Beregening per plaats';

    /** What the template writes where the name of the place comes. */
    public const string NAME = '{plaats}';

    /** The least number of own words of a place that search engines may show. */
    public const int MIN_OWN_WORDS = 80;

    /** Texts are compared by every row of this many words. */
    private const int ROW = 5;

    /** Fields with HTML, where the name of the place is escaped. */
    private const array HTML_FIELDS = ['html', 'answer'];

    /**
     * The page of a place, or in the page editor (`editing`) the same with the own blocks apart from the template.
     *
     * @param  array<string, mixed>  $place  The place: its name as title, and its own blocks.
     * @param  Input  $input  The page inputs.
     * @return array<string, mixed>
     */
    public static function page(array $place, array $input): array
    {
        $name = JsValue::string($place['title'] ?? null);
        $template = self::filled($input['content']['placeTemplate'], $name);
        $editing = $input['editing'] ?? false;
        $before = [];
        $after = [];
        $found = false;
        foreach (BlockModels::visible(ShopKnowledge::listOf($template['blocks'] ?? null)) as $block) {
            if (($block['type'] ?? null) === BlockSanitizer::PLACE_TEXT) {
                $found = true;
            } elseif ($found) {
                $after[] = $block;
            } else {
                $before[] = $block;
            }
        }
        // The blocks of the template are not edited here, so they are drawn as in the shop.
        $frame = [...$input, 'editing' => false];
        $before = BlockModels::of($before, $frame);
        $own = BlockModels::of(BlockModels::visible(ShopKnowledge::listOf($place['blocks'] ?? null), $editing), $input);
        [$models, $titleInHero] = BlockModels::withTitle([...$before, ...$own, ...BlockModels::of($after, $frame)], true);
        $start = count($before);
        $length = count($own);
        $top = array_slice($models, 0, $start);
        if ($editing && $own === []) {
            $top[] = ['type' => 'empty', 'of' => BlockSanitizer::PLACE_TEXT, 'note' => 'Hier komt de eigen tekst van '.$name.'. Voeg een blok Tekst toe.'];
        }
        $listed = isset(array_column(self::listed($input['content']['pages']), null, 'slug')[JsValue::string($place['slug'] ?? null)]);

        return self::model($place, $template, $input, $listed ? ShopLayout::pagePath($place) : null, $models, [
            'place' => $name, 'before' => $top, 'blocks' => array_slice($models, $start, $length), 'after' => array_slice($models, $start + $length), ...($titleInHero ? ['titleInHero' => true] : []),
        ]);
    }

    /**
     * The template itself in the page editor: `{plaats}` stays as it is, because the texts are typed on the page.
     *
     * @param  array<string, mixed>  $template
     * @param  Input  $input
     * @return array<string, mixed>
     */
    public static function template(array $template, array $input): array
    {
        [$models, $titleInHero] = BlockModels::withTitle(BlockModels::of(ShopKnowledge::listOf($template['blocks'] ?? null), $input), true);

        return self::model([], $template, $input, null, $models, ['place' => self::NAME, 'template' => true, 'before' => [], 'blocks' => $models, 'after' => [], ...($titleInHero ? ['titleInHero' => true] : [])]);
    }

    /**
     * The overview of all places, or null while there is none.
     *
     * @param  Input  $input
     * @return array<string, mixed>|null
     */
    public static function overview(array $input): ?array
    {
        $places = self::places($input['content']['pages']);
        if ($places === []) {
            return null;
        }
        usort($places, static fn (array $left, array $right): int => JsValue::compare(JsValue::string($left['title'] ?? null), JsValue::string($right['title'] ?? null)));
        $path = self::listed($places) === [] ? null : self::PATH;

        return [
            ...CmsPageModel::base($input, '../', self::OVERVIEW_TITLE.' – '.ShopLayout::SHOP_NAME, 'Kies je plaats en lees meer over beregening bij jou in de buurt.', $path, [], []),
            'page' => ['kind' => 'place-index', 'title' => self::OVERVIEW_TITLE, 'places' => array_map(static fn (array $place): array => ['path' => ShopLayout::pagePath($place), 'title' => $place['title'] ?? null], $places)],
        ];
    }

    /**
     * The places that search engines may show.
     *
     * @param  list<array<string, mixed>>  $pages
     * @return list<array<string, mixed>>
     */
    public static function listed(array $pages): array
    {
        $states = self::states($pages);

        return array_values(array_filter($pages, static fn (array $page): bool => ($states[JsValue::string($page['slug'] ?? null)] ?? '') === 'ok'));
    }

    /**
     * Per place whether search engines may show it: `ok`, `short` (too little text of its own) or `same` (at least half of
     * its text also stands on another place page).
     *
     * @param  list<array<string, mixed>>  $pages  Pages of any kind.
     * @return array<string, 'ok'|'short'|'same'>
     */
    public static function states(array $pages): array
    {
        $rows = [];
        $seen = [];
        $states = [];
        foreach (self::places($pages) as $place) {
            $slug = JsValue::string($place['slug'] ?? null);
            $words = self::ownWords($place);
            $states[$slug] = count($words) < self::MIN_OWN_WORDS ? 'short' : 'ok';
            $rows[$slug] = [];
            for ($index = 0; $index + self::ROW <= count($words); $index++) {
                $rows[$slug][implode(' ', array_slice($words, $index, self::ROW))] = true;
            }
            foreach (array_keys($rows[$slug]) as $row) {
                $seen[$row] = ($seen[$row] ?? 0) + 1;
            }
        }
        foreach ($rows as $slug => $own) {
            $shared = count(array_filter(array_keys($own), static fn (int|string $row): bool => $seen[$row] > 1));
            if ($states[$slug] === 'ok' && $shared * 2 >= count($own)) {
                $states[$slug] = 'same';
            }
        }

        return $states;
    }

    /**
     * The words that visitors read in the own blocks of a place, with its name as `plaats` so that a text with only another
     * name in it is the same text.
     *
     * @param  array<string, mixed>  $place
     * @return list<string>
     */
    private static function ownWords(array $place): array
    {
        $text = html_entity_decode((string) preg_replace('/<[^>]*>/', ' ', ShopKnowledge::htmlOf($place)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $name = mb_strtolower(JsValue::string($place['title'] ?? null));
        $text = mb_strtolower($text);
        preg_match_all('/[\p{L}\p{N}]+/u', $name === '' ? $text : str_replace($name, ' plaats ', $text), $match);

        return $match[0];
    }

    /**
     * @param  list<array<string, mixed>>  $pages
     * @return list<array<string, mixed>>
     */
    private static function places(array $pages): array
    {
        return array_values(array_filter($pages, static fn (array $page): bool => ShopKnowledge::typeOf($page) === ContentSanitizer::PLACE));
    }

    /**
     * The template with the name of the place filled in, in every text of the page and its blocks.
     *
     * @param  array<string, mixed>  $template
     * @return array<string, mixed>
     */
    private static function filled(array $template, string $name): array
    {
        array_walk_recursive($template, static function (mixed &$value, int|string $key) use ($name): void {
            if (is_string($value)) {
                $value = str_replace(self::NAME, in_array($key, self::HTML_FIELDS, true) ? ShopLegalPages::escape($name) : $name, $value);
            }
        });

        return $template;
    }

    /**
     * What a place page and the template share: the head, the title, the introduction and the linked products.
     *
     * @param  array<string, mixed>  $place  Its own texts for search engines go before those of the template.
     * @param  array<string, mixed>  $template
     * @param  Input  $input
     * @param  list<array<string, mixed>>  $models  All blocks of the page.
     * @param  array<string, mixed>  $parts
     * @return array<string, mixed>
     */
    private static function model(array $place, array $template, array $input, ?string $path, array $models, array $parts): array
    {
        $cards = BlockModels::cardsOf(ShopKnowledge::linkedProducts($template, $input['catalogue']), $input['shop']);
        $title = JsValue::string($template['title'] ?? null);
        $intro = JsValue::text($template['intro'] ?? null);
        $description = '';
        foreach ([$place['description'] ?? null, $template['description'] ?? null, $intro, $title.' bij '.ShopLayout::SHOP_NAME.'.'] as $text) {
            $description = $description !== '' ? $description : JsValue::text($text);
        }

        return [
            ...CmsPageModel::base($input, '../../', CmsPageModel::titleOf($place['seoTitle'] ?? null, CmsPageModel::titleOf($template['seoTitle'] ?? null, $title.' – '.ShopLayout::SHOP_NAME)), $description, $path, [], $models, $cards !== []),
            'page' => ['kind' => 'place', 'title' => $title, 'intro' => $intro, ...$parts, 'products' => $cards, 'reads' => []],
        ];
    }
}
