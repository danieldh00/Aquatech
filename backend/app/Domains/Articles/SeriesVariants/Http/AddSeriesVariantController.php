<?php

namespace App\Domains\Articles\SeriesVariants\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\SeriesVariants\NewSeriesVariant;
use App\Domains\Articles\Specifications\SpecValues;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/articles/{article}/series-variants ("Toevoegen"): a new variant under the main product. Answers its row in the
 * grid of "Specificaties".
 */
final class AddSeriesVariantController
{
    public function __invoke(AddSeriesVariantRequest $request, Article $article, NewSeriesVariant $variants, SpecValues $values, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $new = $variants->add($article, $request->name(), $request->title(), $request->value(), $actor->id);
        $audit->record('articles.sub_item_created', $actor->id, ['article' => $new->code, 'group' => $article->code, 'from' => 'pdf']);

        return new JsonResponse(['row' => array_find($values->grid($article)['rows'], static fn (array $row): bool => $row['id'] === $new->id)], 201);
    }
}
