<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleAlias;
use App\Domains\Articles\Merge\MergeSuggestions;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

/**
 * Proposals to merge loose articles into article groups (the old "Artikelen samenvoegen"): names that differ only in a
 * size or colour, same unit, VAT and revenue group. Only active articles that are no group and no sub-article.
 */
final class SuggestMergesController
{
    public function __invoke(): JsonResponse
    {
        $items = [];
        foreach (Article::query()->select(['id', 'code', 'name', 'unit', 'vat_rate', 'revenue_group'])
            ->whereNull('group_id')->where('is_group', false)->whereNull('archived_at')->orderBy('code')->get() as $article) {
            $items[] = ['id' => $article->id, 'code' => $article->code, 'name' => $article->name, 'unit' => $article->unit, 'vat_rate' => $article->vat_rate, 'revenue_group' => $article->revenue_group];
        }
        $taken = [];
        foreach (Article::query()->select(['id', 'code'])->get() as $article) {
            $taken[Str::lower($article->code)] = true;
        }
        foreach (ArticleAlias::query()->select(['id', 'alias'])->get() as $alias) {
            $taken[Str::lower($alias->alias)] = true;
        }

        return response()->json(['data' => MergeSuggestions::suggest($items, $taken), 'max_group_size' => MergeSuggestions::MAX_GROUP_SIZE]);
    }
}
