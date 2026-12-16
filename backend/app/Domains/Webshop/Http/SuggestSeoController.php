<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Articles\Article;
use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Domains\Purchasing\Http\ReadOrderDocumentController;
use App\Domains\Webshop\Seo\SeoSuggestion;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/webshop/articles/{article}/seo-suggestion: a concept of search keywords and a description for search engines
 * (TAK-0039). Nothing is saved; the article form fills the fields only when the admin takes the concept over and saves.
 */
final class SuggestSeoController
{
    public function __invoke(Request $request, Article $article, SeoSuggestion $suggestion, AuditLog $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        try {
            $result = $suggestion->suggest($article);
        } catch (OrderDocumentFailed $error) {
            return ReadOrderDocumentController::failed($error, $audit, $user, 'webshop.seo_suggestion_failed');
        }
        $audit->record('webshop.seo_suggested', $user->id, ['article' => $article->code, 'added' => count($result['added'])]);

        return new JsonResponse($result, 200, ['Cache-Control' => 'no-store']);
    }
}
