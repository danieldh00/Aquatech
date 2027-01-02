<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\Media\Http\ReadDocumentSpecsRequest;
use App\Domains\Articles\Specs\ArticleSpecReading;
use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Domains\Purchasing\Http\ReadOrderDocumentController;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/articles/{article}/specs/lookup: looks up values for the fields of the block "Specificaties" on the internet
 * with the AI of the organisation (Melding: TAK-0631). Answers proposals; the article itself does not change.
 */
final class LookupSpecsController
{
    public function __invoke(ReadDocumentSpecsRequest $request, Article $article, ArticleSpecReading $reading, AuditLog $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        try {
            $result = $reading->lookUp($article, $request->ids('articles'), $request->ids('attributes'), $request->known(), $request->rowValues());
        } catch (OrderDocumentFailed $error) {
            return ReadOrderDocumentController::failed($error, $audit, $user, 'articles.specs_lookup_failed');
        }
        $audit->record('articles.specs_looked_up', $user->id, ['article' => $article->code, 'found' => count($result['proposals'])]);

        return new JsonResponse($result, 200, ['Cache-Control' => 'no-store']);
    }
}
