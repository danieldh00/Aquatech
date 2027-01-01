<?php

namespace App\Domains\Articles\PumpCurves\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\Specs\ArticleSpecReading;
use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Domains\Purchasing\Http\ReadOrderDocumentController;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/articles/{article}/documents/pump-curves: reads measuring points from the PDFs of the article with the AI of
 * the organisation. Answers proposals; nothing is stored.
 */
final class ReadPumpCurvesController
{
    public function __invoke(ReadPumpCurvesRequest $request, Article $article, ArticleSpecReading $reading, AuditLog $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        try {
            $result = $reading->readCurves($article, $request->ids());
        } catch (OrderDocumentFailed $error) {
            return ReadOrderDocumentController::failed($error, $audit, $user, 'articles.pump_curves_read_failed');
        }
        $audit->record('articles.pump_curves_read', $user->id, ['article' => $article->code, 'found' => count($result['proposals'])]);

        return new JsonResponse($result, 200, ['Cache-Control' => 'no-store']);
    }
}
