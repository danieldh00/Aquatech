<?php

namespace App\Domains\Webshop\Storefront\Models;

use App\Domains\Webshop\Content\ContentSanitizer;

/**
 * The rules of the pages from Beheer on the shop (Melding: TAK-0183): which pages visitors see, their address, the
 * knowledge base lists, the products of a page and the FAQ data. A port of storefront-knowledge-core.js, the helpers of
 * storefront-knowledge.js, blocksOf/faqEntriesOfBlocks in page-blocks.js, productsOfBlock/faqEntriesOfPage in
 * storefront-pages.js and faqEntriesOf/faqJsonLd in seo.js (hub/backend/src/webshop).
 */
final class ShopKnowledge
{
    /** Singular names of the rubrieken, for the line under an article title. */
    public const array RUBRIEK_SINGULAR = ['installatiegidsen' => 'Installatiegids', 'tips' => 'Tip', 'blog' => 'Blog'];

    /** The longest search text in the knowledge base. */
    public const int MAX_QUERY = 80;

    /** The page whose headings count as questions when it has no FAQ block. */
    public const string FAQ_SLUG = 'veelgestelde-vragen';

    /** Words per minute for the reading time. */
    private const int WORDS_PER_MINUTE = 200;

    /**
     * The kind of a page; a page from before the kinds is an information page (typeOf).
     *
     * @param  array<string, mixed>  $page
     */
    public static function typeOf(array $page): string
    {
        $type = $page['type'] ?? null;

        return is_string($type) && in_array($type, ContentSanitizer::PAGE_TYPES, true) ? $type : 'informatie';
    }

    /**
     * Whether visitors may see the page now: a publication date in the future keeps it hidden (isShown).
     *
     * @param  array<string, mixed>  $page
     */
    public static function isShown(array $page, string $today): bool
    {
        $date = JsValue::text($page['publishedOn'] ?? null);

        return $date === '' || strcmp($date, $today) <= 0;
    }

    /**
     * The visible articles, newest first (articlesOf).
     *
     * @param  list<array<string, mixed>>  $pages
     * @return list<array<string, mixed>>
     */
    public static function articles(array $pages, string $today): array
    {
        $articles = array_values(array_filter($pages, static fn (array $page): bool => self::typeOf($page) === 'artikel' && self::isShown($page, $today)));
        usort($articles, static fn (array $left, array $right): int => strcmp(JsValue::text($right['publishedOn'] ?? null), JsValue::text($left['publishedOn'] ?? null))
            ?: JsValue::compare(JsValue::string($left['title'] ?? null), JsValue::string($right['title'] ?? null)));

        return $articles;
    }

    /**
     * The visible landing pages, by title (landingsOf).
     *
     * @param  list<array<string, mixed>>  $pages
     * @return list<array<string, mixed>>
     */
    public static function landings(array $pages, string $today): array
    {
        $landings = array_values(array_filter($pages, static fn (array $page): bool => self::typeOf($page) === 'landing' && self::isShown($page, $today)));
        usort($landings, static fn (array $left, array $right): int => JsValue::compare(JsValue::string($left['title'] ?? null), JsValue::string($right['title'] ?? null)));

        return $landings;
    }

    /**
     * The reading time of a page in minutes (at least 1), counted over the text blocks (readingMinutes).
     *
     * @param  array<string, mixed>  $page
     */
    public static function readingMinutes(array $page): int
    {
        $texts = [];
        foreach (self::listOf($page['blocks'] ?? null) as $block) {
            if (($block['type'] ?? null) === 'text') {
                $texts[] = (string) preg_replace('/<[^>]*>/', ' ', JsValue::string($block['html'] ?? null));
            }
        }
        $words = count(JsValue::words(implode(' ', $texts)));

        return max(1, (int) floor($words / self::WORDS_PER_MINUTE + 0.5));
    }

