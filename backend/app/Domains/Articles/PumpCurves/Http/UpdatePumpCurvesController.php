<?php

namespace App\Domains\Articles\PumpCurves\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\PumpCurves\PumpCurves;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/articles/{article}/pump-curves: saves the changed curves (all or nothing) and answers the block as it is now.
 */
final class UpdatePumpCurvesController
{
    public function __invoke(UpdatePumpCurvesRequest $request, Article $article, PumpCurves $curves, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $changed = $request->curves();
        $curves->save($changed);
        $audit->record('articles.pump_curves_updated', $actor->id, ['article' => $article->id, 'curves' => count($changed)]);

        return PumpCurvesResponse::make($article, $curves);
    }
}
