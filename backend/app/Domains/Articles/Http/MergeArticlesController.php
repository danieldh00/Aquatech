<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Puts loose articles under a new article group. The articles keep id, code, stock, prices, bookings and reservations,
 * so work orders, quotes and invoices still point to the same code. The group takes unit, VAT, revenue group and
 * description of the first article and the category of the first article (on code) that has one; every sub-article gets
 * that category and the order in which the articles were given (TAK-0081).
 * Merging cannot be undone automatically.
 */
final class MergeArticlesController
{
    public function __invoke(MergeArticlesRequest $request, AuditLog $audit, ArticleResponse $response): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $articles = $request->articles();
        $byCode = $articles;
        usort($byCode, static fn (Article $left, Article $right): int => strcmp($left->code, $right->code));
        $first = $byCode[0];
        $categoryId = null;
        foreach ($byCode as $article) {
            if ($article->category_id !== null) {
                $categoryId = $article->category_id;
                break;
            }
        }
        $values = array_map(fn (Article $article): string => $request->valueOf($article->id), $articles);

        $group = new Article;
        $group->forceFill([
            'code' => $request->code(),
            'name' => $request->groupName(),
            'unit' => $first->unit,
            'vat_rate' => $first->vat_rate,
            'revenue_group' => $first->revenue_group,
            'is_group' => true,
            'category_id' => $categoryId,
            'options' => [['name' => $request->attributeName(), 'values' => $values]],
            'sub_values' => [],
            'stock_managed' => $first->stock_managed,
            'description' => $first->description,
        ]);
        DB::transaction(function () use ($group, $articles, $request, $categoryId): void {
            $group->save();
            foreach ($articles as $position => $article) {
                $article->forceFill([
                    'group_id' => $group->id,
                    'sub_values' => [$request->attributeName() => $request->valueOf($article->id)],
                    'category_id' => $categoryId,
                    'sub_sort' => $position + 1,
                ])->save();
            }
        });

        $audit->record('articles.merged', $actor->id, ['group' => $group->code, 'articles' => count($articles)]);

        return $response->make($group->refresh(), 201);
    }
}
