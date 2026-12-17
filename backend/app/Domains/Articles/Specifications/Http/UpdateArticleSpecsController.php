<?php

namespace App\Domains\Articles\Specifications\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Specifications\SpecValues;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Saves changed cells of the block "Specificaties" (all or nothing) and answers the grid as it is now.
 */
final class UpdateArticleSpecsController
{
    public function __invoke(UpdateArticleSpecsRequest $request, Article $article, SpecValues $values, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $result = $values->save($article, $request->cells());
        if ($result['errors'] !== []) {
            $messages = [];
            foreach ($result['errors'] as $cell => $key) {
                $messages['cells.'.$cell] = [ArticleText::get($key)];
            }
            throw ValidationException::withMessages($messages);
        }
        if ($result['changed'] > 0) {
            $audit->record('articles.specs_updated', $actor->id, ['article' => $values->ownerOf($article)->id, 'cells' => $result['changed']]);
        }

        return new JsonResponse([...$values->grid($article), 'changed' => $result['changed']]);
    }
}
