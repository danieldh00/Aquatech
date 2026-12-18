<?php

namespace App\Domains\Webshop\Content;

use Normalizer;

/**
 * Cleans every piece of webshop content before it is stored (ADR 0138), the same rules as the old app
 * (hub/backend/src/webshop/shop-content.js and page-blocks.js): the blocks of the start page, the menu tree, a page with
 * its blocks and the HTML of a text block (whitelist). The shop cleans again when it reads, so stored content is never
 * the only defence.
 */
final class ContentSanitizer
{
    public const int MAX_HTML = 100_000;

    public const int MAX_PAGES = 300;

    public const int MAX_TREE_NODES = 600;

    public const int MAX_TREE_DEPTH = 6;

    public const int MAX_BLOCKS = 40;

    private const int MAX_FAQ_ITEMS = 40;

    private const int MAX_PRODUCTS = 12;

    private const int MIN_PRODUCTS = 3;

    private const int MAX_HTML_DEPTH = 20;

    /** Heading of the removed sale column; stored columns with it are dropped. */
    private const string RETIRED_COLUMN_TITLE = 'Uitverkoop';

    private const string MEDIA_REF = '/^media:[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    /** Elements that stay in a page; others go (their text stays). */
    private const array ALLOWED_TAGS = ['p', 'h2', 'h3', 'ul', 'ol', 'li', 'strong', 'em', 'br', 'blockquote', 'a', 'img'];

    /** Other elements that become an allowed one. */
    private const array TAG_ALIASES = ['b' => 'strong', 'i' => 'em', 'h1' => 'h2', 'h4' => 'h3', 'h5' => 'h3', 'h6' => 'h3', 'div' => 'p'];

    /** Elements whose content goes too. */
    private const array BLOCKED_TAGS = ['script', 'style', 'iframe', 'object', 'embed', 'noscript', 'template', 'svg', 'math', 'textarea', 'select', 'head', 'title'];

    private const array ENTITIES = ['amp' => '&', 'lt' => '<', 'gt' => '>', 'quot' => '"', 'apos' => "'", 'nbsp' => ' ', '#39' => "'", '#x27' => "'", '#160' => ' '];

    private const array BLOCK_TYPES = ['text', 'image', 'products', 'faq', 'cta'];

    /** Page types: fixed information page, knowledge base article, landing page. */
    public const array PAGE_TYPES = ['informatie', 'artikel', 'landing'];

    /** Knowledge base rubrieken of an article. */
    public const array RUBRIEKEN = ['installatiegidsen', 'tips', 'blog'];

    /** Footer columns a page can be listed in. */
    public const array FOOTER_COLUMNS = ['niet', 'kennisbank', 'klantenservice', 'account', 'over-ons'];

    // ---------- Small values ----------