    /** A date (YYYY-MM-DD) as DD-MM-YYYY, or an empty text (dutchDate). */
    public static function dutchDate(mixed $value): string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', JsValue::text($value), $match) === 1 ? $match[3].'-'.$match[2].'-'.$match[1] : '';
    }

    /**
     * The line under a knowledge base card: reading time, or the date for the blog (cardMeta).
     *
     * @param  array<string, mixed>  $page
     */
    public static function cardMeta(array $page): string
    {
        $rubriek = JsValue::string($page['rubriek'] ?? null);
        $label = self::RUBRIEK_SINGULAR[$rubriek] ?? 'Artikel';
        $tail = $rubriek === 'blog' ? self::dutchDate($page['publishedOn'] ?? null) : self::readingMinutes($page).' min';

        return $tail !== '' ? $label.' · '.$tail : $label;
    }

    /**
     * The blocks of a page; a page with only a text (body) counts as one text block (blocksOf).
     *
     * @param  array<string, mixed>  $page
     * @return list<array<string, mixed>>
     */
    public static function blocksOf(array $page): array
    {
        if (is_array($page['blocks'] ?? null)) {
            return self::listOf($page['blocks']);
        }

        return JsValue::truthy($page['body'] ?? null) ? [['type' => 'text', 'html' => $page['body']]] : [];
    }

    /**
     * The whole text of a page as one piece of HTML, in order: the text blocks, the questions with their answers and the
     * texts of the other blocks that carry content (ADR 0177). Agreed terms and the policy checks read this, so it only
     * holds what visitors can see: a block that is hidden everywhere is left out.
     *
     * @param  array<string, mixed>  $page
     */
    public static function htmlOf(array $page): string
    {
        $html = '';
        foreach (BlockModels::visible(self::blocksOf($page)) as $block) {
            $items = self::listOf($block['items'] ?? null);
            $html .= match ($block['type'] ?? null) {
                'text' => JsValue::string($block['html'] ?? null),
                'faq' => implode('', array_map(static fn (array $item): string => '<h3>'.ShopLegalPages::escape(self::plainText(JsValue::text($item['question'] ?? null))).'</h3><p>'.JsValue::text($item['answer'] ?? null).'</p>', $items)),
                'hero', 'split', 'quote' => self::titleAndText($block),
                'columns', 'benefits' => implode('', array_map(static fn (array $item): string => self::titleAndText($item), $items)),
                default => '',
            };
        }

        return $html;
    }

    /**
     * The plain title and text of a block or item as HTML; an empty one is left out. The title is an h3: an h2 would open a
     * part of the shipping page (ShopPolicyPage), and only headings in text blocks have the anchor of a part.
     *
     * @param  array<string, mixed>  $fields
     */
    private static function titleAndText(array $fields): string
    {
        $title = JsValue::text($fields['title'] ?? null);
        $text = JsValue::text($fields['text'] ?? null);

        return ($title === '' ? '' : '<h3>'.ShopLegalPages::escape($title).'</h3>').($text === '' ? '' : '<p>'.ShopLegalPages::escape($text).'</p>');
    }

    /**
     * Gives every H2 in the text blocks an id and collects the headings for "In dit artikel" (withHeadingIds).
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return array{blocks: list<array<string, mixed>>, headings: list<array{id: string, text: string}>}
     */
    public static function withHeadingIds(array $blocks): array
    {
        $headings = [];
        $marked = [];
        foreach ($blocks as $block) {
            if (($block['type'] ?? null) !== 'text') {
                $marked[] = $block;

                continue;
            }
            $block['html'] = (string) preg_replace_callback('/<h2>([\s\S]*?)<\/h2>/', static function (array $match) use (&$headings): string {
                $id = 'kop-'.(count($headings) + 1);
                $headings[] = ['id' => $id, 'text' => self::plainText($match[1])];

                return '<h2 id="'.$id.'">'.$match[1].'</h2>';
            }, JsValue::string($block['html'] ?? null));
            $marked[] = $block;
        }

        return ['blocks' => $marked, 'headings' => $headings];
    }

    /**
     * The products of a products block: own codes (a subartikel code gives its artikelgroep) or a category with its
     * subcategories (productsOfBlock).
     *
     * @param  array<string, mixed>  $block  mode, codes, category, limit.
     * @param  array<string, mixed>  $catalogue  The catalogue (ShopCatalogue::build).
     * @return list<array<string, mixed>>
     */
    public static function productsOfBlock(array $block, array $catalogue): array
    {
        $products = self::listOf($catalogue['products'] ?? null);
        if (($block['mode'] ?? null) === 'category') {
            $childrenOf = [];
            foreach (self::listOf($catalogue['categories'] ?? null) as $category) {
                if (JsValue::truthy($category['parentSlug'] ?? null)) {
                    $childrenOf[JsValue::string($category['parentSlug'])][] = JsValue::string($category['slug'] ?? null);
                }
            }
            $start = JsValue::string($block['category'] ?? null);
            $slugs = [$start => true];
            $queue = [$start];
            while ($queue !== []) {
                foreach ($childrenOf[array_pop($queue)] ?? [] as $child) {
                    if (! isset($slugs[$child])) {
                        $slugs[$child] = true;
                        $queue[] = $child;
                    }
                }
            }
            $found = array_values(array_filter($products, static fn (array $product): bool => isset($slugs[JsValue::string($product['categorySlug'] ?? null)])));
            $limit = $block['limit'] ?? null;

            return is_int($limit) || is_float($limit) ? array_slice($found, 0, max(0, (int) $limit)) : $found;
        }
        $byCode = self::byCode($catalogue);
        $picked = [];
        foreach (is_array($block['codes'] ?? null) ? $block['codes'] : [] as $code) {
            $product = $byCode[JsValue::string($code)] ?? null;
            if ($product !== null) {
                $picked[JsValue::string($product['code'] ?? null)] ??= $product;
            }
        }

        return array_values($picked);
    }

    /**
     * The products by code; a subartikel code gives the artikelgroep it belongs to (lookupsOf).
     *
     * @param  array<string, mixed>  $catalogue
     * @return array<string, array<string, mixed>>
     */
    public static function byCode(array $catalogue): array
    {
        $byCode = [];
        $bySlug = [];
        foreach (self::listOf($catalogue['products'] ?? null) as $product) {
            $byCode[JsValue::string($product['code'] ?? null)] = $product;
            $bySlug[JsValue::string($product['slug'] ?? null)] = $product;
        }
        foreach (self::listOf($catalogue['subItemProducts'] ?? null) as $subItem) {
            $code = JsValue::string($subItem['code'] ?? null);
            $group = JsValue::string($subItem['articleGroupSlug'] ?? null);
            if (! isset($byCode[$code]) && isset($bySlug[$group])) {
                $byCode[$code] = $bySlug[$group];
            }
        }

        return $byCode;
    }

    /**
     * The linked products of an article or landing page that the shop knows (linkedProducts).
     *
     * @param  array<string, mixed>  $page
     * @param  array<string, mixed>  $catalogue
     * @return list<array<string, mixed>>
     */
    public static function linkedProducts(array $page, array $catalogue): array
    {
        $codes = is_array($page['codes'] ?? null) ? $page['codes'] : [];
        $found = $codes !== [] ? self::productsOfBlock(['mode' => 'codes', 'codes' => $codes], $catalogue) : [];
        foreach (is_array($page['categories'] ?? null) ? $page['categories'] : [] as $category) {
            array_push($found, ...self::productsOfBlock(['mode' => 'category', 'category' => $category, 'limit' => 8], $catalogue));
        }
        $unique = [];
        foreach ($found as $product) {
            $unique[JsValue::string($product['code'] ?? null)] ??= $product;
        }

        return array_values($unique);
    }

    /**
     * Questions with answers for the FAQPage data of a page: from the FAQ blocks, and on the FAQ page without such a
     * block the headings of the text blocks (faqEntriesOfPage).
     *
     * @param  array<string, mixed>  $page
     * @param  list<array<string, mixed>>  $blocks
     * @return list<array{question: string, answer: string}>
     */
    public static function faqEntriesOfPage(array $page, array $blocks): array
    {
        $entries = [];
        foreach ($blocks as $block) {
            if (($block['type'] ?? null) !== 'faq') {
                continue;
            }
            foreach (self::listOf($block['items'] ?? null) as $item) {
                $entries[] = ['question' => JsValue::string($item['question'] ?? null), 'answer' => (string) preg_replace('/['.JsValue::SPACE.']*\n['.JsValue::SPACE.']*/u', ' ', JsValue::string($item['answer'] ?? null))];
            }
        }
        if ($entries !== [] || ($page['slug'] ?? null) !== self::FAQ_SLUG) {
            return $entries;
        }
        $html = '';
        foreach ($blocks as $block) {
            if (($block['type'] ?? null) === 'text') {
                $html .= JsValue::string($block['html'] ?? null);
            }
        }

        return self::faqEntriesOfHtml($html);
    }

    /**
     * The FAQPage data, or null without questions (faqJsonLd).
     *
     * @param  list<array{question: string, answer: string}>  $entries
     * @return array<string, mixed>|null
     */
    public static function faqJsonLd(array $entries): ?array
    {
        if ($entries === []) {
            return null;
        }

        return [
            '@context' => 'https://schema.org', '@type' => 'FAQPage',
            'mainEntity' => array_map(static fn (array $entry): array => ['@type' => 'Question', 'name' => $entry['question'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $entry['answer']]], $entries),
        ];
    }

    /**
     * Questions from the text of a page: every heading h2 to h4 is a question, the text below it the answer (faqEntriesOf).
     *
     * @return list<array{question: string, answer: string}>
     */
    private static function faqEntriesOfHtml(string $html): array
    {
        $parts = array_slice((array) preg_split('/<h[2-4][^>]*>/i', $html), 1);
        $textOf = static fn (string $part): string => JsValue::trim(JsValue::squash(str_replace(['&nbsp;', '&amp;', '&lt;', '&gt;', '&quot;', '&#39;'], [' ', '&', '<', '>', '"', "'"], (string) preg_replace('/<[^>]*>/', ' ', $part))));
        $entries = [];
        foreach ($parts as $part) {
            $pieces = (array) preg_split('/<\/h[2-4]>/i', (string) $part);
            $question = $textOf((string) array_shift($pieces));
            $answer = $textOf(implode(' ', array_map('strval', $pieces)));
            if ($question !== '' && $answer !== '') {
                $entries[] = ['question' => $question, 'answer' => $answer];
            }
        }

        return $entries;
    }

    /** Strips markup from a heading until no tag is left (plainText). */
    private static function plainText(string $html): string
    {
        do {
            $previous = $html;
            $html = (string) preg_replace('/<[^<>]*>/', '', $html);
        } while ($html !== $previous);

        return JsValue::trim(str_replace(['<', '>'], '', $html));
    }

    /**
     * The objects of a list (anything else counts as empty).
     *
     * @return list<array<string, mixed>>
     */
    public static function listOf(mixed $value): array
    {
        /** @var list<array<string, mixed>> */
        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }
}
