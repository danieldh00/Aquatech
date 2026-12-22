<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticlePackaging;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Replaces the packagings of an article: first all rows, then the links between them.
 */
final class UpdatePackagingsController
{
    public function __invoke(UpdatePackagingsRequest $request, Article $article, AuditLog $audit, ArticleResponse $response): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $packagings = $request->packagings();

        $mayPrice = ArticleFields::mayPrice($request);

        DB::transaction(function () use ($article, $packagings, $mayPrice): void {
            // Without the right to change prices every packaging keeps the prices it had (ADR 0168).
            $kept = $mayPrice ? null : $article->packagings()->get(['id', 'code', 'sale_price_cents', 'business_price_cents'])->keyBy('code');
            $article->packagings()->delete();
            $ids = [];
            foreach ($packagings as $index => $row) {
                $old = is_string($row['code']) ? $kept?->get($row['code']) : null;
                $packaging = new ArticlePackaging;
                $packaging->forceFill([
                    'article_id' => $article->id,
                    'code' => $row['code'],
                    'name' => $row['name'],
                    'parent_qty' => $row['parent_qty'],
                    'factor' => $row['factor'],
                    'sale_price_cents' => $mayPrice ? $row['sale_price_cents'] : $old?->sale_price_cents,
                    'business_price_cents' => $mayPrice ? $row['business_price_cents'] : $old?->business_price_cents,
                    'ean' => $row['ean'],
                    'audience' => $row['audience'],
                    'active' => $row['active'],
                    'location' => $row['location'],
                    'sort' => $index,
                ])->save();
                $ids[is_string($row['code']) ? $row['code'] : ''] = $packaging->id;
            }
            foreach ($packagings as $row) {
                $parent = $row['parent_code'];
                if (is_string($parent) && is_string($row['code'])) {
                    ArticlePackaging::query()->whereKey($ids[$row['code']])->update(['parent_id' => $ids[$parent]]);
                }
            }
        });
        $audit->record('articles.packagings_updated', $actor->id, ['article' => $article->code, 'count' => count($packagings)]);

        return $response->make($article);
    }
}
