<?php

namespace App\Domains\Webshop\Storefront\Catalogue;

use App\Domains\Webshop\Storefront\Models\JsValue;
use Normalizer;

/**
 * Searching the shop catalogue (Melding: TAK-0184): a port of searchProducts in hub/backend/src/webshop/search.js.
 * Text is normalised (case, accents, punctuation), products are ranked by relevance (exact article code first, then codes
 * and names that start with the query, then the rest) and, when nothing is found, the search widens to word forms,
 * related words and small typing errors. Pure functions over the catalogue the shop pages read (ShopCatalogue::build);
 * the parity test compares them with the old code on generated catalogues (tests/Unit/Pariteit/ZoekenEnSeoTest).
 *
 * @phpstan-type Candidate array{code: string, compactCode: string, haystack: string, inStock: bool}
 * @phpstan-type Entry array{slug: string, productName: string, candidates: list<Candidate>}
 */
final class ShopSearch
{
    /** At most this many products in a result. */
    public const int MAX_RESULTS = 400;

    /** Extra points per search word that is in the product name itself (TAK-0039). */
    private const int NAME_WORD_BONUS = 30;

    /** Groups of words that mean the same thing in the shop; only used when the plain search finds nothing. */
    private const array SYNONYM_GROUPS = [
        ['sproeier', 'sprinkler', 'sproeikop', 'spuitkop', 'sproeidop'],
        ['druppelslang', 'druppelleiding', 'druppelbuis', 'druppelaar', 'driptape', 'druppelband'],
        ['magneetklep', 'klep', 'ventiel', 'solenoid', 'beregeningsklep'],
        ['regensensor', 'regenmelder', 'regenschakelaar', 'regenmeter'],
        ['beregeningscomputer', 'stuurcomputer', 'timer', 'programmeur', 'besturing', 'regelunit'],
        ['verdeler', 'manifold', 'kleppenblok'],
        ['koppeling', 'koppelstuk', 'connector', 'verbinder', 'fitting'],
        ['slang', 'tuinslang', 'waterslang'],
        ['buis', 'leiding', 'pijp', 'pebuis'],
        ['pomp', 'waterpomp', 'tuinpomp'],
        ['filter', 'zeef', 'vuilfilter'],
        ['kraan', 'afsluiter', 'kogelkraan'],
        ['gazon', 'grasveld', 'gras'],
        ['rotator', 'roterende', 'draaisproeier'],
    ];

    /** @var array<string, list<string>>|null */
    private static ?array $synonyms = null;

    /**
     * Searches the products.
     *
     * @param  list<array<string, mixed>>  $products  The products of the catalogue.
     * @param  string  $query  What the visitor typed.
     * @param  bool  $onlyInStock  Only products (or subartikelen) in stock.
     * @param  int  $limit  At most this many products.
     * @param  list<Entry>|null  $index  The search texts kept with these products (index()); made here when absent or of other products.
     * @return array{products: list<array<string, mixed>>, widened: bool} The products, best first, and whether the
     *                                                                    search had to widen.
     */
    public static function search(array $products, string $query, bool $onlyInStock = false, int $limit = self::MAX_RESULTS, ?array $index = null): array
    {
        $phrase = self::normalize($query);
        $words = array_values(array_filter(explode(' ', $phrase), static fn (string $word): bool => $word !== ''));
        if ($words === []) {
            return ['products' => [], 'widened' => false];
        }
        if ($index === null || array_column($index, 'slug') !== array_map(self::slugOf(...), $products)) {
            $index = self::index($products);
        }
        $formsByWord = [];
        foreach ($words as $word) {
            $formsByWord[$word] = self::stemsOf($word);
        }
        $widened = false;
        $found = self::searchTier($products, $index, $words, $phrase, $onlyInStock, false, $formsByWord);
        if ($found === []) {
            $widened = true;
            $found = self::searchTier($products, $index, $words, $phrase, $onlyInStock, true, $formsByWord);
        }
        usort($found, static fn (array $left, array $right): int => ($right['score'] <=> $left['score'])
            ?: JsValue::compare(JsValue::string($left['product']['name'] ?? null), JsValue::string($right['product']['name'] ?? null)));

        return ['products' => array_map(static fn (array $entry): array => $entry['product'], array_slice($found, 0, max(0, $limit))), 'widened' => $widened];
    }

    /**
     * The texts each product is searched in. Normalising them takes most of the time of a search, so the shop keeps them with
     * the catalogue (ShopModelSource, Melding: TAK-0546).
     *
     * @param  list<array<string, mixed>>  $products  The products of the catalogue.
     * @return list<Entry> One entry per product, in the same order.
     */
    public static function index(array $products): array
    {
        return array_map(static function (array $product): array {
            $subItems = self::maps($product['subItems'] ?? null);

            return [
                'slug' => self::slugOf($product),
                'productName' => self::normalize(JsValue::string($product['name'] ?? null)),
                'candidates' => $subItems !== [] ? array_map(static fn (array $subItem): array => self::candidateOf($product, $subItem), $subItems) : [self::candidateOf($product, null)],
            ];
        }, $products);
    }

