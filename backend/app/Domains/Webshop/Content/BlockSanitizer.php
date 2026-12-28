<?php

namespace App\Domains\Webshop\Content;

/**
 * Cleans the blocks of a page or of the start page before they are stored (ADR 0177): the same blocks are used on both.
 * Every block is an object with its `type`, its own fields and, only when it differs from the normal look, a `look`
 * (background, space above and below, hidden on pc or phone). Unknown fields go, an empty block goes completely.
 */
final class BlockSanitizer
{
    public const int MAX_BLOCKS = 40;

    /** Every kind of block. */
    public const array TYPES = [
        'text', 'image', 'products', 'faq', 'cta', 'split', 'columns', 'space',
        'hero', 'assortment', 'planner', 'popular', 'banners', 'product-columns', 'benefits', 'brands', 'quote', 'business',
        self::PLACE_TEXT,
    ];

    /** The spot in the template of the place pages where the own blocks of a place come (ADR 0178); only there. */
    public const string PLACE_TEXT = 'place-text';

    /** Blocks that a page has at most once: they carry fixed ids, or a second one would only repeat the first. */
    public const array ONCE = ['assortment', 'planner', 'popular', 'business', self::PLACE_TEXT];

    /** Blocks that may get a background; the others have a background or picture of their own. */
    public const array WITH_BACKGROUND = ['text', 'image', 'products', 'faq', 'split', 'columns'];

    /** Backgrounds besides none. */
    public const array BACKGROUNDS = ['wit', 'groen', 'navy'];

    /** Space above and below besides normal. */
    public const array SPACES = ['klein', 'ruim'];

    /** Heights of a block with only empty space, besides normal. */
    public const array HEIGHTS = ['klein', 'ruim', 'extra'];

    private const int MAX_FAQ_ITEMS = 40;

    private const int MAX_PRODUCTS = 12;

    private const int MIN_PRODUCTS = 3;

    /** The longest text of one field in a draft; the page itself cuts it at the limit of the field. */
    private const int MAX_DRAFT_TEXT = 5000;

    /** Whether a draft is being cleaned (draft()): then nothing is dropped or cut because it is not finished. */
    private static bool $draft = false;

    /**
     * The blocks of a draft (Melding: TAK-0533): as blocks(), but what is not finished stays, such as a question without
     * an answer, a banner without a picture or a text over the limit. The shop and the preview clean every page again
     * with blocks() or each(), so none of it is ever shown.
     *
     * @param  array<array-key, mixed>  $raw
     * @return list<array<string, mixed>>
     *
     * @throws ContentRefused
     */
    public static function draft(array $raw, bool $template = false): array
    {
        self::$draft = true;
        try {
            return self::blocks($raw, $template);
        } finally {
            self::$draft = false;
        }
    }

    /**
     * The blocks of one page, cleaned: empty and unknown blocks go, and a second block of a kind that a page has once.
     *
     * @param  array<array-key, mixed>  $raw
     * @param  bool  $template  Whether this is the template of the place pages, the only page with PLACE_TEXT.
     * @return list<array<string, mixed>>
     *
     * @throws ContentRefused more than MAX_BLOCKS blocks, or more text than fits
     */
    public static function blocks(array $raw, bool $template = false): array
    {
        self::refuseTooMuch($raw);
        $blocks = [];
        foreach (self::each($raw) as $block) {
            if ($block !== null && ($template || $block['type'] !== self::PLACE_TEXT)) {
                $blocks[] = $block;
            }
        }
        // One limit for the whole cleaned page (all blocks together); the page lives in the database.
        if (mb_strlen((string) json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) > ContentSanitizer::MAX_HTML) {
            throw ContentRefused::because('too_long');
        }

        return $blocks;
    }

    /**
     * The blocks one by one, in place: null for a block that is not kept (empty, unknown or a second one of its kind).
     *
     * @param  array<array-key, mixed>  $raw
     * @return list<array<string, mixed>|null>
     */
    public static function each(array $raw): array
    {
        $seen = [];
        $blocks = [];
        foreach ($raw as $input) {
            $block = self::block($input);
            $type = $block['type'] ?? null;
            if (is_string($type) && in_array($type, self::ONCE, true)) {
                $block = isset($seen[$type]) ? null : $block;
                $seen[$type] = true;
            }
            $blocks[] = $block;
        }

        return $blocks;
    }

