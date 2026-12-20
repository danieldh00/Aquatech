<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\Specs\ArticleSpecResearch;
use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Domains\Purchasing\Http\ReadOrderDocumentController;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/articles/{article}/specs/lookup: looks the specifications of the article up on the internet with the AI
 * of the organisation and keeps the proven ones that are new as drafts that an admin accepts first (own specifications are never overwritten).
 */
final class LookupSpecsController
{
    public function __invoke(Request $request, Article $article, ArticleSpecResearch $research, AuditLog $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        try {
            $result = $research->lookup($article);
        } catch (OrderDocumentFailed $error) {
            return ReadOrderDocumentController::failed($error, $audit, $user, 'articles.specs_lookup_failed');
        }
        $audit->record('articles.specs_looked_up', $user->id, ['article' => $article->code, 'added' => count($result['added'])]);

        return new JsonResponse([...$result, 'specifications' => $article->specifications, 'drafts' => $article->specifications_draft], 200, ['Cache-Control' => 'no-store']);
    }
}
