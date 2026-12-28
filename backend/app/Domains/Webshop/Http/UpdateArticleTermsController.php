<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\ShopArticleTerms;
use App\Domains\Webshop\WholesaleTerms;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;

/**
 * Saves the webshop terms of an article (one row per article, made on the first save).
 */
final class UpdateArticleTermsController
{
    public function __invoke(UpdateArticleTermsRequest $request, string $article, ArticleDirectory $articles, AuditLog $audit): JsonResponse
    {
        $code = $articles->codeOf($article);
        if ($code === null) {
            return new JsonResponse(['message' => __('webshop.article_not_found'), 'code' => 'not_found'], 404);
        }
        /** @var User $actor */
        $actor = $request->user();
        $promo = $request->promo();
        $packSize = $request->integer('pack_size');
        $values = [
            'article_id' => $article,
            'published' => $request->boolean('published'),
            'promo_kind' => $promo['kind'] ?? null,
            'promo_value' => $promo['value'] ?? null,
            'promo_from' => $promo['from'] ?? null,
            'promo_until' => $promo['until'] ?? null,
            'pack_size' => $packSize,
            'min_qty' => (new WholesaleTerms($packSize, $request->integer('min_qty'), []))->minimum(),
            'price_tiers' => $request->tiers(),
        ];
        // The temporary price change and the quantity discounts only change with the right for prices (ADR 0168).
        if (! $actor->hasRight('artikelen.prijzen')) {
            unset($values['promo_kind'], $values['promo_value'], $values['promo_from'], $values['promo_until'], $values['price_tiers']);
        }
        // A request without these keys (an older screen) leaves them as they are.
        foreach (['brand', 'seo_title', 'seo_description', 'keywords'] as $field) {
            if ($request->has($field)) {
                $text = $request->string($field)->trim()->toString();
                $values[$field] = $text === '' ? null : $text;
            }
        }
        $terms = ArticleTermsData::find($article) ?? new ShopArticleTerms;
        try {
            $terms->forceFill($values)->save();
        } catch (UniqueConstraintViolationException) {
            // A second first save of the same article (double click) came in between: save over it.
            $terms = ArticleTermsData::find($article) ?? throw new \RuntimeException('Terms vanished.');
            $terms->forceFill($values)->save();
        }
        $audit->record('webshop.article_terms_updated', $actor->id, [
            'article' => $code, 'published' => $terms->published, 'promo_kind' => $terms->promo_kind, 'promo_value' => $terms->promo_value,
        ]);

        return new JsonResponse(ArticleTermsData::make($article, $terms, $articles->groupOf($article)));
    }
}
