<?php

namespace App\Domains\Articles;

use Illuminate\Support\Str;

/**
 * Article codes and old numbers share one name space (ADR 0021): a code is free when no article has it as code and
 * no article has it as old number. Compared without capitals.
 */
final class CodeRegistry
{
    public static function taken(string $code, ?string $exceptArticleId = null): bool
    {
        $lower = Str::lower($code);
        $article = Article::query()->whereRaw('lower(code) = ?', [$lower]);
        $alias = ArticleAlias::query()->whereRaw('lower(alias) = ?', [$lower]);
        if ($exceptArticleId !== null) {
            $article->whereKeyNot($exceptArticleId);
            $alias->where('article_id', '!=', $exceptArticleId);
        }

        return $article->exists() || $alias->exists();
    }

    /**
     * The code for an article of a kind: BRAND.KIND.DIAMETER.THREAD. For an article group without diameter the code is
     * BRAND.KIND, and a second group of the same kind gets BRAND.KIND-2 (and so on).
     *
     * @return array{code?: string, error?: string, taken?: bool}
     */
    public static function forKind(Kind $kind, string $diameter, string $threadInput, bool $isGroup): array
    {
        $thread = ArticleCode::threadCode($threadInput);
        if (isset($thread['error'])) {
            return ['error' => $thread['error']];
        }
        $brand = $kind->brand !== null ? $kind->brand->code : '';
        $built = ArticleCode::build($brand, $kind->code, $diameter, $thread['code'] ?? '');
        if (! isset($built['code'])) {
            return ['error' => $built['error'] ?? ArticleText::get('code_invalid')];
        }
        $code = $built['code'];
        if ($isGroup && trim($diameter) === '') {
            for ($suffix = 2; self::taken($code) && $suffix < 100; $suffix++) {
                $code = implode('.', array_filter([$brand, $kind->code.'-'.$suffix], static fn (string $part): bool => $part !== ''));
            }
        } elseif (! $isGroup && trim($diameter) === '') {
            return ['error' => ArticleText::get('diameter_needed')];
        }

        return ['code' => $code, 'taken' => self::taken($code)];
    }
}
