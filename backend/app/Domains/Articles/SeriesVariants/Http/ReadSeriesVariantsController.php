<?php

namespace App\Domains\Articles\SeriesVariants\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\Specs\ArticleSpecReading;
use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Domains\Purchasing\Http\ReadOrderDocumentController;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/articles/{article}/documents/variants: which variants of the series stand in the PDFs of a main product but not
 * under it, and which are not stocked. Only the answer of the AI
 * is kept, for ShowSeriesVariantsController.
 */
final class ReadSeriesVariantsController
{
    public function __invoke(Request $request, Article $article, ArticleSpecReading $reading, AuditLog $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        try {
            $result = $reading->missingVariants($article);
        } catch (OrderDocumentFailed $error) {
            return ReadOrderDocumentController::failed($error, $audit, $user, 'articles.variants_read_failed');
        }
        $audit->record('articles.variants_read', $user->id, ['article' => $article->code, 'found' => count($result['missing'])]);

        return new JsonResponse($result, 200, ['Cache-Control' => 'no-store']);
    }
}
