<?php

namespace App\Domains\Purchasing;

use App\Domains\Articles\PurchasePrices;
use Illuminate\Support\Str;

/**
 * What the price list import suggests next to the rows (ADR 0127, split out of PriceListImport, Melding: TAK-0308):
 * existing articles whose name resembles an unknown row, and articles an earlier list of the supplier priced that are
 * not in this list any more.
 */
final class PriceListSuggestions
{
    /** Suggestions on the name are made for this many unknown rows, each with at most MAX_SUGGESTIONS articles. */
    private const int SUGGESTED_ROWS = 200;

    private const int MAX_SUGGESTIONS = 3;

    public function __construct(private readonly PurchasePrices $articles) {}

    /**
     * Adds up to three suggestions on the name to the first unknown rows: articles with most words in common (Jaccard
     * at least 0.4), not archived, no group, not already at this supplier and not already in this list. Only a choice
     * for the user, never a link.
     *
     * @param  list<array<string, mixed>>  $results
     * @param  array<string, array{id: string, code: string, name: string, is_group: bool, archived: bool}>  $articles
     * @param  array<string, list<array{supplier_id: string}>>  $links
     * @param  array<string, true>  $seen
     * @return list<array<string, mixed>>
     */
    public function forUnknown(array $results, array $articles, array $links, string $supplierId, array $seen): array
    {
        $index = [];
        $wordsOf = [];
        foreach ($articles as $id => $article) {
            $atSupplier = array_filter($links[$id] ?? [], static fn (array $link): bool => $link['supplier_id'] === $supplierId);
            if ($article['archived'] || $article['is_group'] || isset($seen[$id]) || $atSupplier !== []) {
                continue;
            }
            $wordsOf[$id] = self::words($article['name']);
            foreach ($wordsOf[$id] as $word => $_) {
                $index[$word][] = $id;
            }
        }
        $done = 0;
        foreach ($results as $position => $result) {
            if ($result['status'] !== 'onbekend' || $done >= self::SUGGESTED_ROWS) {
                continue;
            }
            $done++;
            $words = self::words(is_string($result['name']) ? $result['name'] : '');
            $shared = [];
            foreach ($words as $word => $_) {
                foreach ($index[$word] ?? [] as $id) {
                    $shared[$id] = ($shared[$id] ?? 0) + 1;
                }
            }
            $scored = [];
            foreach ($shared as $id => $count) {
                $score = $count / (count($words) + count($wordsOf[$id]) - $count);
                if ($score >= 0.4) {
                    $scored[] = ['id' => (string) $id, 'score' => $score];
                }
            }
            usort($scored, static fn (array $left, array $right): int => $right['score'] <=> $left['score'] ?: strcmp($left['id'], $right['id']));
            $results[$position]['suggestions'] = array_map(
                static fn (array $hit): array => ['article_id' => $hit['id'], 'code' => $articles[$hit['id']]['code'], 'name' => $articles[$hit['id']]['name']],
                array_slice($scored, 0, self::MAX_SUGGESTIONS),
            );
        }

        return $results;
    }

    /**
     * The words of a name to compare: lower case, letters and digits, at least two characters.
     *
     * @return array<string, true>
     */
    private static function words(string $text): array
    {
        $words = [];
        foreach (preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii($text))) ?: [] as $word) {
            if (strlen($word) >= 2) {
                $words[$word] = true;
            }
        }

        return $words;
    }

    /**
     * Articles that an earlier price list of this supplier priced, but that are not in this list (and not archived, no
     * group). Archiving is only offered when the article has no other supplier.
     *
     * @param  array<string, array{id: string, code: string, name: string, is_group: bool, archived: bool}>  $articles
     * @param  array<string, true>  $seen
     * @return list<array{article_id: string, code: string, name: string, supplier_sku: string, other_suppliers: int, can_archive: bool}>
     */
    public function vanished(string $supplierId, array $articles, array $seen): array
    {
        $ids = [];
        foreach (SupplierPrice::query()->select(['article_id'])->where('supplier_id', $supplierId)->pluck('article_id') as $articleId) {
            $id = is_string($articleId) ? $articleId : '';
            $article = $articles[$id] ?? null;
            if ($article !== null && ! isset($seen[$id]) && ! $article['archived'] && ! $article['is_group']) {
                $ids[] = $id;
            }
        }
        if ($ids === []) {
            return [];
        }
        $links = $this->articles->supplierLinks($ids);
        $vanished = [];
        foreach ($ids as $id) {
            // The link with this supplier may be gone already, so the others are counted, never "all minus one".
            $sku = '';
            $others = 0;
            foreach ($links[$id] ?? [] as $link) {
                if ($link['supplier_id'] === $supplierId) {
                    $sku = $link['supplier_sku'];
                } else {
                    $others++;
                }
            }
            $vanished[] = ['article_id' => $id, 'code' => $articles[$id]['code'], 'name' => $articles[$id]['name'], 'supplier_sku' => $sku, 'other_suppliers' => $others, 'can_archive' => $others === 0];
        }
        usort($vanished, static fn (array $left, array $right): int => strcmp($left['code'], $right['code']));

        return $vanished;
    }
}
