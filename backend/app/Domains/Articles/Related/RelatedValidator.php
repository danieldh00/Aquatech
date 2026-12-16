<?php

namespace App\Domains\Articles\Related;

use App\Domains\Articles\Article;

/**
 * Turns the AI answer into links that may be saved: a suggestion needs a source address that the search really
 * returned and a source sentence, and must match (exactly, ignoring case) the code, EAN, supplier number or name of
 * one article of the assortment. Never the article itself, an archived article or a sub-article.
 */
final class RelatedValidator
{
    /**
     * @param  array<mixed>  $answer  the AI answer: ['related' => [{code, name, source, quote}]]
     * @param  list<string>  $pages  the addresses the search returned
     * @return list<string> article ids, in the order of the answer, at most `$max`
     */
    public static function validate(array $answer, array $pages, Article $article, int $max): array
    {
        $rows = is_array($answer['related'] ?? null) ? $answer['related'] : [];
        $ids = [];
        foreach ($rows as $row) {
            if (count($ids) >= $max) {
                break;
            }
            if (! is_array($row) || ! in_array($row['source'] ?? null, $pages, true)
                || ! is_string($row['quote'] ?? null) || trim($row['quote']) === '') {
                continue;
            }
            $code = is_string($row['code'] ?? null) ? trim($row['code']) : '';
            $name = is_string($row['name'] ?? null) ? trim($row['name']) : '';
            $found = self::match($code, $name);
            // The source sentence must name the article it supports (the matched code or name), not just any text.
            if ($found !== null && $found[0] !== $article->id && ! in_array($found[0], $ids, true)
                && str_contains(mb_strtolower($row['quote']), mb_strtolower($found[1]))) {
                $ids[] = $found[0];
            }
        }

        return $ids;
    }

    /**
     * The one loose, active article that code, EAN, supplier number or name names, with the text that matched; null when none or more than one.
     *
     * @return array{string, string}|null
     */
    private static function match(string $code, string $name): ?array
    {
        foreach ([['code', $code], ['ean', $code], ['name', $name]] as [$column, $value]) {
            if ($value === '') {
                continue;
            }
            $found = Article::query()->whereNull('archived_at')->whereNull('group_id')->whereRaw("lower({$column}) = ?", [mb_strtolower($value)])->limit(2)->pluck('id');
            if ($found->count() === 1) {
                return is_string($found[0]) ? [$found[0], $value] : null;
            }
        }
        if ($code !== '') {
            $found = Article::query()->whereNull('archived_at')->whereNull('group_id')
                ->whereHas('supplierLinks', fn ($query) => $query->whereRaw('lower(supplier_sku) = ?', [mb_strtolower($code)]))->limit(2)->pluck('id');
            if ($found->count() === 1) {
                return is_string($found[0]) ? [$found[0], $code] : null;
            }
        }

        return null;
    }
}