    /**
     * Refuses input that is too large to clean.
     *
     * @param  array<array-key, mixed>  $raw
     *
     * @throws ContentRefused
     */
    public static function refuseTooMuch(array $raw): void
    {
        foreach ($raw as $block) {
            if (is_array($block) && is_string($block['html'] ?? null) && mb_strlen($block['html']) > ContentSanitizer::MAX_HTML) {
                throw ContentRefused::because('too_long', 'De tekst is te lang.');
            }
        }
        if (count($raw) > self::MAX_BLOCKS) {
            throw ContentRefused::because('too_many_blocks');
        }
    }

    /**
     * One block, or null when it is unknown or empty.
     *
     * @return array<string, mixed>|null
     */
    public static function block(mixed $raw): ?array
    {
        $type = is_array($raw) ? ($raw['type'] ?? null) : null;
        if (! is_array($raw) || ! is_string($type) || ! in_array($type, self::TYPES, true)) {
            return null;
        }
        $fields = self::fields($type, $raw);
        if ($fields === null) {
            return null;
        }
        $look = self::look($type, $raw['look'] ?? null);

        return ['type' => $type, ...$fields, ...($look === [] ? [] : ['look' => $look])];
    }

    /**
     * The look of a block, only what differs from the normal look (so a block without one is stored as before).
     *
     * @return array{bg?: string, space?: string, pc?: false, phone?: false}
     */
    private static function look(string $type, mixed $raw): array
    {
        $given = is_array($raw) ? $raw : [];
        $look = [];
        $background = $given['bg'] ?? null;
        if (is_string($background) && in_array($background, self::BACKGROUNDS, true) && in_array($type, self::WITH_BACKGROUND, true)) {
            $look['bg'] = $background;
        }
        $space = $given['space'] ?? null;
        if ($type !== 'space' && is_string($space) && in_array($space, self::SPACES, true)) {
            $look['space'] = $space;
        }
        foreach (['pc', 'phone'] as $device) {
            if (($given[$device] ?? null) === false) {
                $look[$device] = false;
            }
        }

        return $look;
    }