    /** Text without control characters, trimmed and cut to `$max` characters; `$fallback` when it is no text. */
    public static function text(mixed $value, int $max, string $fallback = ''): string
    {
        if (! is_string($value)) {
            return $fallback;
        }

        return mb_substr(trim((string) preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', self::utf8($value))), 0, $max);
    }

    /** A picture reference: a shop file (`asset:<name>`) or an uploaded picture (`media:<id>`); `$fallback` otherwise. */
    public static function imageRef(mixed $value, string $fallback): string
    {
        if (! is_string($value)) {
            return $fallback;
        }
        if (preg_match(self::MEDIA_REF, $value) === 1) {
            return $value;
        }
        if (preg_match('/^asset:([\w.-]+)$/', $value, $match) === 1 && ContentDefaults::isAsset($match[1])) {
            return $value;
        }

        return $fallback;
    }

    /** A button link: empty (the default), an http(s) address or a path inside the shop. */
    public static function link(mixed $value): string
    {
        $link = self::text($value, 300);
        if (preg_match('/^https?:\/\/[^\s"\'<>]+$/i', $link) === 1) {
            return $link;
        }

        return preg_match('/^[a-z0-9][a-z0-9\/_-]*\/?$/', $link) === 1 ? $link : '';
    }

    /**
     * Article codes from a list or a text with commas: upper case, valid characters, unique, at most `$max`.
     *
     * @return list<string>
     */
    public static function codes(mixed $value, int $max = 6): array
    {
        $list = is_array($value) ? $value : (is_string($value) ? preg_split('/[,;\n]+/', $value) : []);
        $codes = [];
        foreach (is_array($list) ? $list : [] as $code) {
            $clean = mb_strtoupper(self::text(is_scalar($code) ? (string) $code : '', 40));
            if (preg_match('/^[A-Z0-9][A-Z0-9 ._\-\/+]*$/', $clean) === 1 && ! in_array($clean, $codes, true)) {
                $codes[] = $clean;
            }
        }

        return array_slice($codes, 0, $max);
    }

    /** A short text for search engines: without tags and line breaks, at most `$max` characters. */
    public static function seoText(mixed $value, int $max): string
    {
        $text = is_string($value) ? self::utf8($value) : (is_scalar($value) ? (string) $value : '');
        $text = (string) preg_replace('/<[^>]*>/', ' ', $text);
        $text = (string) preg_replace('/[\x00-\x1F\x7F]/', ' ', $text);

        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $text)), 0, $max);
    }

    /** A URL-friendly name: small letters, digits and dashes, without accents (as slugify in the old shop). */
    public static function slugify(string $text): string
    {
        $text = self::utf8($text);
        if (class_exists(Normalizer::class)) {
            $normalized = Normalizer::normalize($text, Normalizer::FORM_D);
            $text = is_string($normalized) ? $normalized : $text;
        }
        $text = (string) preg_replace('/\p{Mn}/u', '', $text);
        $text = str_replace('&', ' en ', mb_strtolower($text));
        $text = trim((string) preg_replace('/[^a-z0-9]+/', '-', $text), '-');

        return rtrim(substr($text, 0, 80), '-');
    }

    // ---------- Blocks of the start page ----------

    /**
     * A valid set of blocks; missing fields come from `$base` (the defaults when not given).
     *
     * @param  array<array-key, mixed>|null  $base
     * @return array<string, mixed>
     */
    public static function site(mixed $input, ?array $base = null): array
    {
        $base ??= ContentDefaults::site();
        $given = is_array($input) ? $input : [];
        $section = static fn (string $name): array => is_array($given[$name] ?? null) ? $given[$name] : [];
        $baseOf = static fn (string $name): array => is_array($base[$name] ?? null) ? $base[$name] : [];
        $flag = static fn (mixed $value, mixed $fallback): bool => is_bool($value) ? $value : (bool) $fallback;
        $str = static fn (array $from, string $field): string => is_string($from[$field] ?? null) ? $from[$field] : '';
        $list = static fn (array $from): array => is_array($from['items'] ?? null) ? array_values($from['items']) : [];

        $notice = $section('notice');
        $hero = $section('hero');
        $banners = $section('banners');
        $columns = $section('columns');
        $quote = $section('quote');
        $benefits = $section('benefits');
        $brands = $section('brands');
        $business = $section('business');
        $contact = $section('contact');
        $footer = $section('footer');
        [$bNotice, $bHero, $bBanners, $bColumns, $bQuote, $bBenefits, $bBrands, $bBusiness, $bContact, $bFooter] = array_map($baseOf, ['notice', 'hero', 'banners', 'columns', 'quote', 'benefits', 'brands', 'business', 'contact', 'footer']);
        $colors = ContentDefaults::noticeColors();
        $groups = array_keys(ContentDefaults::groups());
        $email = self::text($contact['email'] ?? null, 120, $str($bContact, 'email'));

        return [
            'notice' => [
                'enabled' => $flag($notice['enabled'] ?? null, $bNotice['enabled'] ?? false),
                'color' => is_string($notice['color'] ?? null) && isset($colors[$notice['color']]) ? $notice['color'] : $str($bNotice, 'color'),
                'text' => self::text($notice['text'] ?? null, 300, $str($bNotice, 'text')),
            ],
            'hero' => [
                'image' => self::imageRef($hero['image'] ?? null, $str($bHero, 'image')),
                'title' => self::text($hero['title'] ?? null, 120, $str($bHero, 'title')),
                'text' => self::text($hero['text'] ?? null, 300, $str($bHero, 'text')),
                'button' => self::text($hero['button'] ?? null, 40, $str($bHero, 'button')),
                'link' => array_key_exists('link', $hero) ? self::link($hero['link']) : $str($bHero, 'link'),
            ],
            'banners' => [
                'enabled' => $flag($banners['enabled'] ?? null, $bBanners['enabled'] ?? false),
                'items' => self::items($banners, $list($bBanners), 4, static function (array $item): ?array {
                    $image = self::imageRef($item['image'] ?? null, '');

                    return $image === '' ? null : ['image' => $image, 'title' => self::text($item['title'] ?? null, 120), 'button' => self::text($item['button'] ?? null, 40), 'link' => self::link($item['link'] ?? null)];
                }),
            ],
            'columns' => [
                'enabled' => $flag($columns['enabled'] ?? null, $bColumns['enabled'] ?? false),
                'items' => self::items(self::withoutRetiredColumns($columns), $list($bColumns), 3, static function (array $item) use ($groups): ?array {
                    $title = self::text($item['title'] ?? null, 60);
                    $group = $item['group'] ?? null;

                    return $title === '' ? null : ['title' => $title, 'group' => is_string($group) && in_array($group, $groups, true) ? $group : '', 'codes' => self::codes($item['codes'] ?? null)];
                }),
            ],
            'quote' => [
                'enabled' => $flag($quote['enabled'] ?? null, $bQuote['enabled'] ?? false),
                'text' => self::text($quote['text'] ?? null, 200, $str($bQuote, 'text')),
            ],
            'benefits' => [
                'enabled' => $flag($benefits['enabled'] ?? null, $bBenefits['enabled'] ?? false),
                'items' => self::items($benefits, $list($bBenefits), 6, static function (array $item): ?array {
                    $title = self::text($item['title'] ?? null, 80);

                    return $title === '' ? null : ['image' => self::imageRef($item['image'] ?? null, ''), 'title' => $title, 'text' => self::text($item['text'] ?? null, 160)];
                }),
            ],
            'brands' => [
                'enabled' => $flag($brands['enabled'] ?? null, $bBrands['enabled'] ?? false),
                'title' => self::text($brands['title'] ?? null, 80, $str($bBrands, 'title')),
                'items' => self::items($brands, $list($bBrands), 16, static function (array $item): ?array {
                    $image = self::imageRef($item['image'] ?? null, '');

                    return $image === '' ? null : ['image' => $image, 'name' => self::text($item['name'] ?? null, 60)];
                }),
            ],
            'business' => [
                'enabled' => $flag($business['enabled'] ?? null, $bBusiness['enabled'] ?? false),
                'image' => ($business['image'] ?? null) === '' ? '' : self::imageRef($business['image'] ?? null, $str($bBusiness, 'image')),
                'title' => self::text($business['title'] ?? null, 120, $str($bBusiness, 'title')),
                'text' => self::text($business['text'] ?? null, 300, $str($bBusiness, 'text')),
                'button' => self::text($business['button'] ?? null, 40, $str($bBusiness, 'button')),
                'link' => array_key_exists('link', $business) ? self::link($business['link']) : $str($bBusiness, 'link'),
                'form' => $flag($business['form'] ?? null, $bBusiness['form'] ?? false),
            ],
            'contact' => [
                'phone' => (string) preg_replace('/[^0-9 +()-]/', '', self::text($contact['phone'] ?? null, 30, $str($bContact, 'phone'))),
                'email' => preg_match('/^[^\s@<>"\']+@[^\s@<>"\']+\.[^\s@<>"\']+$/', $email) === 1 ? $email : $str($bContact, 'email'),
                'kvk' => (string) preg_replace('/[^0-9A-Za-z .-]/', '', self::text($contact['kvk'] ?? null, 20, $str($bContact, 'kvk'))),
                'address' => self::text($contact['address'] ?? null, 120, $str($bContact, 'address')),
            ],
            'footer' => ['about' => self::text($footer['about'] ?? null, 300, $str($bFooter, 'about'))],
        ];
    }

    /**
     * The items of a block: without a list in the input the fallback stays, otherwise each item is cleaned (null = dropped).
     *
     * @param  array<array-key, mixed>  $section
     * @param  list<mixed>  $fallback
     * @param  callable(array<array-key, mixed>): ?array<string, mixed>  $clean
     * @return list<mixed>
     */
    private static function items(array $section, array $fallback, int $max, callable $clean): array
    {
        if (! is_array($section['items'] ?? null)) {
            return $fallback;
        }
        $items = [];
        foreach (array_slice(array_values($section['items']), 0, $max) as $item) {
            $cleaned = $clean(is_array($item) ? $item : []);
            if ($cleaned !== null) {
                $items[] = $cleaned;
            }
        }

        return $items;
    }

    /**
     * @param  array<array-key, mixed>  $columns
     * @return array<array-key, mixed>
     */
    private static function withoutRetiredColumns(array $columns): array
    {
        if (is_array($columns['items'] ?? null)) {
            $columns['items'] = array_values(array_filter($columns['items'], static fn (mixed $item): bool => ! (is_array($item) && self::text($item['title'] ?? null, 60) === self::RETIRED_COLUMN_TITLE)));
        }

        return $columns;
    }

    // ---------- Menu tree ----------

    /**
     * A valid menu tree: one head category per product group (missing groups come from `$base`), each category with
     * name, fixed slug (its address), intro, SEO texts, picture, hidden flag and the shop category names it matches.
     * `$strict` (saving) refuses a category without a name and a tree of more than 600 categories instead of cutting it.
     *
     * @param  list<array<array-key, mixed>>|null  $base
     * @return list<array<string, mixed>>
     *
     * @throws ContentRefused
     */
    public static function tree(mixed $input, ?array $base = null, bool $strict = false): array
    {
        $base ??= ContentDefaults::menuRoots();
        $given = is_array($input) ? array_values($input) : [];
        $state = ['used' => [], 'pending' => [], 'count' => 0];
        $roots = [];
        foreach (array_keys(ContentDefaults::groups()) as $group) {
            if ($group === ContentDefaults::OTHER_GROUP) {
                continue;
            }
            $givenRoot = self::findGroup($given, $group);
            $root = $givenRoot !== null ? self::node($givenRoot, 0, $strict, $state) : null;
            if ($root === null) {
                $baseRoot = self::findGroup($base, $group);
                $root = $baseRoot !== null ? self::node($baseRoot, 0, $strict, $state) : null;
            }
            if ($root !== null) {
                $roots[] = [...$root, 'group' => $group];
            }
        }
        if ($strict && $state['count'] > self::MAX_TREE_NODES) {
            throw ContentRefused::because('tree_too_large');
        }
        // Categories without a valid or free slug get one from their name, in the order they were met.
        $slugs = [];
        foreach ($state['pending'] as $marker => $name) {
            $stem = self::slugify($name);
            $stem = $stem === '' ? 'categorie' : $stem;
            $slug = substr($stem, 0, 60);
            for ($counter = 2; isset($state['used'][$slug]); $counter++) {
                $slug = substr($stem, 0, 60 - strlen((string) $counter) - 1).'-'.$counter;
            }
            $state['used'][$slug] = true;
            $slugs[$marker] = $slug;
        }

        return self::fillSlugs($roots, $slugs);
    }

    /**
     * @param  list<mixed>  $list
     * @return array<array-key, mixed>|null
     */
    private static function findGroup(array $list, string $group): ?array
    {
        foreach ($list as $entry) {
            if (is_array($entry) && ($entry['group'] ?? null) === $group) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * One category with its children, or null when it is dropped.
     *
     * @param  array{used: array<string, true>, pending: array<string, string>, count: int}  $state
     * @return array<string, mixed>|null
     *
     * @throws ContentRefused
     */
    private static function node(mixed $item, int $depth, bool $strict, array &$state): ?array
    {
        if (! is_array($item) || $depth > self::MAX_TREE_DEPTH) {
            return null;
        }
        $name = self::text($item['name'] ?? null, 80);
        if ($name === '' && $strict && $depth > 0) {
            throw ContentRefused::because('invalid_name');
        }
        if ($name === '') {
            return null;
        }
        if ($depth > 0) {
            $state['count']++;
        }
        $node = ['name' => $name, 'slug' => ''];
        $wanted = is_string($item['slug'] ?? null) ? trim($item['slug']) : '';
        if (preg_match('/^[a-z0-9_-]{1,60}$/', $wanted) === 1 && ! isset($state['used'][$wanted])) {
            $node['slug'] = $wanted;
            $state['used'][$wanted] = true;
        } else {
            $marker = "\0".count($state['pending']);
            $state['pending'][$marker] = $name;
            $node['slug'] = $marker;
        }
        $intro = self::text($item['intro'] ?? null, 2000);
        if ($intro !== '') {
            $node['intro'] = $intro;
        }
        $seoTitle = self::seoText($item['seoTitle'] ?? null, 70);
        if ($seoTitle !== '') {
            $node['seoTitle'] = $seoTitle;
        }
        $seoDescription = self::seoText($item['seoDescription'] ?? null, 160);
        if ($seoDescription !== '') {
            $node['seoDescription'] = $seoDescription;
        }
        $image = self::imageRef($item['image'] ?? null, '');
        if ($image !== '') {
            $node['image'] = $image;
        }
        if (($item['hidden'] ?? null) === true) {
            $node['hidden'] = true;
        }
        $match = [];
        foreach (is_array($item['match'] ?? null) ? $item['match'] : [] as $entry) {
            $clean = self::text(is_scalar($entry) ? (string) $entry : '', 80);
            if ($clean !== '' && ! in_array($clean, $match, true)) {
                $match[] = $clean;
            }
        }
        if ($match !== []) {
            $node['match'] = array_slice($match, 0, 8);
        }
        $children = [];
        foreach (is_array($item['children'] ?? null) ? $item['children'] : [] as $child) {
            $cleaned = self::node($child, $depth + 1, $strict, $state);
            if ($cleaned !== null) {
                $children[] = $cleaned;
            }
        }
        if ($children !== []) {
            $node['children'] = $children;
        }

        return $node;
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     * @param  array<string, string>  $slugs
     * @return list<array<string, mixed>>
     */
    private static function fillSlugs(array $nodes, array $slugs): array
    {
        foreach ($nodes as $index => $node) {
            if (is_string($node['slug'] ?? null) && isset($slugs[$node['slug']])) {
                $nodes[$index]['slug'] = $slugs[$node['slug']];
            }
            if (is_array($node['children'] ?? null)) {
                /** @var list<array<string, mixed>> $children */
                $children = $node['children'];
                $nodes[$index]['children'] = self::fillSlugs($children, $slugs);
            }
        }

        return $nodes;
    }

    // ---------- Pages ----------

    /**
     * A valid page. The content is in `blocks`; a page with only `body` gets that text as one text block.
     *
     * @return array<string, mixed>
     *
     * @throws ContentRefused
     */
    public static function page(string $slug, mixed $input): array
    {
        $given = is_array($input) ? $input : [];
        if (preg_match('/^[a-z0-9][a-z0-9-]{1,58}[a-z0-9]$/', $slug) !== 1) {
            throw ContentRefused::because('invalid_slug');
        }
        $title = self::text($given['title'] ?? null, 120);
        if ($title === '') {
            throw ContentRefused::because('title_required');
        }
        $raw = is_array($given['blocks'] ?? null) ? array_values($given['blocks']) : [['type' => 'text', 'html' => $given['body'] ?? null]];
        foreach ($raw as $block) {
            if (is_array($block) && is_string($block['html'] ?? null) && mb_strlen($block['html']) > self::MAX_HTML) {
                throw ContentRefused::because('too_long', 'De tekst is te lang.');
            }
        }
        if (count($raw) > self::MAX_BLOCKS) {
            throw ContentRefused::because('too_many_blocks');
        }
        $blocks = [];
        foreach ($raw as $block) {
            $cleaned = self::block($block);
            if ($cleaned !== null) {
                $blocks[] = $cleaned;
            }
        }
        // One limit for the whole cleaned page (all blocks together); the page lives in the database.
        if (mb_strlen((string) json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) > self::MAX_HTML) {
            throw ContentRefused::because('too_long');
        }
        $order = $given['order'] ?? null;
        $type = in_array($given['type'] ?? null, self::PAGE_TYPES, true) ? $given['type'] : 'informatie';
        // Without a column the old footer flag decides: on = column "over-ons" (where the footer listed these pages), off = none.
        // Articles and landing pages are only in the footer when the admin chooses a column.
        $column = in_array($given['column'] ?? null, self::FOOTER_COLUMNS, true) ? $given['column'] : ($type === 'informatie' && ($given['footer'] ?? null) !== false ? 'over-ons' : 'niet');

        return [
            'slug' => $slug,
            'title' => $title,
            'description' => self::text($given['description'] ?? null, 200),
            'seoTitle' => self::seoText($given['seoTitle'] ?? null, 70),
            'blocks' => $blocks,
            'menu' => ($given['menu'] ?? null) === true,
            'footer' => $column !== 'niet',
            'order' => is_numeric($order) ? max(0, min(999, (int) round((float) $order))) : 100,
            'type' => $type,
            'rubriek' => $type === 'artikel' ? (in_array($given['rubriek'] ?? null, self::RUBRIEKEN, true) ? $given['rubriek'] : 'tips') : '',
            'intro' => self::text($given['intro'] ?? null, 400),
            'cover' => self::imageRef($given['cover'] ?? null, ''),
            'publishedOn' => self::date($given['publishedOn'] ?? null),
            'codes' => self::codes($given['codes'] ?? null, self::MAX_PRODUCTS),
            'categories' => self::slugs($given['categories'] ?? null, 6),
            'column' => $column,
        ];
    }

    /** A calendar date as `YYYY-MM-DD`, or an empty text when the input is not a real date. */
    public static function date(mixed $value): string
    {
        if (is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $match) === 1 && checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
            return $value;
        }

        return '';
    }

    /**
     * Category slugs from a list or a text with commas: valid characters, unique, at most `$max`.
     *
     * @return list<string>
     */
    public static function slugs(mixed $value, int $max): array
    {
        $list = is_array($value) ? $value : (is_string($value) ? preg_split('/[,;\n]+/', $value) : []);
        $slugs = [];
        foreach (is_array($list) ? $list : [] as $slug) {
            $clean = self::text(is_scalar($slug) ? (string) $slug : '', 81);
            if (preg_match('/^[a-z0-9][a-z0-9-]{0,80}$/', $clean) === 1 && ! in_array($clean, $slugs, true)) {
                $slugs[] = $clean;
            }
        }

        return array_slice($slugs, 0, $max);
    }

    /**
     * One block of a page, or null when it is unknown or empty.
     *
     * @return array<string, mixed>|null
     */
    private static function block(mixed $raw): ?array
    {
        if (! is_array($raw) || ! in_array($raw['type'] ?? null, self::BLOCK_TYPES, true)) {
            return null;
        }
        switch ($raw['type']) {
            case 'text':
                $html = self::html($raw['html'] ?? null);

                return $html === '' ? null : ['type' => 'text', 'html' => $html];
            case 'image':
                $image = self::imageRef($raw['image'] ?? null, '');

                return $image === '' ? null : ['type' => 'image', 'image' => $image, 'alt' => self::text($raw['alt'] ?? null, 160), 'caption' => self::text($raw['caption'] ?? null, 200), 'link' => self::link($raw['link'] ?? null)];
            case 'products':
                $mode = ($raw['mode'] ?? null) === 'category' ? 'category' : 'codes';
                $limit = is_numeric($raw['limit'] ?? null) ? max(self::MIN_PRODUCTS, min(self::MAX_PRODUCTS, (int) round((float) $raw['limit']))) : 6;
                $codes = self::codes($raw['codes'] ?? null, self::MAX_PRODUCTS);
                $category = is_string($raw['category'] ?? null) && preg_match('/^[a-z0-9][a-z0-9-]{0,80}$/', $raw['category']) === 1 ? $raw['category'] : '';
                if ($mode === 'codes' ? $codes === [] : $category === '') {
                    return null;
                }

                return ['type' => 'products', 'title' => self::text($raw['title'] ?? null, 120), 'mode' => $mode, 'codes' => $mode === 'codes' ? $codes : [], 'category' => $mode === 'category' ? $category : '', 'limit' => $limit];
            case 'faq':
                $items = [];
                foreach (array_slice(is_array($raw['items'] ?? null) ? array_values($raw['items']) : [], 0, self::MAX_FAQ_ITEMS) as $item) {
                    $question = self::text(is_array($item) ? ($item['question'] ?? null) : null, 200);
                    $answer = self::answer(is_array($item) ? ($item['answer'] ?? null) : null);
                    if ($question !== '' && $answer !== '') {
                        $topic = self::text(is_array($item) ? ($item['topic'] ?? null) : null, 60);
                        $items[] = $topic !== '' ? ['topic' => $topic, 'question' => $question, 'answer' => $answer] : ['question' => $question, 'answer' => $answer];
                    }
                }

                return $items === [] ? null : ['type' => 'faq', 'title' => self::text($raw['title'] ?? null, 120), 'items' => $items];
            default:
                $title = self::text($raw['title'] ?? null, 120);
                $button = self::text($raw['button'] ?? null, 60);
                $link = self::link($raw['link'] ?? null);
                if ($title === '' && $button === '') {
                    return null;
                }

                return ['type' => 'cta', 'title' => $title, 'text' => self::text($raw['text'] ?? null, 400), 'button' => $link !== '' ? $button : '', 'link' => $button !== '' ? $link : ''];
        }
    }

    /** An answer to a question: plain text with empty lines between paragraphs, at most 2000 characters. */
    private static function answer(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }
        $text = str_replace(["\r\n", "\r"], "\n", self::utf8($value));
        $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text);
        $text = (string) preg_replace('/\n{3,}/', "\n\n", $text);

        return mb_substr(trim($text), 0, 2000);
    }

    // ---------- HTML ----------

    /**
     * Cleans the HTML of a page with a whitelist: only markup (headings, paragraphs, lists, bold, italic, quote), links
     * (https, mailto, tel) and own pictures (src="media:<id>"). Scripts, styles, event handlers and every other
     * attribute go; open elements are closed.
     */
    public static function html(mixed $html): string
    {
        $source = mb_substr(self::utf8(is_scalar($html) ? (string) $html : ''), 0, self::MAX_HTML * 2);
        preg_match_all('/<!--[\s\S]*?-->|<(\/?)([a-zA-Z][a-zA-Z0-9]*)([^>]*)>|([^<]+)|</', $source, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        $output = [];
        $open = [];
        $skipping = '';
        foreach ($matches as $match) {
            $whole = (string) $match[0];
            $text = $match[4] ?? null;
            if ($text !== null) {
                if ($skipping === '') {
                    $output[] = ContentDefaults::escape(self::decodeEntities($text));
                }

                continue;
            }
            $rawName = $match[2] ?? null;
            if ($rawName === null) {
                if ($skipping === '' && $whole === '<') {
                    $output[] = '&lt;';
                }

                continue;
            }
            $closing = ($match[1] ?? '') === '/';
            $name = strtolower($rawName);
            if ($skipping !== '') {
                if ($closing && $name === $skipping) {
                    $skipping = '';
                }

                continue;
            }
            if (in_array($name, self::BLOCKED_TAGS, true)) {
                if (! $closing && ! str_ends_with($whole, '/>')) {
                    $skipping = $name;
                }

                continue;
            }
            $name = self::TAG_ALIASES[$name] ?? $name;
            if (! in_array($name, self::ALLOWED_TAGS, true)) {
                continue;
            }
            if ($closing) {
                $position = array_search($name, array_reverse($open, true), true);
                if ($position !== false) {
                    while (count($open) > $position) {
                        $output[] = '</'.array_pop($open).'>';
                    }
                }

                continue;
            }
            $attributes = self::attributes((string) ($match[3] ?? ''));
            if ($name === 'br') {
                $output[] = '<br>';

                continue;
            }
            if ($name === 'img') {
                $src = $attributes['src'] ?? '';
                if (preg_match(self::MEDIA_REF, $src) === 1) {
                    $output[] = '<img src="'.$src.'" alt="'.ContentDefaults::escape(self::text($attributes['alt'] ?? '', 200)).'">';
                }

                continue;
            }
            if (count($open) >= self::MAX_HTML_DEPTH) {
                continue;
            }
            if ($name === 'a') {
                $href = (string) preg_replace('/[\x00-\x1F\x7F\s]+/u', '', $attributes['href'] ?? '');
                if (preg_match('/^(https?:\/\/[^"\'<>]{1,500}|mailto:[^"\'<>]{1,200}|tel:[+0-9()-]{3,30})$/iu', $href) !== 1) {
                    continue;
                }
                $output[] = '<a href="'.ContentDefaults::escape($href).'" rel="noopener noreferrer">';
            } else {
                $output[] = '<'.$name.'>';
            }
            $open[] = $name;
        }
        while ($open !== []) {
            $output[] = '</'.array_pop($open).'>';
        }

        return implode('', $output);
    }

    /** The common HTML entities as characters, in one pass (an escaped entity is not decoded twice). */
    private static function decodeEntities(string $text): string
    {
        return (string) preg_replace_callback('/&(amp|lt|gt|quot|apos|nbsp|#39|#x27|#160);/', static fn (array $match): string => self::ENTITIES[$match[1]], $text);
    }

    /**
     * The attributes of an opening element (name in small letters → value without entities).
     *
     * @return array<string, string>
     */
    private static function attributes(string $raw): array
    {
        preg_match_all('/([a-zA-Z_:][-a-zA-Z0-9_:.]*)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+)))?/', $raw, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        $attributes = [];
        foreach ($matches as $match) {
            $attributes[strtolower((string) $match[1])] = self::decodeEntities((string) ($match[2] ?? $match[3] ?? $match[4] ?? ''));
        }

        return $attributes;
    }

    /** Valid UTF-8 (invalid bytes are replaced), so the multibyte functions and `/u` patterns never fail. */
    private static function utf8(string $text): string
    {
        return mb_check_encoding($text, 'UTF-8') ? $text : mb_scrub($text, 'UTF-8');
    }
}
