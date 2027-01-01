<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\Specs\ArticleSpecReading;
use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Domains\Purchasing\Http\ReadOrderDocumentController;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/articles/{article}/specs/dutch: the Dutch text for values on the screen that are in another language or spelling
 * (Melding: TAK-0641). Answers proposals; the article itself does not change.
 */
final class DutchSpecsController
{
    public function __invoke(DutchSpecsRequest $request, Article $article, ArticleSpecReading $reading, AuditLog $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        try {
            $changes = $reading->dutch($article, $request->texts());
        } catch (OrderDocumentFailed $error) {
            return ReadOrderDocumentController::failed($error, $audit, $user, 'articles.specs_dutch_failed');
        }

        return new JsonResponse(['changes' => $changes], 200, ['Cache-Control' => 'no-store']);
    }
}