    /**
     * The address of a product, by which an entry of the index belongs to it.
     *
     * @param  array<string, mixed>  $product
     */
    private static function slugOf(array $product): string
    {
        return JsValue::text($product['slug'] ?? null);
    }

    /**
     * Normalises a text for searching: no accents, lower case, only letters and digits, single spaces.
     */
    public static function normalize(string $text): string
    {
        $text = mb_scrub($text, 'UTF-8');
        $decomposed = Normalizer::normalize($text, Normalizer::FORM_D);
        $plain = (string) preg_replace('/[\x{0300}-\x{036f}]/u', '', is_string($decomposed) ? $decomposed : $text);

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower($plain)), ' ');
    }

    /**
     * The stem of a Dutch word: a plural -en or -s is dropped.
     */
    public static function stemOf(string $word): string
    {
        if (strlen($word) > 5 && str_ends_with($word, 'en')) {
            return substr($word, 0, -2);
        }
        if (strlen($word) > 4 && str_ends_with($word, 's')) {
            return substr($word, 0, -1);
        }

        return $word;
    }

    /**
     * The singular forms of a plural (koppen -> kopp and kop, kranen -> kran and kraan),
     * at least three characters; empty when the word is no plural.
     *
     * @return list<string>
     */
    public static function stemsOf(string $word): array
    {
        $stem = self::stemOf($word);
        if ($stem === $word) {
            return [];
        }
        $forms = [$stem => true];
        $last = substr($stem, -1);
        if (strlen($stem) > 3 && $last === substr($stem, -2, 1) && preg_match('/[aeiou]/', $last) !== 1) {
            $forms[substr($stem, 0, -1)] = true;
        }
        if (preg_match('/[^aeiou][aeiou][^aeiou]$/', $stem) === 1) {
            $forms[substr($stem, 0, -2).substr($stem, -2, 1).substr($stem, -2)] = true;
        }
        if (str_ends_with($stem, 'z')) {
            $forms[substr($stem, 0, -1).'s'] = true;
        }
        if (str_ends_with($stem, 'v')) {
            $forms[substr($stem, 0, -1).'f'] = true;
        }

        return array_values(array_filter(array_map('strval', array_keys($forms)), static fn (string $form): bool => strlen($form) >= 3));
    }

    /**
     * Whether two words differ by at most limit edits (insert, delete, replace, swap of two neighbours).
     */
    public static function withinDistance(string $left, string $right, int $limit): bool
    {
        if ($limit <= 0) {
            return $left === $right;
        }
        $leftLength = strlen($left);
        $rightLength = strlen($right);
        if (abs($leftLength - $rightLength) > $limit) {
            return false;
        }
        $previousPrevious = null;
        $previous = range(0, $rightLength);
        for ($row = 1; $row <= $leftLength; $row++) {
            $current = [$row];
            $best = $row;
            for ($column = 1; $column <= $rightLength; $column++) {
                $cost = $left[$row - 1] === $right[$column - 1] ? 0 : 1;
                $value = min($previous[$column] + 1, $current[$column - 1] + 1, $previous[$column - 1] + $cost);
                if ($previousPrevious !== null && $column > 1 && $left[$row - 1] === $right[$column - 2] && $left[$row - 2] === $right[$column - 1]) {
                    $value = min($value, $previousPrevious[$column - 2] + 1);
                }
                $current[] = $value;
                $best = min($best, $value);
            }
            if ($best > $limit) {
                return false;
            }
            $previousPrevious = $previous;
            $previous = $current;
        }

        return $previous[$rightLength] <= $limit;
    }

    /** How many typing errors a word of this length may have. */
    private static function typoLimit(int $length): int
    {
        if ($length < 5) {
            return 0;
        }

        return $length < 8 ? 1 : 2;
    }

    /**
     * What one product (or one subartikel of it) is searched in.
     *
     * @param  array<string, mixed>  $product
     * @param  array<string, mixed>|null  $subItem
     * @return Candidate
     */
    private static function candidateOf(array $product, ?array $subItem): array
    {
        $code = self::normalize(JsValue::string($subItem !== null ? ($subItem['code'] ?? null) : ($product['code'] ?? null)));
        // A code with a dash or space (SPR-10) is also found without it (SPR10): the joined code is a word of its own.
        $compactCode = str_replace(' ', '', $code);
        $haystack = self::normalize(implode(' ', [
            JsValue::string($product['name'] ?? null),
            JsValue::string($product['code'] ?? null),
            JsValue::text($product['categoryName'] ?? null),
            $subItem !== null ? JsValue::string($subItem['code'] ?? null).' '.JsValue::string($subItem['label'] ?? null) : '',
            $compactCode,
            JsValue::text($product['aliases'] ?? null),
            $subItem !== null ? JsValue::text($subItem['aliases'] ?? null) : '',
        ]));

        return [
            'code' => $code,
            'compactCode' => $compactCode,
            'haystack' => $haystack,
            'inStock' => JsValue::truthy($subItem !== null ? ($subItem['inStock'] ?? null) : ($product['inStock'] ?? null)),
        ];
    }

    /**
     * The points of one search word for a candidate; 0 = the word does not fit.
     *
     * @param  Candidate  $candidate
     * @param  list<string>  $forms  The singular forms of the word (stemsOf).
     */
    private static function wordScore(string $word, array $candidate, bool $wide, array $forms): int
    {
        if ($candidate['code'] === $word || $candidate['compactCode'] === $word) {
            return 100;
        }
        // The words of the text are split by one space: a space before (and after) it is the start of (or a whole) word.
        if (str_contains(' '.$candidate['haystack'].' ', ' '.$word.' ')) {
            return 40;
        }
        if (self::startsAnyWord($candidate['haystack'], $word)) {
            return 30;
        }
        if (str_contains($candidate['haystack'], $word)) {
            return 20;
        }
        if (! $wide) {
            return 0;
        }
        // A form of three characters (koppen -> kop) only counts as the start of a word, else kop also finds Koppeling.
        foreach ($forms as $form) {
            if (strlen($form) > 3 ? str_contains($candidate['haystack'], $form) : self::startsAnyWord($candidate['haystack'], $form)) {
                return 18;
            }
        }
        $synonyms = self::synonyms();
        foreach ([$word, ...$forms] as $form) {
            foreach ($synonyms[$form] ?? [] as $related) {
                if (str_contains($candidate['haystack'], $related)) {
                    return 14;
                }
            }
        }
        $limit = self::typoLimit(strlen($word));
        if ($limit > 0) {
            foreach (explode(' ', $candidate['haystack']) as $token) {
                if (self::withinDistance($word, $token, $limit) || (strlen($token) > strlen($word) && self::withinDistance($word, substr($token, 0, strlen($word)), $limit))) {
                    return 8;
                }
            }
        }

        return 0;
    }

    /** Whether a word of the text (words split by one space) starts with this. */
    private static function startsAnyWord(string $haystack, string $start): bool
    {
        return str_contains(' '.$haystack, ' '.$start);
    }

    /**
     * One round of searching: every product whose candidate has all words, with its best score.
     *
     * @param  list<array<string, mixed>>  $products
     * @param  list<Entry>  $index  The search texts of these products, in the same order.
     * @param  list<string>  $words
     * @param  array<string, list<string>>  $formsByWord
     * @return list<array{product: array<string, mixed>, score: int}>
     */
    private static function searchTier(array $products, array $index, array $words, string $phrase, bool $onlyInStock, bool $wide, array $formsByWord): array
    {
        // A code with dashes or spaces (MP-2000, mp 2000) is split after normalising; joined, it is compared with the code.
        $compact = implode('', $words);
        $found = [];
        foreach ($index as $position => ['productName' => $productName, 'candidates' => $candidates]) {
            $best = 0;
            foreach ($candidates as $candidate) {
                if ($onlyInStock && ! $candidate['inStock']) {
                    continue;
                }
                $total = 0;
                foreach ($words as $word) {
                    $score = self::wordScore($word, $candidate, $wide, $formsByWord[$word] ?? []);
                    if ($score === 0) {
                        continue 2;
                    }
                    $total += $score;
                }
                if ($candidate['code'] === $phrase || $candidate['compactCode'] === $compact) {
                    $total += 1000;
                } elseif (str_starts_with($candidate['compactCode'], $compact)) {
                    $total += 400;
                }
                // Search words and old numbers are in the same text as the name: a word in the name itself weighs more (TAK-0039).
                foreach ($words as $word) {
                    if (str_contains($productName, $word)) {
                        $total += self::NAME_WORD_BONUS;
                    }
                }
                if (str_starts_with($productName, $phrase)) {
                    $total += 100;
                }
                if (array_filter($words, static fn (string $word): bool => ! str_contains($productName, $word)) === []) {
                    $total += 50;
                }
                if ($candidate['inStock']) {
                    $total += 5;
                }
                $best = max($best, $total);
            }
            if ($best > 0) {
                $found[] = ['product' => $products[$position], 'score' => $best];
            }
        }

        return $found;
    }

    /**
     * The objects of a list (anything else counts as empty).
     *
     * @return list<array<string, mixed>>
     */
    private static function maps(mixed $value): array
    {
        /** @var list<array<string, mixed>> */
        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }

    /**
     * Per word the other words of its synonym group.
     *
     * @return array<string, list<string>>
     */
    private static function synonyms(): array
    {
        if (self::$synonyms === null) {
            self::$synonyms = [];
            foreach (self::SYNONYM_GROUPS as $group) {
                foreach ($group as $word) {
                    self::$synonyms[$word] = array_values(array_filter($group, static fn (string $other): bool => $other !== $word));
                }
            }
        }

        return self::$synonyms;
    }
}