    /**
     * The own fields of a block, or null when nothing is filled in.
     *
     * @param  array<array-key, mixed>  $raw
     * @return array<string, mixed>|null
     */
    private static function fields(string $type, array $raw): ?array
    {
        return match ($type) {
            'text' => self::textBlock($raw),
            'image' => self::imageBlock($raw),
            'products' => self::productsBlock($raw),
            'faq' => self::faqBlock($raw),
            'cta' => self::ctaBlock($raw),
            'split' => self::splitBlock($raw),
            'columns' => self::withItems($raw, 4, static fn (array $item): ?array => self::filled(['title' => self::text($item, 'title', 120), 'text' => self::text($item, 'text', 600)])),
            'space' => ['size' => in_array($raw['size'] ?? null, self::HEIGHTS, true) ? $raw['size'] : 'normaal'],
            'hero' => self::heroBlock($raw),
            'assortment' => ['title' => self::text($raw, 'title', 60, 'Assortiment'), 'text' => self::text($raw, 'text', 120, 'Alles voor jouw project')],
            'banners' => self::withItems($raw, 4, self::banner(...)),
            'product-columns' => self::withItems($raw, 3, self::productColumn(...)),
            'benefits' => self::withItems($raw, 6, self::benefit(...)),
            'brands' => self::brandsBlock($raw),
            'quote' => self::filled(['text' => self::text($raw, 'text', 200)]),
            'business' => self::businessBlock($raw),
            default => [],
        };
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @return array{html: string}|null
     */
    private static function textBlock(array $raw): ?array
    {
        $html = ContentSanitizer::html($raw['html'] ?? null);

        return self::lacks($html === '') ? null : ['html' => $html];
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @return array<string, mixed>|null
     */
    private static function imageBlock(array $raw): ?array
    {
        $image = ContentSanitizer::imageRef($raw['image'] ?? null, '');

        return self::lacks($image === '') ? null : ['image' => $image, 'alt' => self::text($raw, 'alt', 160), 'caption' => self::text($raw, 'caption', 200), 'link' => ContentSanitizer::link($raw['link'] ?? null)];
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @return array<string, mixed>|null
     */
    private static function productsBlock(array $raw): ?array
    {
        $mode = ($raw['mode'] ?? null) === 'category' ? 'category' : 'codes';
        $limit = is_numeric($raw['limit'] ?? null) ? max(self::MIN_PRODUCTS, min(self::MAX_PRODUCTS, (int) round((float) $raw['limit']))) : 6;
        $codes = ContentSanitizer::codes($raw['codes'] ?? null, self::MAX_PRODUCTS);
        $category = is_string($raw['category'] ?? null) && preg_match(ContentSanitizer::CATEGORY_SLUG, $raw['category']) === 1 ? $raw['category'] : '';
        if (self::lacks($mode === 'codes' ? $codes === [] : $category === '')) {
            return null;
        }

        return ['title' => self::text($raw, 'title', 120), 'mode' => $mode, 'codes' => $mode === 'codes' ? $codes : [], 'category' => $mode === 'category' ? $category : '', 'limit' => $limit];
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @return array<string, mixed>|null
     */
    private static function faqBlock(array $raw): ?array
    {
        $items = self::items($raw, self::MAX_FAQ_ITEMS, static function (array $item): ?array {
            $question = self::text($item, 'question', 200);
            $answer = self::answer($item['answer'] ?? null);
            if (self::lacks($question === '' || $answer === '')) {
                return null;
            }
            $topic = self::text($item, 'topic', 60);

            return $topic !== '' ? ['topic' => $topic, 'question' => $question, 'answer' => $answer] : ['question' => $question, 'answer' => $answer];
        });

        return self::lacks($items === []) ? null : ['title' => self::text($raw, 'title', 120), 'items' => $items];
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @return array<string, mixed>|null
     */
    private static function ctaBlock(array $raw): ?array
    {
        $title = self::text($raw, 'title', 120);
        $button = self::text($raw, 'button', 60);
        $link = ContentSanitizer::link($raw['link'] ?? null);
        if (self::lacks($title === '' && $button === '')) {
            return null;
        }

        return ['title' => $title, 'text' => self::text($raw, 'text', 400), 'button' => self::lacks($link === '') ? '' : $button, 'link' => self::lacks($button === '') ? '' : $link];
    }

    /**
     * Text next to a picture: without a title and without a text there is nothing to put next to it.
     *
     * @param  array<array-key, mixed>  $raw
     * @return array<string, mixed>|null
     */
    private static function splitBlock(array $raw): ?array
    {
        $title = self::text($raw, 'title', 120);
        $text = self::text($raw, 'text', 2000);
        if (self::lacks($title === '' && $text === '')) {
            return null;
        }

        return ['title' => $title, 'text' => $text, 'button' => self::text($raw, 'button', 60), 'link' => ContentSanitizer::link($raw['link'] ?? null), 'image' => ContentSanitizer::imageRef($raw['image'] ?? null, ''), 'side' => ($raw['side'] ?? null) === 'links' ? 'links' : 'rechts'];
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @return array<string, mixed>|null
     */
    private static function heroBlock(array $raw): ?array
    {
        $image = ContentSanitizer::imageRef($raw['image'] ?? null, '');
        $title = self::text($raw, 'title', 120);
        if (self::lacks($image === '' && $title === '')) {
            return null;
        }

        return ['image' => $image, 'title' => $title, 'text' => self::text($raw, 'text', 300), 'button' => self::text($raw, 'button', 40), 'link' => ContentSanitizer::link($raw['link'] ?? null)];
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @return array<string, mixed>|null
     */
    private static function brandsBlock(array $raw): ?array
    {
        $items = self::items($raw, 16, self::brand(...));

        return self::lacks($items === []) ? null : ['title' => self::text($raw, 'title', 80), 'items' => $items];
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @return array<string, mixed>|null
     */
    private static function businessBlock(array $raw): ?array
    {
        $title = self::text($raw, 'title', 120);
        $text = self::text($raw, 'text', 300);
        $button = self::text($raw, 'button', 40);
        if (self::lacks($title === '' && $text === '' && $button === '')) {
            return null;
        }

        return ['image' => ContentSanitizer::imageRef($raw['image'] ?? null, ''), 'title' => $title, 'text' => $text, 'button' => $button, 'link' => ContentSanitizer::link($raw['link'] ?? null), 'form' => ($raw['form'] ?? null) === true];
    }

    // ---------- Items, shared with the old sections of the start page (ContentSanitizer::site) ----------

    /**
     * A banner; without a picture there is none.
     *
     * @param  array<array-key, mixed>  $item
     * @return array<string, mixed>|null
     */
    public static function banner(array $item): ?array
    {
        $image = ContentSanitizer::imageRef($item['image'] ?? null, '');

        return self::lacks($image === '') ? null : ['image' => $image, 'title' => self::text($item, 'title', 120), 'button' => self::text($item, 'button', 40), 'link' => ContentSanitizer::link($item['link'] ?? null)];
    }

    /**
     * A column with products: of a main category, or own article codes.
     *
     * @param  array<array-key, mixed>  $item
     * @return array<string, mixed>|null
     */
    public static function productColumn(array $item): ?array
    {
        $title = self::text($item, 'title', 60);
        $group = $item['group'] ?? null;

        return self::lacks($title === '')
            ? null
            : ['title' => $title, 'group' => is_string($group) && isset(ContentDefaults::groups()[$group]) ? $group : '', 'codes' => ContentSanitizer::codes($item['codes'] ?? null)];
    }

    /**
     * @param  array<array-key, mixed>  $item
     * @return array<string, mixed>|null
     */
    public static function benefit(array $item): ?array
    {
        $title = self::text($item, 'title', 80);

        return self::lacks($title === '') ? null : ['image' => ContentSanitizer::imageRef($item['image'] ?? null, ''), 'title' => $title, 'text' => self::text($item, 'text', 160)];
    }

    /**
     * @param  array<array-key, mixed>  $item
     * @return array<string, mixed>|null
     */
    public static function brand(array $item): ?array
    {
        $image = ContentSanitizer::imageRef($item['image'] ?? null, '');

        return self::lacks($image === '') ? null : ['image' => $image, 'name' => self::text($item, 'name', 60)];
    }

    // ---------- Small values ----------

    /**
     * A block that is only its items; without one item that stays there is no block.
     *
     * @param  array<array-key, mixed>  $raw
     * @param  callable(array<array-key, mixed>): (array<string, mixed>|null)  $clean
     * @return array{items: list<array<string, mixed>>}|null
     */
    private static function withItems(array $raw, int $max, callable $clean): ?array
    {
        $items = self::items($raw, $max, $clean);

        return self::lacks($items === []) ? null : ['items' => $items];
    }

    /**
     * The first `$max` items, each cleaned (null = dropped).
     *
     * @param  array<array-key, mixed>  $raw
     * @param  callable(array<array-key, mixed>): (array<string, mixed>|null)  $clean
     * @return list<array<string, mixed>>
     */
    private static function items(array $raw, int $max, callable $clean): array
    {
        $items = [];
        foreach (array_slice(is_array($raw['items'] ?? null) ? array_values($raw['items']) : [], 0, $max) as $item) {
            $cleaned = $clean(is_array($item) ? $item : []);
            if ($cleaned !== null) {
                $items[] = $cleaned;
            }
        }

        return $items;
    }

    /**
     * The texts, or null when all of them are empty.
     *
     * @param  array<string, string>  $texts
     * @return array<string, string>|null
     */
    private static function filled(array $texts): ?array
    {
        return self::lacks(implode('', $texts) === '') ? null : $texts;
    }

    /**
     * One text field of a block or item.
     *
     * @param  array<array-key, mixed>  $from
     */
    private static function text(array $from, string $field, int $max, string $fallback = ''): string
    {
        return ContentSanitizer::text($from[$field] ?? null, self::$draft ? self::MAX_DRAFT_TEXT : $max, $fallback);
    }

    /** Whether something that is not filled in counts: not in a draft, which keeps what is not finished. */
    private static function lacks(bool $empty): bool
    {
        return $empty && ! self::$draft;
    }

    /** An answer to a question: plain text with empty lines between paragraphs, at most 2000 characters. */
    private static function answer(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }
        $text = str_replace(["\r\n", "\r"], "\n", ContentSanitizer::utf8($value));
        $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text);
        $text = (string) preg_replace('/\n{3,}/', "\n\n", $text);

        return mb_substr(trim($text), 0, self::$draft ? self::MAX_DRAFT_TEXT : 2000);
    }
}
