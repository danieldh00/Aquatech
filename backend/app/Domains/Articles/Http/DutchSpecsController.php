<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\Specs\ArticleSpecReading;
use App\Domains\Audit\AuditLog;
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
        ['changes' => $changes, 'error' => $error] = $reading->dutch($article, $request->texts());
        if ($error !== null) {
            // Only for the audit log: what needs no AI is still an answer.
            ReadOrderDocumentController::failed($error, $audit, $user, 'articles.specs_dutch_failed');
        }

        return new JsonResponse(['changes' => $changes, 'problem' => $error?->getMessage() ?? ''], 200, ['Cache-Control' => 'no-store']);
    }
}
